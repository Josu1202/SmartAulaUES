@extends('layouts.app')
@section('title', 'Lote de etiquetas NFC')
@section('content')
@php
    $entry = $batch['entries'][$batch['current']] ?? null;
    $pending = in_array($entry['status'] ?? null, ['pending', 'leased'], true);
    $labels = [
        'ready' => 'Por preparar', 'pending' => 'Esperando terminal', 'leased' => 'En terminal',
        'confirmed' => 'Confirmada', 'skipped' => 'Omitida', 'expired' => 'Vencida', 'replaced' => 'Alta sustituida o revocada',
        'cancelled' => 'Cancelada', 'incompatible' => 'Etiqueta incompatible', 'write_error' => 'Error de escritura',
        'readback_error' => 'Error de lectura posterior', 'timeout' => 'Tiempo agotado',
    ];
@endphp
<a class="back-link" href="{{ route('admin.terminal-jobs.index') }}">← Escritura NFC en terminal</a>
<x-page-heading title="Lote de etiquetas NFC" :subtitle="$batch['terminal_name']" />
<section class="card card-body mb-3"
    @if($pending)
        data-terminal-batch-signal="{{ route('admin.terminal-jobs.batch.signal', $batch['id']) }}"
        data-command="{{ $entry['command_id'] }}" data-status="{{ $entry['status'] }}"
    @endif>
    <p role="status"><strong>{{ $batch['confirmed'] }} de {{ count($batch['entries']) }} etiquetas confirmadas</strong></p>
    @if($entry)
        <h2 class="h4">Turno {{ $batch['current'] + 1 }} · {{ $entry['name'] }}</h2>
        <p>{{ $entry['code'] }} · {{ $labels[$entry['status']] }}</p>
        @if($pending)
            <p>Acerca una etiqueta vacía cuando la terminal lo indique. Retírala y vuelve a acercar esa misma etiqueta para que la terminal compruebe la escritura.</p>
            <div class="mb-3">
                <a class="btn btn-outline-dark" href="{{ route('admin.terminal-jobs.batch.show') }}">Actualizar estado</a>
            </div>
            <form method="post" action="{{ route('admin.terminal-jobs.cancel', $entry['command_id']) }}">
                @csrf
                @method('DELETE')
                <label class="form-label" for="batch-cancel-reason">Motivo para cancelar la escritura en curso</label>
                <input class="form-control mb-2" id="batch-cancel-reason" name="reason" minlength="5" maxlength="255" required>
                <button class="btn btn-outline-danger">Cancelar escritura</button>
            </form>
        @else
            @php($ready = $entry['status'] === 'ready')
            @if($entry['status'] === 'ready')
                <p>Usa una etiqueta vacía para este estudiante y mantén separadas las etiquetas que ya confirmaste.</p>
            @else
                <p>Vuelve a preparar el turno para usar otra etiqueta o deja a este estudiante pendiente para después.</p>
            @endif
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach([($ready ? 'prepare' : 'retry') => ($ready ? 'Preparar etiqueta de este turno' : 'Reintentar turno'), 'skip' => 'Omitir estudiante'] as $operation => $label)
                    <form method="post" action="{{ route('admin.terminal-jobs.batch.operate', [$batch['id'], $operation]) }}">
                        @csrf
                        <input type="hidden" name="command_id" value="{{ $entry['command_id'] }}">
                        <button class="btn {{ $operation === 'skip' ? 'btn-outline-dark' : 'btn-primary' }}">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        @endif
    @else
        <h2 class="h4">Lote terminado</h2>
    @endif
    @unless($pending)
        <form method="post" action="{{ route('admin.terminal-jobs.batch.operate', [$batch['id'], 'finish']) }}">
            @csrf
            <input type="hidden" name="command_id" value="{{ $entry['command_id'] ?? '' }}">
            <button class="btn btn-outline-secondary">{{ $entry ? 'Cerrar lote' : 'Volver a escritura NFC' }}</button>
        </form>
    @endunless
</section>
<div class="card table-responsive">
    <table class="table table-vcenter mobile-records mobile-records-compact">
        <thead><tr><th>Estudiante</th><th>Carné</th><th>Estado</th></tr></thead>
        <tbody>
            @foreach($batch['entries'] as $index => $student)
                <tr @if($index === $batch['current']) aria-current="step" @endif>
                    <td class="mobile-record-wide"><strong>{{ $student['name'] }}</strong></td>
                    <td><span class="mobile-record-label" aria-hidden="true">Carné</span>{{ $student['code'] }}</td>
                    <td><span class="mobile-record-label" aria-hidden="true">Estado</span>{{ $labels[$student['status']] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
