<?php

namespace App\Queries;

use App\Enums\Role;
use App\Models\AbsenceRequest;
use App\Models\AcademicCycle;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\User;
use App\Services\Attendance\AttendanceCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DashboardStatistics
{
    private const MATRIX_PER_PAGE = 15;

    /**
     * Primer incremento B01: un grupo y un cómputo autorizados por consulta.
     * No replica reglas académicas: consume AttendanceSummary y su calculador A01.
     */
    public function teacherAbsenceRanking(User $teacher, ?int $groupId = null, ?int $periodId = null, ?int $enrollmentId = null, int $matrixPage = 1, ?int $cycleId = null, string $sort = 'absences', ?string $dateFrom = null, ?string $dateTo = null, bool $exportAll = false): array
    {
        abort_unless($teacher->active && $teacher->role === Role::Teacher, 403);
        abort_if($matrixPage < 1, 404);
        abort_unless(in_array($sort, ['absences', 'rate'], true), 422);

        // Ciclos disponibles solo a través de grupos autorizados, incluidos los históricos.
        $cycles = AcademicCycle::query()
            ->whereHas('offerings', fn (Builder $query) => $query->visibleTo($teacher))
            ->orderByDesc('starts_on')->orderBy('id')->get();
        $cycle = $cycleId === null ? null : $cycles->firstWhere('id', $cycleId);
        abort_if($cycleId !== null && $cycle === null, 404);

        // Sin ciclo explícito se conserva la vista operativa actual.
        // Al seleccionar ciclo se permite consultar grupos históricos o inactivos propios.
        $groups = Offering::query()->visibleTo($teacher)
            ->when($cycleId === null,
                fn (Builder $query) => $query->current(),
                fn (Builder $query) => $query->where('cycle_id', $cycleId))
            ->with(['subject', 'cycle'])->orderBy('offerings.id')->get();
        $group = $groupId === null ? $groups->first() : $groups->firstWhere('id', $groupId);
        abort_if($groupId !== null && $group === null, 404);

        $periods = $group?->periods()->orderBy('number')->orderBy('id')->get() ?? collect();
        $period = $periodId === null ? $periods->first() : $periods->firstWhere('id', $periodId);
        abort_if($periodId !== null && $period === null, 404);
        abort_if($enrollmentId !== null && $period === null, 404);

        // El rango exploratorio debe pertenecer al cómputo autorizado.
        // No se modifica el snapshot de los cómputos cerrados.
        if ($dateFrom !== null || $dateTo !== null) {
            if ($period === null) {
                throw ValidationException::withMessages([
                    'ranking_date_from' => 'Seleccione primero un cómputo para filtrar fechas.',
                ]);
            }

            $periodStart = $period->starts_on->toDateString();
            $periodEnd = $period->ends_on->toDateString();
            $errors = [];
            if ($dateFrom !== null && ($dateFrom < $periodStart || $dateFrom > $periodEnd)) {
                $errors['ranking_date_from'] = 'La fecha inicial debe estar entre '.$periodStart.' y '.$periodEnd.'.';
            }
            if ($dateTo !== null && ($dateTo < $periodStart || $dateTo > $periodEnd)) {
                $errors['ranking_date_to'] = 'La fecha final debe estar entre '.$periodStart.' y '.$periodEnd.'.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $base = [
            'cycles' => $cycles, 'cycle' => $cycle, 'sort' => $sort,
            'date_filter' => ['from' => $dateFrom, 'to' => $dateTo, 'affects_ranking' => $period?->state !== 'closed'],
            'groups' => $groups, 'group' => $group, 'periods' => $periods, 'period' => $period,
            'rows' => [], 'total_students' => 0, 'detail' => null, 'error' => null, 'source' => null, 'report_version' => null,
            'weekly_trend' => [],
            'period_tracking' => null,
            'matrix' => ['sessions' => [], 'rows' => [], 'page' => $matrixPage, 'pages' => 1, 'total' => 0],
        ];
        if ($period === null) {
            return $base;
        }

        // Conserva el bloqueo de ciclo para que todas las páginas reflejen un mismo corte.
        // AttendanceSummary mantiene la autorización, los locks y los snapshots de A.
        return DB::transaction(function () use ($teacher, $group, $period, $enrollmentId, $matrixPage, $sort, $dateFrom, $dateTo, $base, $exportAll): array {
            AcademicCycle::sharedLock()->findOrFail($group->cycle_id);
            $summary = app(AttendanceSummary::class);
            $rows = [];
            $detail = null;
            $page = 1;
            $source = null;
            $reportVersion = null;
            $weekly = [];
            $calculator = app(AttendanceCalculator::class);
            $matrixSessions = [];
            $matrixRows = [];
            $matrixSeen = 0;
            $startRow = ($matrixPage - 1) * self::MATRIX_PER_PAGE;

            do {
                // A01 accepts scoped, provisional calculations; A03 requires a complete
                // immutable snapshot for closed periods (never pass date limits to it).
                $batch = $summary->forOffering(
                    $teacher, $group, periodId: $period->id, page: $page, perPage: 100,
                    from: $period->state === 'closed' ? null : $dateFrom,
                    to: $period->state === 'closed' ? null : $dateTo,
                );
                if ($batch['snapshotError'] !== null) {
                    return array_replace($base, ['error' => 'No se pudo verificar la versión de cierre de este cómputo.']);
                }
                $source = $batch['source'];
                $reportVersion = $batch['report']?->version;
                foreach ($batch['rows'] as $student) {
                    $calculation = $student['calculation'];
                    $counts = $calculation['counts'];
                    $eligible = (int) $counts['eligible'];
                    $row = [
                        'enrollment_id' => $student['enrollment_id'],
                        'name' => $student['student_name'],
                        'code' => $student['student_code'],
                        'absent' => (int) $counts['absent'],
                        'justified' => (int) $counts['justified'],
                        'eligible' => $eligible,
                        // Indicador visual de ausencias sin justificar, no umbral ni aptitud oficial.
                        'absence_percentage' => $calculation['state'] === 'provisional' && $eligible > 0
                            ? number_format(100 * $counts['absent'] / $eligible, 2, '.', '') : null,
                        'state' => $calculation['state'],
                        'pending_requests' => (int) $counts['pending_requests'],
                    ];
                    $rows[] = $row;
                    // Third B01 increment: reuse the exact authorized facts/snapshot returned
                    // by AttendanceSummary. Students are paged, never the session columns.
                    $matrixSeen++;
                    if ($matrixSeen > $startRow && $matrixSeen <= $startRow + self::MATRIX_PER_PAGE) {
                        $facts = [];
                        $incidentIds = array_fill_keys(array_column($calculation['incidents'], 'session_id'), true);
                        foreach ($calculation['session_facts'] as $fact) {
                            if (($dateFrom !== null && $fact['academic_date'] < $dateFrom)
                                || ($dateTo !== null && $fact['academic_date'] > $dateTo)) {
                                continue;
                            }
                            $sessionId = (int) $fact['id'];
                            $matrixSessions[$sessionId] ??= [
                                'id' => $sessionId,
                                'date' => $fact['academic_date'],
                                'starts_at' => $fact['starts_at'],
                                'state' => $fact['state'],
                            ];
                            $facts[$sessionId] = [
                                'in_range' => $fact['academic_date'] >= $calculation['range']['from']
                                    && $fact['academic_date'] <= $calculation['range']['to'],
                                'state' => $fact['state'],
                                'status' => $fact['status'],
                                'request_status' => $fact['request_status'],
                                'has_incident' => isset($incidentIds[$sessionId]),
                            ];
                        }
                        $matrixRows[] = [
                            'name' => $student['student_name'], 'code' => $student['student_code'],
                            'enrollment_id' => $student['enrollment_id'], 'facts' => $facts,
                        ];
                    }
                    // B01 only groups authorized facts into academic weeks. The A01
                    // calculator remains the sole authority for valid result counts.
                    // For closed periods, facts and as_of come from A03's snapshot.
                    $factsByWeek = [];
                    foreach ($calculation['session_facts'] as $fact) {
                        if ($fact['state'] !== 'completed'
                            || $fact['academic_date'] < $calculation['range']['from']
                            || $fact['academic_date'] > $calculation['range']['to']
                            || ($dateFrom !== null && $fact['academic_date'] < $dateFrom)
                            || ($dateTo !== null && $fact['academic_date'] > $dateTo)) {
                            continue;
                        }
                        $week = CarbonImmutable::parse($fact['academic_date'], 'America/El_Salvador')
                            ->startOfWeek(CarbonInterface::MONDAY)->toDateString();
                        $factsByWeek[$week][] = $fact;
                        $weekly[$week] ??= [
                            'week_start' => $week, 'completed_ids' => [], 'present' => 0,
                            'absent' => 0, 'justified' => 0, 'eligible' => 0,
                            'missing' => 0, 'inconsistent' => 0, 'pending_requests' => 0,
                        ];
                        $weekly[$week]['completed_ids'][$fact['id']] = true;
                    }
                    foreach ($factsByWeek as $week => $facts) {
                        $result = $calculator->calculate(
                            $calculation['policy_version'], $facts,
                            $calculation['range']['from'], $calculation['range']['to'], $calculation['as_of']
                        );
                        foreach (['present', 'absent', 'justified', 'eligible', 'missing', 'inconsistent', 'pending_requests'] as $key) {
                            $weekly[$week][$key] += (int) $result['counts'][$key];
                        }
                    }
                    if ($enrollmentId === $student['enrollment_id']) {
                        $range = $calculation['range'];
                        $detail = [
                            'student' => $row,
                            'sessions' => array_values(array_filter($calculation['session_facts'],
                                fn (array $fact) => $fact['academic_date'] >= $range['from'] && $fact['academic_date'] <= $range['to']
                                    && ($dateFrom === null || $fact['academic_date'] >= $dateFrom)
                                    && ($dateTo === null || $fact['academic_date'] <= $dateTo))),
                        ];
                    }
                }
                $page++;
            } while ($page <= $batch['rows']->lastPage());

            abort_if($enrollmentId !== null && $detail === null, 404);
            $matrixPages = max(1, (int) ceil($matrixSeen / self::MATRIX_PER_PAGE));
            abort_if($matrixPage > $matrixPages, 404);
            uasort($matrixSessions, static fn (array $a, array $b): int => strcmp($a['starts_at'], $b['starts_at']) ?: $a['id'] <=> $b['id']);
            $matrix = [
                'sessions' => array_values($matrixSessions), 'rows' => $matrixRows,
                'page' => $matrixPage, 'pages' => $matrixPages, 'total' => $matrixSeen,
            ];
            ksort($weekly);
            $weeklyTrend = array_values(array_map(static function (array $week): array {
                $week['completed_sessions'] = count($week['completed_ids']);
                unset($week['completed_ids']);
                $week['resolved'] = $week['present'] + $week['absent'] + $week['justified'];
                $week['coverage_percentage'] = $week['eligible'] > 0
                    ? number_format(100 * $week['resolved'] / $week['eligible'], 2, '.', '') : null;

                return $week;
            }, $weekly));
            usort($rows, static function (array $a, array $b) use ($sort): int {
                if ($sort === 'rate') {
                    // Sin denominador o sin estado calculable: al final del ranking.
                    $missingRate = ($a['absence_percentage'] === null) <=> ($b['absence_percentage'] === null);
                    if ($missingRate !== 0) {
                        return $missingRate;
                    }
                    if ($a['absence_percentage'] !== null && $b['absence_percentage'] !== null) {
                        // Comparamos el cociente real, no el porcentaje redondeado a dos decimales.
                        $byRate = ($b['absent'] / $b['eligible']) <=> ($a['absent'] / $a['eligible']);
                        if ($byRate !== 0) {
                            return $byRate;
                        }
                    }
                }

                return $b['absent'] <=> $a['absent']
                    ?: strnatcasecmp($a['name'], $b['name'])
                    ?: $a['enrollment_id'] <=> $b['enrollment_id'];
            });

            // B01.4: operational indicators for the selected authorized period.
            // Closure diagnostics are deliberately not exposed to teachers:
            // A03's administrative view protects closure_issues with the manage policy.
            $tracking = [
                'state' => $period->state === 'closed' ? 'closed' : ($period->reopened_at !== null ? 'review' : 'open'),
                'closed_at' => $period->closed_at,
                'last_checked_at' => $period->closure_checked_at,
                'pending_requests' => AbsenceRequest::query()
                    ->where('offering_id', $group->id)
                    ->where('status', 'pending')
                    ->whereHas('session', fn (Builder $query) => $query->where('period_id', $period->id))
                    ->whereHas('enrollment', fn (Builder $query) => $query->visibleTo($teacher))
                    ->count(),
                'in_progress_sessions' => ClassSession::query()
                    ->where('offering_id', $group->id)
                    ->where('period_id', $period->id)
                    ->where('state', 'in_progress')
                    ->count(),
            ];

            return array_replace($base, [
                'rows' => $exportAll ? $rows : array_slice($rows, 0, 10),
                'total_students' => count($rows),
                'detail' => $detail,
                'source' => $source,
                'report_version' => $reportVersion,
                'weekly_trend' => $weeklyTrend,
                'period_tracking' => $tracking,
                'matrix' => $matrix,
            ]);
        });
    }

    public function forUser(User $user, ?Builder $groups = null): array
    {
        $groups = $groups === null ? Offering::query()->current() : clone $groups;
        $groups->visibleTo($user);
        $ids = (clone $groups)->reorder()->select('offerings.id');
        $sessionQuery = ClassSession::whereIn('offering_id', $ids);
        if ($user->role === Role::Student) {
            app(CalendarSessions::class)->forStudent($sessionQuery, $user);
        }
        $sessions = (clone $sessionQuery)->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total', 'state');
        $attendances = Attendance::whereIn('offering_id', $ids)->whereHas('session', fn ($q) => $q->whereIn('state', ['in_progress', 'completed']))->whereHas('enrollment', fn ($q) => $q->visibleTo($user));
        if ($user->role === Role::Student) {
            $attendances->whereIn('session_id', $sessionQuery->select('class_sessions.id'));
        }
        $results = (clone $attendances)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $methods = (clone $attendances)->where('status', 'present')->whereNotNull('method')->selectRaw('method, count(*) as total')->groupBy('method')->pluck('total', 'method');
        $years = $user->role === Role::Coordinator ? User::where('role', 'student')->where('active', true)->selectRaw('study_year, graduated, count(*) as total')->groupBy('study_year', 'graduated')->orderBy('study_year')->get()->mapWithKeys(fn ($row) => [$row->graduated ? 'Egresados' : ($row->study_year ? $row->study_year.'º año' : 'Sin asignar') => $row->total])->all() : [];

        return ['sessions' => ['Programadas' => (int) ($sessions['scheduled'] ?? 0), 'En curso' => (int) ($sessions['in_progress'] ?? 0), 'Finalizadas' => (int) ($sessions['completed'] ?? 0), 'Canceladas' => (int) ($sessions['cancelled'] ?? 0), 'Sin inicio registrado' => (int) ($sessions['unstarted'] ?? 0)],
            'results' => ['Presentes' => (int) ($results['present'] ?? 0), 'Ausentes' => (int) ($results['absent'] ?? 0), 'Justificadas' => (int) ($results['justified'] ?? 0)],
            'methods' => ['NFC' => (int) ($methods['nfc'] ?? 0), 'Etiqueta compartida (declarado)' => (int) ($methods['nfc_tag'] ?? 0), 'QR' => (int) ($methods['qr'] ?? 0), 'Enlace' => (int) ($methods['link'] ?? 0), 'Manual' => (int) ($methods['manual'] ?? 0)], 'years' => $years,
            'pending_requests' => AbsenceRequest::whereIn('offering_id', $ids)->where('status', 'pending')->whereHas('enrollment', fn ($q) => $q->visibleTo($user))->count()];
    }

    public function studentCurrentAttendance(User $student, Builder $groups, AttendanceSummary $summary): array
    {
        $today = now(config('smartaulaues.display_timezone'))->toDateString();
        $groups = (clone $groups)->with(['periods' => fn ($periods) => $periods
            ->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->orderBy('number')])
            ->orderBy('offerings.id')->get();

        $eligible = 0;
        $credited = 0;
        $incomplete = false;
        $byGroup = [];
        foreach ($groups as $group) {
            $period = $group->periods->first();
            if ($period === null) {
                continue;
            }
            $results = $summary->forOffering($student, $group, $period->id);
            $calculation = $results['rows']->first()['calculation'] ?? null;
            $counts = $calculation['counts'] ?? [];
            $status = $results['snapshotError'] !== null ? 'incomplete' : ($calculation['state'] ?? 'no_sessions');
            $byGroup[$group->id] = [
                'period' => $period,
                'percentage' => $calculation['percentage'] ?? null,
                'belowMinimum' => ($calculation['meets_minimum'] ?? null) === false,
                'eligible' => $counts['eligible'] ?? 0,
                'recorded' => ($counts['present'] ?? 0) + ($counts['justified'] ?? 0) + ($counts['absent'] ?? 0) + ($counts['inconsistent'] ?? 0),
                'status' => $status,
            ];
            $eligible += $calculation['fraction']['denominator'] ?? 0;
            $credited += $calculation['fraction']['numerator'] ?? 0;
            $incomplete = $incomplete || in_array($status, ['incomplete', 'policy_unavailable'], true);
        }

        return [
            'byGroup' => $byGroup,
            'percentage' => $eligible > 0 && ! $incomplete ? number_format(100 * $credited / $eligible, 2, '.', '') : null,
            'belowMinimum' => $eligible > 0 && ! $incomplete && 4 * $credited < 3 * $eligible,
            'incomplete' => $incomplete,
        ];
    }
}
