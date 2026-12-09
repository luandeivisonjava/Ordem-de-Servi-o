<?php

namespace App\Http\Requests\Team;

use App\Enums\UserRole;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TeamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows($this->route('operation') ? 'manage' : ($this->routeIs('admin.team.index') ? 'dashboard' : 'viewAny'), Employee::class)
            && (! $this->routeIs('admin.team.users*') || Gate::allows('manage', Employee::class));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('employee_code'))) {
            $this->merge(['employee_code' => strtoupper(trim($this->input('employee_code')))]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        if ($this->route('operation') === 'save') {
            return ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:30'],
                'role' => ['required', Rule::in(UserRole::staffValues())], 'is_active' => ['required', 'boolean'],
                'employee_code' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/D'],
                'mobile' => ['nullable', 'string', 'max:30'], 'job_title' => ['nullable', 'string', 'max:150'], 'department' => ['nullable', 'string', 'max:150'],
                'hire_date' => ['nullable', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:5000'], 'status' => ['required', Rule::in(['active', 'inactive', 'suspended'])],
                'technical_description' => ['nullable', 'string', 'max:5000'], 'service_capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
                'is_available' => ['required_if:role,technician', 'boolean'], 'technician_notes' => ['nullable', 'string', 'max:5000'],
                'specialty_ids' => ['required_if:role,technician', 'array', 'min:1', 'max:30'], 'specialty_ids.*' => ['integer', 'distinct', 'exists:technical_specialties,id'],
                'confirmed' => ['accepted'], 'reason' => ['required', 'string', 'max:5000']];
        }
        if ($this->route('operation') === 'specialty') {
            return ['name' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:5000'], 'is_active' => ['required', 'boolean']];
        }
        if ($this->route('operation') === 'reset') {
            return ['confirmed' => ['accepted'], 'reason' => ['required', 'string', 'max:5000']];
        }

        return ['search' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::in(array_column(UserRole::cases(), 'value'))],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'suspended'])], 'is_active' => ['nullable', 'boolean'],
            'technician_id' => ['nullable', 'integer', 'exists:users,id'], 'specialty_id' => ['nullable', 'integer', 'exists:technical_specialties,id'],
            'availability' => ['nullable', Rule::in(['available', 'unavailable'])], 'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), ['after_or_equal:from'])],
            'sort' => ['nullable', Rule::in(['name', 'newest', 'oldest'])], 'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'history_page' => ['nullable', 'integer', 'min:1', 'max:100000']];
    }
}
