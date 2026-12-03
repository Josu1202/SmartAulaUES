@extends('layouts.app')
@section('title', 'Permisos')
@section('content')
<x-page-heading title="Permisos" subtitle="Consulta solicitudes preventivas y justificaciones de las sesiones autorizadas."/>
@if(auth()->user()->role === \App\Enums\Role::Student)
    <p><a href="{{ route('requests.eligible') }}" class="btn btn-primary">Solicitar permiso</a></p>
@endif
@php($statuses = ['pending' => 'Pendiente', 'approved' => 'Aprobado', 'rejected' => 'Rechazado'])
<div class="card">
    <form class="filter-bar filter-bar-aligned" method="GET">
        @include('academic.offerings.catalog-filters')
        <div>
            <label class="form-label" for="status">Estado</label>
            <select class="form-select" id="status" name="status">
                <option value="">Todos los estados</option>
                @foreach(['pending' => 'Pendientes', 'approved' => 'Aprobados', 'rejected' => 'Rechazados'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Filtrar</button>
            <a class="btn btn-outline-secondary" href="{{ route('requests.index') }}">Limpiar</a>
        </div>
    </form>

    @if($requests->isEmpty())
        <p class="card-body mb-0">No hay permisos con estos filtros. <a href="{{ route('requests.index') }}">Limpiar filtros</a></p>
    @else
        <div class="table-responsive">
            <table class="table table-vcenter mobile-records mobile-records-compact" role="table">
                <thead><tr><th scope="col">Estudiante</th><th scope="col">Materia</th><th scope="col">Sesión</th><th scope="col">Estado</th><th scope="col">Detalle</th></tr></thead>
                <tbody>
                    @foreach($requests as $record)
                        @php($startsAt = $record->session->starts_at->timezone(config('smartaulaues.display_timezone')))
                        <tr>
                            <td class="mobile-record-wide"><strong>{{ $record->enrollment->student->name }}</strong></td>
                            <td class="mobile-record-wide">{{ $record->offering->subject->name }}</td>
                            <td>
                                <span class="mobile-record-label" aria-hidden="true">Sesión</span>
                                <time datetime="{{ $startsAt->toIso8601String() }}">{{ $startsAt->format('d/m/Y H:i') }}</time>
                            </td>
                            <td>
                                <span class="mobile-record-label" aria-hidden="true">Estado</span>
                                <span class="badge-soft">{{ $statuses[$record->status] }}</span>
                            </td>
                            <td class="mobile-record-wide"><a class="btn btn-sm btn-outline-dark" href="{{ route('requests.show', $record) }}">Revisar</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if($requests->hasPages())<div class="card-footer">{{ $requests->links() }}</div>@endif
</div>
@endsection
