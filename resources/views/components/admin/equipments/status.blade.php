@props(['status'])
<x-badges.badge :variant="$status === \App\Enums\EquipmentStatus::Active ? 'success' : 'neutral'">{{ $status->label() }}</x-badges.badge>
