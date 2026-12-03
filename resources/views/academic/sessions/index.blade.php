@extends('layouts.app')
@section('title', 'Sesiones y asistencia')
@section('content')
<x-page-heading title="Sesiones y asistencia" subtitle="Consulta las clases y abre el registro de cada sesión autorizada."/>
<div class="card">
    <form class="filter-bar filter-bar-aligned" method="GET">
        @include('academic.offerings.catalog-filters')
        <div>
            <label class="form-label" for="offering_id">Grupo</label>
            <select class="form-select" id="offering_id" name="offering_id">
                <option value="">Todos los grupos visibles</option>
                @foreach($offerings as $offering)
                    <option value="{{ $offering->id }}" @selected((string)request('offering_id') === (string)$offering->id)>
                        {{ $offering->subject->name }} · {{ $offering->group_code }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="state">Estado</label>
            <select class="form-select" id="state" name="state">
                <option value="">Todos los estados</option>
                @foreach(\App\Enums\SessionState::cases() as $state)
                    <option value="{{ $state->value }}" @selected(request('state') === $state->value)>{{ $state->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label" for="session-date">Fecha (El Salvador)</label>
            <input class="form-control" id="session-date" type="date" name="date" value="{{ request('date') }}">
        </div>
        <div class="filter-actions">
            <button class="btn btn-primary">Filtrar</button>
            <a class="btn btn-outline-secondary" href="{{ route('sessions.index') }}">Limpiar</a>
        </div>
    </form>
    @if($sessions->isEmpty())
        <p class="card-body mb-0">No hay sesiones con estos filtros. <a href="{{ route('sessions.index') }}">Limpiar filtros</a></p>
    @else
        <div class="table-responsive">
            <table class="table table-vcenter mobile-records mobile-records-compact">
                <thead><tr><th>Clase</th><th>Fecha y hora</th><th>Cómputo</th><th>Estado</th><th>Detalle</th></tr></thead>
                <tbody>
                    @foreach($sessions as $session)
                        @php
                            $start = $session->starts_at->timezone(config('smartaulaues.display_timezone'));
                            $end = $session->schedulingEnd()->timezone(config('smartaulaues.display_timezone'));
                        @endphp
                        <tr>
                            <td class="mobile-record-wide">
                                <strong>{{ $session->offering->subject->name }}</strong>
                                <div class="text-secondary">{{ $session->offering->cycle->code }} · Grupo {{ $session->offering->group_code }}</div>
                            </td>
                            <td class="mobile-record-wide">
                                <span class="mobile-record-label" aria-hidden="true">Fecha y hora</span>
                                <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('d/m/Y H:i') }}</time>
                                a <time datetime="{{ $end->toIso8601String() }}">{{ $end->format($start->isSameDay($end) ? 'H:i' : 'd/m/Y H:i') }}</time>
                            </td>
                            <td><span class="mobile-record-label" aria-hidden="true">Cómputo</span>{{ $session->period->number }}</td>
                            <td><span class="mobile-record-label" aria-hidden="true">Estado</span><span class="badge-soft">{{ $session->state->label() }}</span></td>
                            <td class="mobile-record-wide"><a class="btn btn-sm btn-outline-dark" href="{{ route('sessions.show', $session) }}">Abrir sesión</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if($sessions->hasPages())<div class="card-footer">{{ $sessions->links() }}</div>@endif
</div>
@endsection
