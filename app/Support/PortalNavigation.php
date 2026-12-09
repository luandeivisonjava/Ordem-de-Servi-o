<?php

namespace App\Support;

class PortalNavigation
{
    public static function items(): array
    {
        $routes = ['portal.dashboard' => 'Início', 'portal.service-orders.index' => 'Minhas Ordens de Serviço', 'portal.equipments.index' => 'Meus Equipamentos', 'portal.quotes.index' => 'Orçamentos', 'portal.finance.index' => 'Financeiro', 'notifications.index' => 'Notificações', 'portal.profile.edit' => 'Meu Perfil'];

        return collect($routes)->map(fn ($label, $route) => ['label' => $label, 'href' => route($route), 'active' => request()->routeIs($route)])->values()->all();
    }
}
