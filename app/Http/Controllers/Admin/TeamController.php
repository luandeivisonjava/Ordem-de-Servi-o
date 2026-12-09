<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamRequest;
use App\Models\Employee;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderAssignment;
use App\Models\TeamHistory;
use App\Models\TechnicalSpecialty;
use App\Models\User;
use App\Services\Team\TeamAssignments;
use App\Services\Team\TeamService;
use App\Support\TeamQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    public function index(TeamRequest $request)
    {
        $active = ServiceOrder::whereNotIn('status', TeamAssignments::CLOSED);
        $techs = TeamAssignments::eligible()->count();
        $activeTechs = User::where('role', 'technician')->where('is_active', true)->whereHas('employee', fn ($q) => $q->where('status', 'active'))->count();

        return view('admin.team.dashboard', ['activeEmployees' => Employee::where('status', 'active')->whereHas('user', fn ($q) => $q->where('is_active', true))->count(),
            'activeTechnicians' => $activeTechs, 'availableTechnicians' => $techs, 'unavailableTechnicians' => $activeTechs - $techs,
            'assignedOrders' => (clone $active)->whereNotNull('assigned_technician_id')->count(), 'unassignedOrders' => (clone $active)->whereNull('assigned_technician_id')->count(),
            'technicians' => TeamQueries::workload($request->validated())->paginate(15)->withQueryString(),
            'assignments' => ServiceOrderAssignment::with(['serviceOrder:id,order_number', 'technician:id,name', 'previousTechnician:id,name', 'assignedBy:id,name'])->latest('id')->limit(10)->get()]);
    }

    public function employees(TeamRequest $request)
    {
        $filters = $request->validated();
        $sort = $filters['sort'] ?? 'newest';

        return view('admin.team.employees', ['filters' => $filters, 'employees' => TeamQueries::employees($filters)->orderBy($sort === 'name' ? 'employee_code' : 'id', $sort === 'newest' ? 'desc' : 'asc')->paginate(15)->withQueryString()]);
    }

    public function users(TeamRequest $request)
    {
        $filters = $request->validated();
        $q = User::with('employee')->when($filters['search'] ?? null, fn ($q, $v) => TeamQueries::search($q, $v))
            ->when($filters['role'] ?? null, fn ($q, $v) => $q->where('role', $v))->when(isset($filters['is_active']), fn ($q) => $q->where('is_active', $filters['is_active']));

        return view('admin.team.users', ['filters' => $filters, 'users' => $q->orderBy(($filters['sort'] ?? 'name') === 'name' ? 'name' : 'id', ($filters['sort'] ?? 'name') === 'newest' ? 'desc' : 'asc')->orderBy('id')->paginate(15)->withQueryString()]);
    }

    public function create(TeamRequest $request)
    {
        Gate::authorize('manage', Employee::class);

        return view('admin.team.form', ['record' => (new User)->forceFill(['role' => 'attendant']), 'specialties' => TechnicalSpecialty::orderBy('name')->get()]);
    }

    public function edit(TeamRequest $request, User $user)
    {
        Gate::authorize('manage', Employee::class);
        abort_if($user->role->value === 'customer', 403);

        return view('admin.team.form', ['record' => $user->load('employee.technicianProfile.specialties'), 'specialties' => TechnicalSpecialty::orderBy('name')->get()]);
    }

    public function show(TeamRequest $request, Employee $employee)
    {
        return view('admin.team.show', ['employee' => $employee->load(['user', 'technicianProfile.specialties']),
            'histories' => Gate::allows('manage', Employee::class) ? TeamHistory::where('user_id', $employee->user_id)->with('performedBy:id,name')->latest('id')->paginate(15, ['*'], 'history_page') : null,
            'orders' => $employee->user->assignedServiceOrders()->with(['equipment:id,name'])->whereNotIn('status', TeamAssignments::CLOSED)->latest('id')->paginate(10)]);
    }

    public function user(TeamRequest $request, User $user)
    {
        return view('admin.team.user', ['record' => $user->load('employee'), 'histories' => TeamHistory::where('user_id', $user->id)->with('performedBy:id,name')->latest('id')->paginate(15)]);
    }

    public function save(TeamRequest $request, TeamService $service, ?User $user = null)
    {
        $user = $service->save($request->user(), $request->validated(), $user);

        return redirect()->route('admin.team.employees.show', $user->employee)->with('status', 'Cadastro e alterações de acesso registrados. Use o fluxo seguro de redefinição para estabelecer a senha.');
    }

    public function reset(TeamRequest $request, User $user, TeamService $service)
    {
        $service->resetPassword($request->user(), $user, $request->validated('reason'));

        return back()->with('status', 'Link seguro de redefinição solicitado para o e-mail do funcionário.');
    }

    public function specialties(TeamRequest $request)
    {
        return view('admin.team.specialties', ['specialties' => TechnicalSpecialty::withCount('technicians')->orderBy('name')->paginate(20)]);
    }

    public function specialty(TeamRequest $request, ?TechnicalSpecialty $specialty = null)
    {
        $data = $request->validated();
        DB::transaction(function () use ($data, $specialty) {
            if ($specialty) {
                $specialty = TechnicalSpecialty::lockForUpdate()->findOrFail($specialty->id);
            }
            if (Str::slug($data['name']) === '' || TechnicalSpecialty::where('name_key', Str::slug($data['name']))->when($specialty, fn ($q) => $q->whereKeyNot($specialty->id))->exists()) {
                throw ValidationException::withMessages(['name' => 'Informe uma especialidade válida e sem duplicações.']);
            }
            if ($specialty) {
                $specialty->update($data);
            } else {
                TechnicalSpecialty::create($data);
            }
        }, 3);

        return back()->with('status', 'Especialidade salva. Vínculos históricos preservados.');
    }

    public function workload(TeamRequest $request)
    {
        return view('admin.team.workload', ['filters' => $request->validated(), 'technicians' => TeamQueries::workload($request->validated())->paginate(15)->withQueryString(),
            'options' => User::where('role', 'technician')->orderBy('name')->get(['id', 'name']), 'specialties' => TechnicalSpecialty::orderBy('name')->get()]);
    }

    public function assignments(TeamRequest $request)
    {
        $f = $request->validated();

        return view('admin.team.assignments', ['assignments' => ServiceOrderAssignment::with(['serviceOrder:id,order_number', 'technician:id,name', 'previousTechnician:id,name', 'assignedBy:id,name'])
            ->when($f['technician_id'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('technician_id', $v)->orWhere('previous_technician_id', $v)))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('started_at', '>=', $v.' 00:00:00'))->when($f['until'] ?? null, fn ($q, $v) => $q->where('started_at', '<=', $v.' 23:59:59'))
            ->latest('id')->paginate(20)->withQueryString()]);
    }

    public function assignment(TeamRequest $request, ServiceOrder $serviceOrder)
    {
        Gate::authorize('assign', $serviceOrder);

        return view('admin.team.assignment', ['order' => $serviceOrder->load('assignedTechnician:id,name'), ...TeamQueries::assignmentData($serviceOrder),
            'technicians' => User::where('role', 'technician')->where('is_active', true)->whereHas('employee', fn ($q) => $q->where('status', 'active')->whereHas('technicianProfile'))->orderBy('name')->get(['id', 'name'])]);
    }
}
