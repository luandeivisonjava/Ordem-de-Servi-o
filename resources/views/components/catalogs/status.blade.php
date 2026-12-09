@props(['active'])
<x-badges.badge :variant="$active?'success':'neutral'">{{ $active?'Ativo':'Inativo' }}</x-badges.badge>
