@extends('layouts.app')
@section('title', 'Elegir sesión para solicitar permiso')
@section('content')
    <a class="back-link" href="{{ route('requests.index') }}">← Permisos</a>
    <x-page-heading title="Elegir sesión para solicitar permiso" />
    <div class="card">
        <div class="list-group list-group-flush">
            @forelse($sessions as $session)
                <a class="list-group-item list-group-item-action" href="{{ route('requests.create', $session) }}">
                    <strong>{{ $session->offering->subject->name }} · Grupo {{ $session->offering->group_code }}</strong>
                    <span class="d-block">{{ $session->starts_at->timezone(config('smartaulaues.display_timezone'))->format('d/m/Y H:i') }} · {{ $session->state->label() }}</span>
                </a>
            @empty
                <p class="card-body mb-0">No hay sesiones disponibles para solicitar permiso. Puedes consultar tus clases en <a href="{{ route('calendar.index') }}">Calendario</a>.</p>
            @endforelse
        </div>
        @if($sessions->hasPages())<div class="card-footer">{{ $sessions->links() }}</div>@endif
    </div>
@endsection
