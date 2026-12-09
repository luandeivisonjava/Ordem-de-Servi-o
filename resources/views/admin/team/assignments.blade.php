@extends('admin.team.layout')
@section('team-content')<x-cards.card title="Histórico de atribuições"><x-team.assignments :assignments="$assignments" show-order /></x-cards.card>
@endsection
