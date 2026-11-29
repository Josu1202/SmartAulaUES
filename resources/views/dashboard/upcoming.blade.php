<section class="card">
    <div class="card-header">
        <h2 class="card-title">Próximas clases</h2><span class="badge-soft">Programadas</span>
    </div>
    <div class="schedule-list">
        @forelse($sessions as $session)
            <div class="schedule-row"><span
                    class="schedule-date">{{ $session->starts_at->timezone(config('smartaulaues.display_timezone'))->format('d') }}<small>{{ $session->starts_at->timezone(config('smartaulaues.display_timezone'))->locale('es')->translatedFormat('M') }}</small></span>
                <div><strong>{{ $session->offering->subject->name }}</strong><small><x-icon
                            name="clock" />{{ $session->starts_at->timezone(config('smartaulaues.display_timezone'))->format('H:i') }}
                        · Grupo {{ $session->offering->group_code }}</small></div>
        </div>@empty<div class="empty-small">No hay próximas sesiones programadas.</div>
        @endforelse
    </div>
</section>
