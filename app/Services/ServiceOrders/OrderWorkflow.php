<?php

namespace App\Services\ServiceOrders;

use App\Enums\CustomerStatus;
use App\Enums\EquipmentStatus;
use App\Enums\ServiceOrderStatus as Status;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Email\EmailRecorder;
use App\Services\Notifications\OutboxRecorder;
use App\Services\Stock\StockService;
use App\Services\Team\TeamAssignments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderWorkflow
{
    public function open(User $actor, array $data): ServiceOrder
    {
        Gate::forUser($actor)->authorize('create', ServiceOrder::class);

        return DB::transaction(function () use ($actor, $data) {
            $equipment = Equipment::lockForUpdate()->findOrFail($data['equipment_id']);
            $customer = Customer::lockForUpdate()->findOrFail($data['customer_id']);
            $this->ensure($equipment->customer_id === $customer->id, 'O equipamento deve pertencer ao cliente selecionado.');
            $this->ensure($equipment->status === EquipmentStatus::Active && $customer->status === CustomerStatus::Active, 'Cliente e equipamento devem estar ativos.');
            $year = (int) now()->format('Y');
            // A duplicate INSERT IGNORE takes shared locks and can deadlock when upgraded below.
            // This no-op upsert takes the exclusive lock without resetting the existing counter.
            DB::table('service_order_sequences')->upsert([['year' => $year, 'last_number' => 0]], ['year'], ['year']);
            $sequence = DB::table('service_order_sequences')->where('year', $year)->lockForUpdate()->first();
            $number = $sequence->last_number + 1;
            DB::table('service_order_sequences')->where('year', $year)->update(['last_number' => $number]);
            $order = new ServiceOrder;
            $order->fill(collect($data)->only($order->getFillable())->all());
            $initialTechnician = $order->assigned_technician_id;
            $order->assigned_technician_id = null;
            $order->order_number = sprintf('OS-%d-%06d', $year, $number);
            $order->opened_by = $actor->id;
            $order->status = Status::Open;
            $order->save();
            $this->event($order, $actor, null, 'opened');
            if ($initialTechnician) {
                $order = app(TeamAssignments::class)->assign($order, $actor, [...$data, 'notes' => $data['assignment_notes'] ?? 'Atribuição inicial na abertura da OS.']);
            }

            return $order;
        }, 3);
    }

    public function locked(ServiceOrder $order, User $actor, string $ability, callable $operation): ServiceOrder
    {
        return DB::transaction(function () use ($order, $actor, $ability, $operation) {
            $locked = ServiceOrder::lockForUpdate()->findOrFail($order->id);
            Gate::forUser($actor)->authorize($ability, $locked);
            $operation($locked);

            return $locked->refresh();
        });
    }

    public function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['process' => $message]);
        }
    }

    public function state(ServiceOrder $order, array $allowed): void
    {
        $this->ensure(in_array($order->status, $allowed, true), 'Esta operação não está disponível no estado atual da OS.');
    }

    public function event(ServiceOrder $order, User $actor, ?Status $previous, string $type, ?string $notes = null): void
    {
        $history = $order->statusHistories()->create(['previous_status' => $previous, 'new_status' => $order->status, 'event_type' => $type, 'changed_by' => $actor->id, 'notes' => $notes, 'created_at' => now()]);
        app(OutboxRecorder::class)->order($order, $actor, $type, $history->id);
        app(EmailRecorder::class)->order($order, $type, $history->id);
    }

    public function move(ServiceOrder $order, User $actor, Status $next, string $event, ?string $notes = null): void
    {
        $previous = $order->status;
        $order->status = $next;
        $order->save();
        $this->event($order, $actor, $previous, $event, $notes);
    }

    private function technician(?int $id): void
    {
        if ($id !== null) {
            $this->ensure(User::whereKey($id)->where('role', UserRole::Technician->value)->exists(), 'Selecione um técnico válido.');
        }
    }

    public function assign(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        return app(TeamAssignments::class)->assign($order, $actor, $data);
    }

    public function assess(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        return $this->locked($order, $actor, 'technical', function ($order) use ($actor, $data) {
            $this->state($order, [Status::UnderEvaluation]);
            $order->assessments()->create([...$data, 'technician_id' => $actor->id, 'assessed_at' => now()]);
            $order->technical_diagnosis = $data['diagnosis'];
            $order->save();
            $this->event($order, $actor, $order->status, 'assessment');
        });
    }

    public function work(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        return $this->locked($order, $actor, 'technical', function ($order) use ($actor, $data) {
            $this->state($order, [Status::InProgress]);
            $order->workLogs()->create([...$data, 'technician_id' => $actor->id]);
            $this->event($order, $actor, $order->status, 'work_logged');
        });
    }

    public function quality(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        return $this->locked($order, $actor, 'technical', function ($order) use ($actor, $data) {
            $this->state($order, [Status::QualityCheck]);
            $order->qualityChecks()->create([...$data, 'quality_cycle' => $order->quality_cycle, 'checked_by' => $actor->id, 'checked_at' => now()]);
            $this->event($order, $actor, $order->status, 'quality_checked');
        });
    }

    public function transition(ServiceOrder $order, User $actor, array $data): ServiceOrder
    {
        $next = Status::from($data['status']);
        $ability = match ($next) {
            Status::Cancelled => 'cancel', Status::ReadyForDelivery, Status::Delivered => 'deliver', default => 'technical'
        };

        return $this->locked($order, $actor, $ability, function ($order) use ($actor, $data, $next) {
            $allowed = match ($next) {
                Status::UnderEvaluation => [Status::Received, Status::Rejected],
                Status::InProgress => [Status::Approved, Status::QualityCheck],
                Status::QualityCheck => [Status::InProgress, Status::Rejected],
                Status::Completed => [Status::QualityCheck],
                Status::ReadyForDelivery => [Status::Completed],
                Status::Delivered => [Status::ReadyForDelivery],
                Status::Cancelled => array_filter(Status::cases(), fn ($state) => ! in_array($state, [Status::Delivered, Status::Cancelled], true)),
                default => [],
            };
            $this->state($order, $allowed);
            if ($next === Status::InProgress) {
                $this->ensure($order->quotes()->orderByDesc('version')->first()?->status === 'approved', 'É necessário aprovar o orçamento atual antes da execução.');
                $order->started_at ??= now();
            }
            if ($next === Status::QualityCheck) {
                $this->ensure($order->status === Status::Rejected || $order->workLogs()->exists(), 'Registre as atividades executadas antes dos testes.');
                $this->ensure(! empty($data['solution_description']), 'Informe a solução executada.');
                $order->solution_description = $data['solution_description'];
                $order->quality_cycle++;
            }
            if ($next === Status::Completed) {
                $check = $order->qualityChecks()->latest('id')->first();
                $this->ensure($check?->result === 'passed' && $check->quality_cycle === $order->quality_cycle, 'Registre um controle de qualidade aprovado nesta etapa.');
                $this->ensure(! empty($order->solution_description), 'Informe a solução executada antes da conclusão.');
                $this->ensure(! empty($data['final_result']), 'Informe o resultado final.');
                $order->completed_at = now();
                $order->completed_assignment_id = $order->assignments()->where('active_service_order_id', $order->id)->value('id');
                $order->completed_by = $actor->id;
                $order->final_result = $data['final_result'];
                $order->completion_notes = $data['notes'] ?? null;
            }
            if ($next === Status::Delivered) {
                $this->ensure($order->completed_at !== null && $order->delivered_at === null, 'A entrega exige conclusão e só pode ocorrer uma vez.');
                $this->ensure(! empty($data['delivery_recipient']), 'Informe quem recebeu o equipamento.');
                $order->delivered_at = now();
                $order->delivered_assignment_id = $order->assignments()->where('active_service_order_id', $order->id)->value('id');
                $order->delivered_by = $actor->id;
                $order->delivery_recipient = $data['delivery_recipient'];
                $order->delivery_notes = $data['notes'] ?? null;
            }
            if ($next === Status::Cancelled) {
                $this->ensure(! empty($data['notes']), 'Informe a justificativa do cancelamento.');
            }
            if (in_array($next, [Status::Cancelled, Status::Completed, Status::ReadyForDelivery, Status::Delivered], true) || ($next === Status::QualityCheck && $order->status === Status::Rejected)) {
                app(StockService::class)->releaseAll($order, $actor, 'Liberação pelo workflow: '.$next->label().'. '.($data['notes'] ?? ''));
            }
            $this->move($order, $actor, $next, 'transition', $data['notes'] ?? null);
        });
    }
}
