@extends('layouts.app')
@section('title', 'Escritura NFC en terminal')
@section('content')
<a class="back-link" href="{{ route('admin.credentials.index') }}">← Credenciales NFC</a>
<x-page-heading title="Escritura NFC en terminal" subtitle="La credencial se activa cuando la terminal vuelve a leer la etiqueta y el servidor confirma." />
<section class="card card-body mb-3" aria-labelledby="write-student-search">
<h2 class="h4" id="write-student-search">Estudiantes activos</h2>
<form method="get" class="row g-2 align-items-end">
    <div class="col-md">
        <label class="form-label" for="write-search">Buscar por nombre o carné</label>
        <input id="write-search" name="q" class="form-control" maxlength="80" value="{{ request('q') }}">
    </div>
    <div class="col-md">
        <label class="form-label" for="write-year">Año de carrera</label>
        <select id="write-year" name="study_year" class="form-select">
            <option value="">Todos los años</option>
            @foreach(\App\Models\User::studyLevels() as $level => $label)
                <option value="{{ $level }}" @selected((string) request('study_year') === (string) $level)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-auto"><button class="btn btn-outline-dark">Buscar</button></div>
</form>
@if($students->isEmpty())<p class="text-secondary mb-0">No hay estudiantes activos para esta búsqueda.</p>@endif
{{ $students->links() }}
</section>
<section class="card card-body mb-3">
    <details @if($hasBatch || $errors->has('batch') || $errors->has('student_ids')) open @endif>
        <summary class="fw-semibold">Emisión secuencial por lote</summary>
        @if($hasBatch)
            <a class="btn btn-outline-dark mt-3" href="{{ route('admin.terminal-jobs.batch.show') }}">Continuar lote en curso</a>
        @elseif($terminals->isNotEmpty() && $students->isNotEmpty())
            <p class="mt-3">Selecciona estudiantes de esta página. Prepara una etiqueta nueva para cada estudiante y espera la confirmación antes de avanzar.</p>
            <form method="post" action="{{ route('admin.terminal-jobs.batch.start') }}" data-selection-form>
                @csrf
                <fieldset class="mb-3">
                    <legend class="form-label">Estudiantes del lote</legend>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <label class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" data-select-all>
                            <span class="form-check-label">Seleccionar todos</span>
                        </label>
                        <span class="text-secondary" data-selection-count aria-live="polite">0 seleccionados</span>
                    </div>
                    @foreach($students as $student)
                        <label class="form-check">
                            <input class="form-check-input" type="checkbox" name="student_ids[]" value="{{ $student->id }}" data-select-student @checked(in_array((string) $student->id, (array) old('student_ids', []), true))>
                            <span class="form-check-label">{{ $student->student_code }} · {{ $student->name }}</span>
                        </label>
                    @endforeach
                </fieldset>
                <label class="form-label" for="batch-terminal">Terminal del lote</label>
                <select class="form-select mb-3" name="terminal_id" id="batch-terminal" required>
                    @foreach($terminals as $terminal)
                        <option value="{{ $terminal->id }}">{{ $terminal->name }}</option>
                    @endforeach
                </select>
                <button class="btn btn-primary">Preparar lote</button>
            </form>
        @else
            <p class="mt-3 mb-0">Selecciona una búsqueda con estudiantes activos y conecta una terminal con escritura NFC para preparar el lote.</p>
        @endif
    </details>
</section>
<section class="mb-3" aria-labelledby="write-availability">
<h2 class="h4" id="write-availability">Escritura individual</h2>
@if ($terminals->isNotEmpty() && $students->isNotEmpty())
    <form method="post" action="{{ route('admin.terminal-jobs.issue') }}" class="card card-body mb-3">
        @csrf
        <label for="write-student" class="form-label">Estudiante</label>
        <select id="write-student" name="student_id" class="form-select mb-3" required>
            @foreach ($students as $student)
                <option value="{{ $student->id }}">{{ $student->student_code }} · {{ $student->name }}</option>
            @endforeach
        </select>
        <label for="write-terminal" class="form-label">Terminal conectada</label>
        <select id="write-terminal" name="terminal_id" class="form-select mb-3" required>
            @foreach ($terminals as $terminal)
                <option value="{{ $terminal->id }}">{{ $terminal->name }}</option>
            @endforeach
        </select>
        <div><button class="btn btn-primary">Preparar etiqueta</button></div>
    </form>
@elseif($terminals->isEmpty())
    <p role="status">No hay terminales conectadas con escritura NFC.</p>
@else
    <p role="status">Hay terminales disponibles. Busca un estudiante activo para preparar una etiqueta.</p>
@endif
</section>
<h2 class="h4 mt-4">Trabajos de escritura</h2>
<a class="btn btn-outline-dark mb-3" href="{{ request()->fullUrl() }}">Actualizar estado</a>
@forelse ($jobs as $job)
    @php
        $expired = \Illuminate\Support\Carbon::parse($job->expires_at)->lte(now());
        $leased = $job->lease_until && \Illuminate\Support\Carbon::parse($job->lease_until)->gt(now());
        $state = match ($job->state) {
            'pending' => $expired ? 'Vencida' : ($job->credential_state !== 'pending' ? 'Alta sustituida o revocada' : ($leased ? 'En terminal' : 'Esperando terminal')),
            'confirmed' => 'Confirmada', 'cancelled' => 'Cancelada', 'incompatible' => 'Etiqueta incompatible',
            'write_error' => 'Error de escritura', 'readback_error' => 'Error de lectura posterior', 'timeout' => 'Tiempo agotado',
            default => 'Vencida',
        };
    @endphp
    <article class="card card-body mb-3">
        <p>{{ $job->student }} · {{ $job->terminal }} · {{ $state }}</p>
        @if ($job->state === 'pending' && !$expired)
            <form method="post" action="{{ route('admin.terminal-jobs.cancel', $job->id) }}">
                @csrf
                @method('DELETE')
                <label class="form-label">Motivo <input name="reason" class="form-control" minlength="5" maxlength="255" required></label>
                <button class="btn btn-outline-danger">Cancelar escritura</button>
            </form>
        @endif
    </article>
@empty
    <p class="text-secondary">Todavía no hay trabajos de escritura.</p>
@endforelse
{{ $jobs->links() }}
@endsection
