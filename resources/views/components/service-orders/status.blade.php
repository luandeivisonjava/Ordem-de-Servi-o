@props(['status'])
<x-badges.badge :variant="match($status->value) {'delivered','completed' => 'success', 'cancelled','rejected' => 'danger', 'awaiting_approval','quality_check' => 'warning', default => 'info'}">{{ $status->label() }}</x-badges.badge>
