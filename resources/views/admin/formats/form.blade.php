@extends('layouts.app')
@php($locked = $format->exists && ($format->offerings()->exists() || $format->cycle->status === 'closed'))
@section('title', $format->exists ? 'Formato de ciclo' : 'Crear formato')
@section('content')
<a class="back-link" href="{{ route('admin.formats.index') }}">← Formatos de ciclos</a><x-page-heading :title="$format->exists ? $format->name : 'Crear formato de ciclo'" subtitle="Configura un calendario común. Cada grupo conserva la copia que recibió al crearse."/>
@if($locked)
    <div class="card card-body">
        <p class="alert alert-info">{{ $format->cycle->status === 'closed' ? 'El ciclo académico está cerrado.' : 'Este formato ya fue utilizado por un grupo.' }}</p>
        <dl class="profile-data">
            <dt>Ciclo académico</dt><dd>{{ $format->cycle->code }}</dd>
            <dt>Disponible para grupos nuevos</dt><dd>{{ $format->active && $format->cycle->status !== 'closed' ? 'Sí' : 'No' }}</dd>
        </dl>
        <h2 class="h3">Cómputos y fechas</h2>
        @foreach($format->periods as $period)
            <h3 class="h4">Cómputo {{ $period->number }}</h3>
            <dl class="profile-data">
                <dt>Inicio</dt><dd>{{ $period->starts_on->format('d/m/Y') }}</dd>
                <dt>Fin</dt><dd>{{ $period->ends_on->format('d/m/Y') }}</dd>
            </dl>
        @endforeach
    </div>
@else
<div class="card"><div class="card-body"><form method="POST" action="{{ $format->exists ? route('admin.formats.update', $format) : route('admin.formats.store') }}"><input type="hidden" name="_form" value="{{ hash('sha256', 'admin/formats/form.blade.php:1'.'|'.($format->exists ? route('admin.formats.update', $format) : route('admin.formats.store'))) }}">@csrf @if($format->exists) @method('PUT') @endif
<div class="row"><div class="col-md-6"><x-form-field :scope="hash('sha256', 'admin/formats/form.blade.php:1'.'|'.($format->exists ? route('admin.formats.update', $format) : route('admin.formats.store')))" name="name" label="Nombre del formato" :value="$format->name" required maxlength="120" /></div><div class="col-md-6"><x-form-field :scope="hash('sha256', 'admin/formats/form.blade.php:1'.'|'.($format->exists ? route('admin.formats.update', $format) : route('admin.formats.store')))" name="cycle_id" label="Ciclo académico" :value="$format->cycle_id" :options="['' => 'Selecciona un ciclo'] + $cycles->pluck('code','id')->all()" required /></div></div>
<x-form-field :scope="hash('sha256', 'admin/formats/form.blade.php:1'.'|'.($format->exists ? route('admin.formats.update', $format) : route('admin.formats.store')))" name="active" label="Disponible para grupos nuevos" :value="(int) $format->active" :options="[1 => 'Sí', 0 => 'No']" required />
<div data-repeater data-max="12"><div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><h2 class="h3 mb-0">Cómputos y fechas</h2><button type="button" class="btn btn-sm btn-outline-dark" data-add-row>Agregar cómputo</button></div><div data-rows>
@foreach(\App\Support\FormState::old(hash('sha256', 'admin/formats/form.blade.php:1'.'|'.($format->exists ? route('admin.formats.update', $format) : route('admin.formats.store'))), 'periods', $format->exists ? $format->periods->map(fn($p) => ['number' => $p->number, 'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString()])->all() : [['number'=>1], ['number'=>2], ['number'=>3]]) as $i => $period)
<div class="row g-3 align-items-end mb-3" data-row><div class="col-md-2"><label class="form-label" for="period-number-{{ $i }}">Número</label><input id="period-number-{{ $i }}" class="form-control" name="periods[{{ $i }}][number]" type="number" min="1" max="99" value="{{ $period['number'] }}" required></div><div class="col-md-4"><label class="form-label" for="period-start-{{ $i }}">Inicio</label><input id="period-start-{{ $i }}" class="form-control" type="date" name="periods[{{ $i }}][starts_on]" value="{{ $period['starts_on'] ?? '' }}" required></div><div class="col-md-4"><label class="form-label" for="period-end-{{ $i }}">Fin</label><input id="period-end-{{ $i }}" class="form-control" type="date" name="periods[{{ $i }}][ends_on]" value="{{ $period['ends_on'] ?? '' }}" required></div><div class="col-md-2"><button type="button" class="btn btn-outline-secondary w-100" data-remove-row>Quitar</button></div></div>
@endforeach</div><template data-row-template><div class="row g-3 align-items-end mb-3" data-row><div class="col-md-2"><label class="form-label" for="period-number-__INDEX__">Número</label><input id="period-number-__INDEX__" class="form-control" name="periods[__INDEX__][number]" type="number" min="1" max="99" value="__NUMBER__" required></div><div class="col-md-4"><label class="form-label" for="period-start-__INDEX__">Inicio</label><input id="period-start-__INDEX__" class="form-control" type="date" name="periods[__INDEX__][starts_on]" required></div><div class="col-md-4"><label class="form-label" for="period-end-__INDEX__">Fin</label><input id="period-end-__INDEX__" class="form-control" type="date" name="periods[__INDEX__][ends_on]" required></div><div class="col-md-2"><button type="button" class="btn btn-outline-secondary w-100" data-remove-row>Quitar</button></div></div></template></div>
<p class="form-hint">Las fechas deben quedar dentro del ciclo y no superponerse. Un formato utilizado conserva sus fechas.</p>@if($format->exists)<x-form-field :scope="hash('sha256', 'admin/formats/form.blade.php:1'.'|'.($format->exists ? route('admin.formats.update', $format) : route('admin.formats.store')))" name="reason" label="Motivo de la modificación" maxlength="1000" />@endif<div class="form-actions"><button class="btn btn-primary" type="submit">Guardar formato</button><a class="btn btn-outline-secondary" href="{{ route('admin.formats.index') }}">Volver</a></div></form></div></div>
@endif
@endsection
