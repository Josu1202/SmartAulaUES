<section class="card" aria-labelledby="student-attendance-title">
    <div class="card-header flex-wrap gap-2">
        <h2 class="card-title" id="student-attendance-title">Asistencia en los cómputos vigentes</h2>
        @if($studentAttendance['percentage'] !== null)
            <strong>{{ $studentAttendance['percentage'] }} % general</strong>
        @endif
    </div>
    <div class="card-body">
        @if($studentAttendance['belowMinimum'])
            <p class="text-danger fw-semibold">El porcentaje general está por debajo del 75 %.</p>
        @elseif($studentAttendance['incomplete'])
            <p class="text-secondary">Hay resultados pendientes de revisión. El porcentaje general no está disponible.</p>
        @endif
        <p class="small text-secondary">El porcentaje general reúne las clases evaluables de tus cómputos vigentes. Las justificaciones aprobadas suman al porcentaje.</p>
        <ul class="list-unstyled mb-0">
            @forelse($offerings as $offering)
                @php($result = $studentAttendance['byGroup'][$offering->id] ?? null)
                <li class="mb-3">
                    <a class="text-break" href="{{ route('offerings.show', ['offering' => $offering, 'period_id' => $result['period']->id ?? null]) }}#attendance-results">{{ $offering->subject->name }} · Grupo {{ $offering->group_code }}</a>
                    @if($result)
                        <div>Cómputo {{ $result['period']->number }} · {{ $result['eligible'] }} evaluables · {{ $result['recorded'] }} con resultado</div>
                        @if($result['percentage'] !== null)
                            <strong>{{ $result['percentage'] }} %</strong>
                            @if($result['belowMinimum'])<span class="text-danger"> · Por debajo del 75 %</span>@endif
                        @elseif($result['status'] === 'no_sessions')
                            <span class="text-secondary">Sin clases evaluables</span>
                        @else
                            <span class="text-secondary">Resultados pendientes de revisión</span>
                        @endif
                    @else
                        <div class="text-secondary">Sin cómputo vigente</div>
                    @endif
                </li>
            @empty
                <li>No hay grupos actuales para esta página.</li>
            @endforelse
        </ul>
        {{ $offerings->fragment('student-attendance-title')->links() }}
        <a class="section-link" href="{{ route('offerings.index') }}">Ver mis grupos</a>
    </div>
</section>
