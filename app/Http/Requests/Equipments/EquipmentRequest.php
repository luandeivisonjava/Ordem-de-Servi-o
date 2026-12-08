<?php

namespace App\Http\Requests\Equipments;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentVoltage;
use App\Http\Requests\Auth\AuthRequest;
use App\Models\Equipment;
use App\Models\EquipmentCategory;
use App\Support\EquipmentFields;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class EquipmentRequest extends AuthRequest
{
    public function authorize(): bool
    {
        $equipment = $this->route('equipment');

        return $equipment instanceof Equipment ? $this->user()->can('update', $equipment) : $this->user()->can('create', Equipment::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('serial_number'))) {
            $this->merge(['serial_number' => mb_strtoupper(trim($this->input('serial_number')))]);
        }
        $specs = $this->input('technical_specifications');
        if (is_array($specs)) {
            $specs = array_values(array_filter($specs, fn ($row) => ! is_array($row) || (($row['name'] ?? null) !== null && ($row['name'] ?? '') !== '') || (($row['value'] ?? null) !== null && ($row['value'] ?? '') !== '')));
            $this->merge(['technical_specifications' => $specs ?: null]);
        }
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'equipment_category_id' => ['required', 'integer', 'exists:equipment_categories,id'],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'brand' => ['nullable', 'string', 'max:100'], 'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['bail', 'nullable', 'string', 'max:100', Rule::unique('equipments', 'serial_number')->where('customer_id', is_scalar($this->input('customer_id')) ? $this->input('customer_id') : -1)->ignore($this->route('equipment'))],
            'asset_tag' => ['nullable', 'string', 'max:100'], 'color' => ['nullable', 'string', 'max:80'],
            'voltage' => ['nullable', Rule::enum(EquipmentVoltage::class)],
            'capacity' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999.999'],
            'capacity_unit' => ['nullable', 'required_with:capacity', Rule::in(array_keys(EquipmentFields::capacityUnits()))],
            'power' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999999999.99'],
            'screen_size' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:9999.99'],
            'description' => ['nullable', 'string', 'max:5000'], 'accessories' => ['nullable', 'string', 'max:5000'], 'condition_notes' => ['nullable', 'string', 'max:5000'],
            'technical_specifications' => ['nullable', 'array', 'max:20'],
            'technical_specifications.*' => ['array:name,value'],
            'technical_specifications.*.name' => ['required', 'string', 'max:80'],
            'technical_specifications.*.value' => ['required', 'string', 'max:255'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'status' => ['required', Rule::enum(EquipmentStatus::class)],
            'transfer_confirmed' => ['sometimes', 'boolean'],
            'transfer_notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('equipment_category_id')) {
                return;
            }
            $equipment = $this->route('equipment');
            $category = EquipmentCategory::find($this->input('equipment_category_id'));
            if ($category && $category->status !== EquipmentStatus::Active && (! $equipment || $equipment->equipment_category_id !== $category->id)) {
                $validator->errors()->add('equipment_category_id', 'Selecione uma categoria ativa. A categoria inativa só pode ser mantida no equipamento atual.');
            }
            if ($equipment && ! $validator->errors()->has('customer_id') && (string) $equipment->customer_id !== (string) $this->input('customer_id')) {
                if (! $this->user()->can('transfer', $equipment)) {
                    $validator->errors()->add('customer_id', 'Somente o administrador pode alterar o proprietário.');
                } elseif (! $this->boolean('transfer_confirmed')) {
                    $validator->errors()->add('customer_id', 'Confirme explicitamente a alteração de proprietário.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [...parent::messages(),
            Enum::class => 'Selecione uma opção válida para :attribute.',
            'exists' => 'Selecione um registro existente para :attribute.', 'integer' => 'Selecione uma opção válida para :attribute.',
            'serial_number.unique' => 'Este número de série já está cadastrado para o cliente selecionado.',
            'numeric' => 'Informe um número válido para :attribute.',
            'capacity.decimal' => 'Use no máximo 3 casas decimais para a capacidade.',
            'power.decimal' => 'Use no máximo 2 casas decimais para a potência.',
            'screen_size.decimal' => 'Use no máximo 2 casas decimais para o tamanho de tela.',
            'gt' => 'O campo :attribute deve ser maior que zero.', 'max.numeric' => 'O valor de :attribute excede o limite permitido.',
            'capacity.max' => 'A capacidade excede o limite permitido.', 'power.max' => 'A potência excede o limite permitido.', 'screen_size.max' => 'O tamanho de tela excede o limite permitido.',
            'array' => 'Informe uma estrutura válida para :attribute.', 'technical_specifications.max' => 'Informe no máximo 20 especificações.',
            'required_with' => 'Informe :attribute quando houver capacidade.', 'in' => 'Selecione uma opção válida para :attribute.',
            'date_format' => 'Informe uma data válida no formato ano-mês-dia.', 'before_or_equal' => 'A data de aquisição não pode ser futura.',
            'boolean' => 'Informe uma confirmação válida.',
        ];
    }

    public function attributes(): array
    {
        return ['transfer_notes' => 'observação da transferência', 'customer_id' => 'cliente', 'equipment_category_id' => 'categoria', 'name' => 'nome', 'brand' => 'marca', 'model' => 'modelo', 'serial_number' => 'número de série', 'asset_tag' => 'patrimônio', 'voltage' => 'voltagem', 'capacity' => 'capacidade', 'capacity_unit' => 'unidade de capacidade', 'power' => 'potência', 'screen_size' => 'tamanho de tela', 'color' => 'cor', 'description' => 'descrição', 'accessories' => 'acessórios', 'condition_notes' => 'estado do equipamento', 'purchase_date' => 'data de aquisição', 'status' => 'status', 'technical_specifications' => 'especificações', 'technical_specifications.*.name' => 'nome da especificação', 'technical_specifications.*.value' => 'valor da especificação', 'transfer_confirmed' => 'confirmação de transferência'];
    }
}
