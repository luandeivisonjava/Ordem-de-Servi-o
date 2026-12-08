@props(['status'])
<x-badges.badge :variant="$status === \App\Enums\CustomerStatus::Active ? 'success' : 'neutral'">{{ $status->label() }}</x-badges.badge>
