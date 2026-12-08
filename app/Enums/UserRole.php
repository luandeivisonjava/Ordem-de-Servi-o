<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Attendant = 'attendant';
    case Technician = 'technician';
    case Finance = 'finance';
    case Viewer = 'viewer';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Attendant => 'Atendente',
            self::Technician => 'Técnico',
            self::Finance => 'Financeiro',
            self::Viewer => 'Consulta',
            self::Customer => 'Cliente',
        };
    }

    public function dashboardRoute(): string
    {
        return $this === self::Customer ? 'portal.dashboard' : 'admin.dashboard';
    }

    public static function staffValues(): array
    {
        return array_values(array_map(
            fn (self $role) => $role->value,
            array_filter(self::cases(), fn (self $role) => $role !== self::Customer),
        ));
    }
}
