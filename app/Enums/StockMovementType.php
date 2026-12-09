<?php

namespace App\Enums;

enum StockMovementType: string
{
    case InitialBalance = 'initial_balance';
    case Entry = 'entry';
    case Exit = 'exit';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case Reservation = 'reservation';
    case ReservationRelease = 'reservation_release';
    case Consumption = 'service_order_consumption';
    case Return = 'service_order_return';

    public static function options(): array
    {
        return ['initial_balance' => 'Saldo inicial', 'entry' => 'Entrada', 'exit' => 'Saída manual', 'adjustment_in' => 'Ajuste positivo', 'adjustment_out' => 'Ajuste negativo',
            'reservation' => 'Reserva', 'reservation_release' => 'Liberação de reserva', 'service_order_consumption' => 'Consumo na OS', 'service_order_return' => 'Devolução da OS'];
    }

    public function label(): string
    {
        return self::options()[$this->value];
    }
}
