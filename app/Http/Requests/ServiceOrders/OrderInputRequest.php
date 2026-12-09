<?php

namespace App\Http\Requests\ServiceOrders;

use App\Http\Requests\Auth\AuthRequest;

abstract class OrderInputRequest extends AuthRequest
{
    public function attributes(): array
    {
        return ['customer_id' => 'cliente', 'equipment_id' => 'equipamento', 'assigned_technician_id' => 'técnico', 'reported_problem' => 'problema relatado',
            'service_type' => 'tipo de atendimento', 'priority' => 'prioridade', 'status' => 'status', 'initial_observations' => 'observações iniciais', 'internal_notes' => 'notas internas',
            'estimated_completion_at' => 'previsão de conclusão', 'photos' => 'fotografias', 'physical_condition' => 'condição física', 'functional_condition' => 'condição funcional',
            'reported_accessories' => 'acessórios', 'appearance_notes' => 'aparência', 'customer_observations' => 'observações do cliente', 'photo_descriptions' => 'descrições das fotos',
            'identified_problem' => 'problema identificado', 'diagnosis' => 'diagnóstico', 'probable_cause' => 'causa provável', 'recommended_services' => 'serviços recomendados',
            'required_parts' => 'peças necessárias', 'technical_notes' => 'observações técnicas', 'items' => 'itens', 'items.*.description' => 'descrição do item',
            'items.*.quantity' => 'quantidade', 'items.*.unit_price' => 'valor unitário', 'discount' => 'desconto', 'notes' => 'observação', 'quote_id' => 'orçamento',
            'decision' => 'decisão', 'description' => 'atividade', 'work_started_at' => 'início da atividade', 'work_finished_at' => 'término da atividade',
            'procedures' => 'procedimentos de teste', 'result' => 'resultado', 'solution_description' => 'solução executada', 'final_result' => 'resultado final',
            'delivery_recipient' => 'nome de quem recebeu', 'search' => 'pesquisa', 'from' => 'data inicial', 'until' => 'data final', 'technician_id' => 'técnico', 'page' => 'página'];
    }

    public function messages(): array
    {
        return [...parent::messages(), 'exists' => 'Selecione um registro válido para :attribute.', 'integer' => 'Informe um número inteiro válido para :attribute.',
            'min.numeric' => 'O valor de :attribute deve ser no mínimo :min.', 'max.numeric' => 'O valor de :attribute deve ser no máximo :max.',
            'date_format' => 'Informe uma data válida para :attribute.', 'after_or_equal' => 'A data de :attribute deve ser igual ou posterior à referência.',
            'before_or_equal' => 'A data de :attribute não pode ultrapassar a referência.', 'Illuminate\Validation\Rules\Enum' => 'Selecione uma opção válida para :attribute.',
            'boolean' => 'Informe uma opção válida para :attribute.', 'array' => 'Informe uma lista válida para :attribute.', 'in' => 'Selecione uma opção válida para :attribute.'];
    }
}
