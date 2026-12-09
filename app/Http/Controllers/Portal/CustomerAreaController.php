<?php

namespace App\Http\Controllers\Portal;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PortalIndexRequest;
use App\Http\Requests\Portal\ProfileRequest;
use App\Models\Equipment;
use App\Models\ServiceOrderQuote;
use App\Models\User;
use App\Support\EquipmentFields;
use App\Support\FinancialQueries;
use App\Support\ServiceOrderQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerAreaController extends Controller
{
    public function equipments(PortalIndexRequest $request)
    {
        $filters = $request->validated();
        $query = Equipment::where('customer_id', $request->user()->customer?->id ?? -1)->with('category:id,name');
        $query->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($v)])->orWhereRaw("serial_number LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($v)])));

        return view('customer.equipments.index', ['equipments' => $query->latest('id')->paginate(15)->withQueryString()]);
    }

    public function equipment(PortalIndexRequest $request, string $equipment)
    {
        $equipment = Equipment::where('customer_id', $request->user()->customer?->id ?? -1)->with('category:id,name')->findOrFail($equipment);

        return view('customer.equipments.show', ['equipment' => $equipment, 'orders' => ServiceOrderQueries::filtered($request->user(), [])->where('equipment_id', $equipment->id)->with('equipment:id,name')->latest('id')->paginate(15)]);
    }

    public function quotes(PortalIndexRequest $request)
    {
        $filters = $request->validated();
        $query = ServiceOrderQuote::whereHas('serviceOrder', fn ($q) => $q->where('customer_id', $request->user()->customer?->id ?? -1))->with('serviceOrder:id,order_number');
        $query->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($filters['search'] ?? null, fn ($q, $v) => $q->whereHas('serviceOrder', fn ($q) => $q->whereRaw("order_number LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($v)])));

        return view('customer.quotes.index', ['quotes' => $query->latest('id')->paginate(15)->withQueryString()]);
    }

    private function accounts(Request $request, array $filters = [])
    {
        return FinancialQueries::accounts([...$filters, 'type' => 'receivable', 'customer_id' => $request->user()->customer?->id ?? -1]);
    }

    public function finance(PortalIndexRequest $request)
    {
        return view('customer.finance.index', ['accounts' => $this->accounts($request, $request->validated())->orderBy('due_on')->orderBy('id')->paginate(15)->withQueryString()]);
    }

    public function account(PortalIndexRequest $request, string $account)
    {
        $account = $this->accounts($request)->findOrFail($account);

        return view('customer.finance.show', ['account' => $account, 'entries' => $account->entries()->with('reversal')->orderBy('occurred_at')->orderBy('id')->paginate(15)]);
    }

    public function profile(Request $request)
    {
        return view('customer.profile', ['customer' => $request->user()->customer, 'user' => $request->user()]);
    }

    public function updateProfile(ProfileRequest $request)
    {
        DB::transaction(function () use ($request) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->role === UserRole::Customer && $user->canAccessSystem() && $user->access_version === $request->user()->access_version, 403);
            $customer = $user->customer()->lockForUpdate()->firstOrFail();
            $data = $request->validated();
            $user->fill(collect($data)->only(['name', 'phone'])->all())->save();
            $customer->fill(collect($data)->only(['name', 'phone', 'whatsapp', 'zip_code', 'address', 'address_number', 'complement', 'neighborhood', 'city', 'state'])->all())->save();
        });

        return redirect()->route('portal.profile.edit')->with('status', 'Dados pessoais atualizados.');
    }
}
