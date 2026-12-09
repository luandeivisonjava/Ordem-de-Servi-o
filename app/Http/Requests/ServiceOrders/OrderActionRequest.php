<?php

namespace App\Http\Requests\ServiceOrders;

use App\Enums\ServiceOrderStatus;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Rules\SafeServiceOrderPhoto;
use Illuminate\Validation\Rule;

class OrderActionRequest extends OrderInputRequest
{
    public function operation(): string
    {
        return (string) $this->route('operation');
    }

    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');
        if (! $order instanceof ServiceOrder) {
            return false;
        }
        if ($this->operation() === 'assign' && ! $this->filled('assigned_technician_id')) {
            return $this->user()->can('manage', Employee::class);
        }
        $ability = match ($this->operation()) {
            'receive' => 'receive', 'assess', 'work', 'quality' => 'technical', 'prepare' => 'quote', 'decide' => 'decide', 'assign' => 'assign',
            'transition' => match ($this->input('status')) {
                'cancelled' => 'cancel', 'ready_for_delivery', 'delivered' => 'deliver', default => 'technical'
            },
            default => 'unknown',
        };

        return $this->user()->can($ability, $order);
    }

    public function rules(): array
    {
        $text = ['nullable', 'string', 'max:5000'];
        $required = ['required', 'string', 'max:5000'];

        return match ($this->operation()) {
            'receive' => ['physical_condition' => $required, 'functional_condition' => $required, 'reported_accessories' => $text,
                'appearance_notes' => $text, 'customer_observations' => $text, 'photos' => ['required', 'array', 'min:5', 'max:20'],
                'photos.*' => ['bail', 'required', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240', new SafeServiceOrderPhoto],
                'photo_descriptions' => ['nullable', 'array', 'max:20'], 'photo_descriptions.*' => ['nullable', 'string', 'max:1000'], 'share_photos' => ['sometimes', 'boolean']],
            'assess' => ['identified_problem' => $required, 'diagnosis' => $required, 'probable_cause' => $text,
                'recommended_services' => $required, 'required_parts' => $text, 'technical_notes' => $text, 'customer_visible' => ['sometimes', 'boolean']],
            'prepare' => ['items' => ['required', 'array', 'min:1', 'max:30'], 'items.*' => ['array:item_type,description,quantity,unit_price,total,service_id,product_id'],
                'items.*.item_type' => ['required', Rule::in(['service', 'part'])], 'items.*.description' => ['nullable', 'required_without_all:items.*.service_id,items.*.product_id', 'string', 'max:255'],
                'items.*.service_id' => ['nullable', 'integer', 'exists:services,id'], 'items.*.product_id' => ['nullable', 'integer', 'exists:products,id'],
                'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'], 'items.*.unit_price' => ['nullable', 'required_without_all:items.*.service_id,items.*.product_id', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D'],
                'discount' => ['nullable', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/D'], 'notes' => $text],
            'decide' => ['quote_id' => ['required', 'integer'], 'decision' => ['required', Rule::in(['approved', 'rejected'])], 'notes' => ['nullable', 'required_if:decision,rejected', 'string', 'max:5000']],
            'work' => ['description' => $required, 'work_started_at' => ['required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now'],
                'work_finished_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:work_started_at', 'before_or_equal:now'], 'notes' => $text],
            'quality' => ['procedures' => $required, 'result' => ['required', Rule::in(['passed', 'failed'])], 'notes' => $text],
            'assign' => ['assigned_technician_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'technician')], 'notes' => $required,
                'assignment_version' => ['required', 'integer', 'min:0'], 'availability_override' => ['sometimes', 'boolean'], 'override_reason' => ['nullable', 'string', 'max:5000']],
            'transition' => ['status' => ['required', Rule::enum(ServiceOrderStatus::class)], 'notes' => $text,
                'solution_description' => ['nullable', 'required_if:status,quality_check', 'string', 'max:5000'],
                'final_result' => ['nullable', 'required_if:status,completed', 'string', 'max:5000'],
                'delivery_recipient' => ['nullable', 'required_if:status,delivered', 'string', 'max:255']],
            default => [],
        };
    }

    public function messages(): array
    {
        return [...parent::messages(), 'photos.min' => 'Envie pelo menos cinco fotografias válidas.', 'photos.max' => 'Envie no máximo vinte fotografias.',
            'photos.*.image' => 'Envie uma imagem válida.', 'photos.*.mimetypes' => 'Aceitamos apenas JPEG, PNG e WebP.',
            'photos.*.max' => 'Cada fotografia deve ter no máximo 10 MB.', 'regex' => 'Informe um valor válido com até duas casas decimais.',
            'required_if' => 'Preencha :attribute para esta operação.', 'date_format' => 'Informe uma data e hora válidas.', 'in' => 'Selecione uma opção válida.'];
    }
}
