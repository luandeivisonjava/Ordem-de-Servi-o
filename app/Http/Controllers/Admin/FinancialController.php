<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\FinancialRequest;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\FinancialCategory;
use App\Models\FinancialEntry;
use App\Models\FinancialHistory;
use App\Models\ServiceOrder;
use App\Services\Finance\FinancialService;
use App\Support\EquipmentFields;
use App\Support\FinancialQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FinancialController extends Controller
{
    public function index(FinancialRequest $request)
    {
        $filters = $request->validated();
        $open = FinancialAccount::where('status', '!=', 'cancelled')->whereColumn('settled_cents', '<', 'net_cents');

        return view('admin.finance.dashboard', [...FinancialQueries::cash($filters), 'filters' => $filters,
            'openTotals' => (clone $open)->selectRaw('type, SUM(net_cents-settled_cents) AS total')->groupBy('type')->pluck('total', 'type'),
            'overdueCount' => (clone $open)->whereDate('due_on', '<', today())->count(),
            'upcoming' => (clone $open)->orderBy('due_on')->orderBy('id')->limit(8)->get()]);
    }

    public function accounts(FinancialRequest $request)
    {
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'newest';

        return view('admin.finance.accounts', ['filters' => $filters, 'categories' => FinancialCategory::orderBy('name')->get(),
            'accounts' => FinancialQueries::accounts($filters)->orderBy($sort === 'due' ? 'due_on' : 'id', $sort === 'newest' ? 'desc' : 'asc')->paginate(15)->withQueryString()]);
    }

    public function create(FinancialRequest $request)
    {
        Gate::authorize('manage', FinancialAccount::class);

        return $this->form(new FinancialAccount(['type' => $request->validated('type', 'receivable')]), $request);
    }

    private function form(FinancialAccount $account, FinancialRequest $request)
    {
        $search = $request->validated('search', '');
        $customers = Customer::when($search !== '', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($search)]))->orderBy('name')->limit(50)->get(['id', 'name']);
        if ($account->customer_id && ! $customers->contains('id', $account->customer_id)) {
            $customers->push(Customer::findOrFail($account->customer_id));
        }

        return view('admin.finance.form', compact('account', 'customers', 'search') + ['categories' => FinancialCategory::where('is_active', true)->orderBy('name')->get()]);
    }

    public function edit(FinancialRequest $request, FinancialAccount $account)
    {
        Gate::authorize('manage', FinancialAccount::class);
        abort_if($account->service_order_id || $account->entries()->exists() || $account->status === 'cancelled', 409);

        return $this->form($account, $request);
    }

    public function save(FinancialRequest $request, FinancialService $service, ?FinancialAccount $account = null)
    {
        $account = $service->save($request->user(), $request->validated(), $account);

        return redirect()->route('admin.finance.accounts.show', $account)->with('status', 'Conta salva com histórico.');
    }

    public function show(FinancialRequest $request, FinancialAccount $account)
    {
        Gate::authorize('view', $account);

        return view('admin.finance.show', ['account' => $account->load(['category', 'customer', 'serviceOrder', 'quote', 'createdBy']),
            'entries' => $account->entries()->with(['performedBy:id,name', 'reversal'])->orderBy('occurred_at')->orderBy('id')->paginate(15, ['*'], 'entries_page'),
            'histories' => $account->histories()->with('performedBy:id,name')->latest('id')->paginate(15, ['*'], 'history_page')]);
    }

    public function operation(FinancialRequest $request, FinancialAccount $account, FinancialService $service)
    {
        $operation = $request->route('operation');
        if ($operation === 'settle') {
            $service->record($request->user(), $account, $request->validated());
        } else {
            $service->change($request->user(), $account, $operation, $request->validated());
        }

        return redirect()->route('admin.finance.accounts.show', $account)->with('status', 'Operação financeira registrada.');
    }

    public function reverse(FinancialRequest $request, FinancialAccount $account, FinancialEntry $entry, FinancialService $service)
    {
        abort_unless($entry->financial_account_id === $account->id, 404);
        $service->record($request->user(), $account, $request->validated(), $entry);

        return redirect()->route('admin.finance.accounts.show', $account)->with('status', 'Estorno registrado; lançamento original preservado.');
    }

    public function sync(FinancialRequest $request, ServiceOrder $serviceOrder, FinancialService $service)
    {
        Gate::authorize('view', $serviceOrder);
        $account = $service->fromOrder($serviceOrder, $request->user());

        return redirect()->route('admin.finance.accounts.show', $account);
    }

    public function cash(FinancialRequest $request)
    {
        return view('admin.finance.cash', [...FinancialQueries::cash($request->validated()), 'filters' => $request->validated(), 'categories' => FinancialCategory::orderBy('name')->get()]);
    }

    public function history(FinancialRequest $request)
    {
        $ids = FinancialQueries::accounts($request->validated())->select('financial_accounts.id');

        return view('admin.finance.history', ['histories' => FinancialHistory::whereIn('financial_account_id', $ids)->with(['performedBy:id,name', 'account'])->latest('id')->paginate(20)->withQueryString()]);
    }

    public function categories(FinancialRequest $request)
    {
        return view('admin.finance.categories', ['categories' => FinancialCategory::withCount('accounts')->orderBy('type')->orderBy('name')->paginate(20)]);
    }

    public function category(FinancialRequest $request, ?FinancialCategory $category = null)
    {
        $data = $request->validated();
        DB::transaction(function () use ($category, $data) {
            if ($category) {
                $category = FinancialCategory::whereKey($category->id)->lockForUpdate()->firstOrFail();
                if ($category->type !== $data['type']) {
                    throw ValidationException::withMessages(['type' => 'Não é permitido alterar o tipo da categoria.']);
                }
            }
            if (FinancialCategory::where('type', $data['type'])->where('name_key', Str::slug($data['name']))->when($category, fn ($q) => $q->whereKeyNot($category->id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Categoria já cadastrada neste tipo.']);
            }
            if (Str::slug($data['name']) === '') {
                throw ValidationException::withMessages(['name' => 'Informe um nome válido.']);
            }
            if ($category) {
                $category->update($data);
            } else {
                FinancialCategory::create($data);
            }
        }, 3);

        return redirect()->route('admin.finance.categories')->with('status', 'Categoria salva.');
    }

    public function receipt(FinancialEntry $entry)
    {
        Gate::authorize('view', $entry->account);
        abort_unless($entry->receipt_path && Storage::disk('financial_receipts')->exists($entry->receipt_path), 404);
        $extension = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$entry->receipt_mime];

        return Storage::disk('financial_receipts')->download($entry->receipt_path, 'comprovante-'.$entry->id.'.'.$extension,
            ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }
}
