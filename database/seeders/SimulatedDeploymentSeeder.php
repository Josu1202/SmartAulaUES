<?php

namespace Database\Seeders;

use App\Actions\Academic\AcademicRegistry;
use App\Actions\Academic\AuditRecorder;
use App\Actions\Academic\CycleFormatManager;
use App\Actions\Academic\UserManager;
use App\Actions\Attendance\AbsenceWorkflow;
use App\Actions\Attendance\ClosureWorkflow;
use App\Actions\Attendance\PortalManager;
use App\Actions\Attendance\RegisterAttendance;
use App\Actions\Attendance\SessionWorkflow;
use App\Models\AcademicCycle;
use App\Models\AssessmentPeriod;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\Subject;
use App\Models\User;
use App\Services\Communication\NewsPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/** Reemplazo explícito para una instalación de demostración recién migrada. */
final class SimulatedDeploymentSeeder
{
    public const DATABASE = 'smartaulaues_simulated_20261128';

    // Escuela de Ingeniería de Sistemas Informáticos, hoja «Plan de estudios actual».
    private const ODD = [
        1 => ['MTE115' => 'Métodos Experimentales', 'MAT115' => 'Matemáticas I', 'IAI115' => 'Introducción a la Informática'],
        2 => ['FIR215' => 'Física II', 'MAT315' => 'Matemáticas III', 'PRN215' => 'Programación II'],
        3 => ['SDU115' => 'Sistemas Digitales', 'ANS115' => 'Análisis Numérico', 'MOP115' => 'Métodos de Optimización'],
        4 => ['MIP115' => 'Microprogramación', 'TAD115' => 'Teoría Administrativa', 'DSI115' => 'Diseño de Sistemas I'],
        5 => ['LPR115' => 'Legislación Profesional', 'BAD115' => 'Bases de Datos', 'SGI115' => 'Sistemas de Información Gerencial'],
    ];

    private const EVEN = [
        1 => ['FIR115' => 'Física I', 'MAT215' => 'Matemáticas II', 'PRN115' => 'Programación I'],
        2 => ['MAT415' => 'Matemáticas IV', 'ESD115' => 'Estructuras de Datos', 'PRN315' => 'Programación III'],
        3 => ['ARC115' => 'Arquitectura de Computadoras', 'SIC115' => 'Sistemas Contables', 'TSI115' => 'Teoría de Sistemas'],
        4 => ['COS115' => 'Comunicaciones I', 'SIO115' => 'Sistemas Operativos', 'ANF115' => 'Análisis Financiero'],
        5 => ['CPR115' => 'Consultoría Profesional', 'ACC115' => 'Administración de Centros de Cómputo', 'API115' => 'Administración de Proyectos Informáticos'],
    ];

    private User $coordinator;

    private array $teachers = [];

    private array $cohorts = [];

    private array $credentials = [];

    public function seed(string $confirmed): array
    {
        $expected = match (app()->environment()) {
            'production' => self::DATABASE,
            'testing' => 'siaa_test',
            default => null,
        };
        if ($expected === null || $confirmed !== $expected || DB::connection()->getDriverName() !== 'pgsql'
            || DB::scalar('select current_database()') !== $expected) {
            throw new RuntimeException('La base efectiva no corresponde al escenario autorizado.');
        }
        if (app()->isProduction() && config('mail.default') !== 'log') {
            throw new RuntimeException('El escenario usa direcciones simuladas y exige el transporte de correo log.');
        }

        $today = CarbonImmutable::today('America/El_Salvador');
        $previousClock = Date::getTestNow();
        try {
            DB::transaction(function () use ($today, $previousClock): void {
                DB::select("select pg_advisory_xact_lock(hashtextextended('smartaulaues:simulated-deployment', 0))");
                if (User::exists() || AcademicCycle::exists() || Subject::exists() || DB::table('operation_runs')->exists()) {
                    throw new RuntimeException('La carga requiere una base recién migrada y vacía.');
                }

                $year = $today->year;
                $this->accounts($year, $today->subDays(421));
                $subjects = [];
                foreach ([...array_replace([], ...self::ODD), ...array_replace([], ...self::EVEN)] as $code => $name) {
                    $subjects[$code] = app(AcademicRegistry::class)->saveSubject($this->coordinator, compact('code', 'name') + ['active' => true]);
                }

                $this->cycle(($year - 1).'-II', $today->subDays(420), $today->subDays(261), array_slice(self::EVEN, 0, 4, true), $year - 1, $subjects, false);
                $this->cycle($year.'-I', $today->subDays(260), $today->subDays(101), self::ODD, $year, $subjects, false);
                $this->cycle($year.'-II', $today->subDays(90), $today->addDays(90), self::EVEN, $year, $subjects, true);
                // After-commit notifications must use the real clock when enqueued.
                Date::setTestNow($previousClock);
            });
        } finally {
            Date::setTestNow($previousClock);
        }

        return $this->credentials;
    }

    private function accounts(int $year, CarbonImmutable $created): void
    {
        Date::setTestNow($created->setDate($year - 5, 12, 1));
        $email = 'lucia.herrera@example.test';
        $this->coordinator = User::create(['name' => 'Lucía Herrera', 'email' => $email, 'password' => $this->password($email), 'role' => 'coordinator', 'active' => true]);
        app(AuditRecorder::class)->record($this->coordinator, $this->coordinator, 'user.created');
        $users = app(UserManager::class);
        foreach (['Ana Martínez', 'Carlos Rivera', 'Beatriz López', 'Diego Flores', 'Elena Cruz', 'Francisco Gómez', 'Patricia Suárez', 'Mauricio Alfaro', 'Silvia Montoya', 'Jorge Menjívar'] as $name) {
            $email = Str::slug($name, '.').'@example.test';
            $this->teachers[] = $users->save($this->coordinator, ['name' => $name, 'email' => $email, 'role' => 'teacher', 'active' => true, 'password' => $this->password($email)]);
        }

        $names = ['Camila', 'Daniel', 'Sofía', 'Gabriel', 'Valeria', 'Andrés', 'Isabella', 'Mateo', 'Mariana', 'Sebastián', 'Paula', 'Nicolás', 'Luciana', 'Samuel'];
        $surnames = ['Morales', 'Ramírez', 'Castro', 'Mendoza', 'Aguilar', 'Romero', 'Vásquez', 'Torres', 'Navarro', 'Santos', 'Reyes', 'Ortiz', 'Pineda', 'Mejía', 'Campos', 'Cabrera', 'Molina', 'Rivas', 'Salazar', 'Fuentes', 'Orellana', 'Hernández', 'Linares'];
        for ($level = 1; $level <= 5; $level++) {
            $entry = $year - $level + 1;
            Date::setTestNow($created->setDate($entry, 1, 15));
            foreach ($names as $i => $given) {
                $surname = $surnames[($i + 4 * ($level - 1)) % count($surnames)];
                $initials = strtoupper(Str::ascii(mb_substr($surname, 0, 1).mb_substr($given, 0, 1)));
                $code = sprintf('%s%02d%03d', $initials, $entry % 100, 950 + $i);
                $email = strtolower($code).'@ues.edu.sv';
                $this->cohorts[$entry][] = $users->save($this->coordinator, [
                    'name' => $given.' '.$surname, 'email' => $email, 'role' => 'student', 'student_code' => $code,
                    'entry_year' => $entry, 'study_year' => $level, 'active' => true, 'password' => $this->password($email),
                ]);
            }
        }
        Date::setTestNow($created);
    }

    private function password(string $email): string
    {
        $this->credentials[$email] = bin2hex(random_bytes(18));

        return Hash::make($this->credentials[$email]);
    }

    private function cycle(string $code, CarbonImmutable $start, CarbonImmutable $end, array $catalog, int $year, array $subjects, bool $active): void
    {
        Date::setTestNow($start->subDay());
        $cycle = app(AcademicRegistry::class)->saveCycle($this->coordinator, ['code' => $code, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'status' => 'active']);
        $periods = [
            [$start, $start->addDays($active ? 59 : 52)],
            [$start->addDays($active ? 60 : 53), $start->addDays($active ? 119 : 105)],
            [$start->addDays($active ? 120 : 106), $end],
        ];
        $format = app(CycleFormatManager::class)->save($this->coordinator, [
            'cycle_id' => $cycle->id, 'name' => 'Calendario de tres cómputos', 'active' => true,
            'periods' => array_map(fn ($i, $span) => ['number' => $i + 1, 'starts_on' => $span[0]->toDateString(), 'ends_on' => $span[1]->toDateString()], array_keys($periods), $periods),
        ]);
        $publisher = app(NewsPublisher::class);
        Date::setTestNow($start->addDay());
        $news = $publisher->create($this->coordinator, ['cycle_id' => $cycle->id, 'title' => 'Inicio de clases '.$code, 'content' => 'Consulta en tu grupo las fechas de clase y el calendario de los tres cómputos.']);
        $publisher->publish($this->coordinator, $news);

        $slot = 0;
        foreach ($catalog as $level => $courses) {
            $cohort = $this->cohorts[$year - $level + 1];
            foreach (array_keys($courses) as $i => $subjectCode) {
                $sections = $i === 1 ? array_chunk($cohort, 7) : [$cohort];
                foreach ($sections as $section => $students) {
                    $group = $this->group($cycle, $subjects[$subjectCode], $format->id, $slot, $section, $students, $start);
                    $this->classes($group, $periods, $slot++, $active);
                }
            }
        }
        if (! $active) {
            Date::setTestNow($end->addDay());
            app(ClosureWorkflow::class)->closeCycle($this->coordinator, $cycle);
            if ($cycle->fresh()->status !== 'closed') {
                throw new RuntimeException('Un ciclo histórico no se pudo cerrar.');
            }
            $publisher->archive($this->coordinator, $news);
        }
    }

    private function group(AcademicCycle $cycle, Subject $subject, int $format, int $slot, int $section, array $students, CarbonImmutable $start): Offering
    {
        Date::setTestNow($start->subDay());
        $registry = app(AcademicRegistry::class);
        $group = $registry->saveOffering($this->coordinator, [
            'cycle_id' => $cycle->id, 'subject_id' => $subject->id, 'teacher_id' => $this->teachers[$slot % count($this->teachers)]->id,
            'group_code' => sprintf('%02d', $section + 1), 'capacity' => 35, 'cycle_format_id' => $format,
        ]);
        foreach ($students as $student) {
            $registry->saveEnrollment($this->coordinator, $group, ['student_id' => $student->id, 'active_from' => $start->toDateString(), 'active_to' => null]);
        }

        return $group->load('teacher');
    }

    private function classes(Offering $group, array $periods, int $slot, bool $active): void
    {
        $workflow = app(SessionWorkflow::class);
        $enrollments = $group->enrollments()->with('student')->orderBy('id')->get();
        foreach ($group->periods()->orderBy('number')->get() as $period) {
            [$start, $end] = $periods[$period->number - 1];
            $hour = 8 + $slot % 8;
            if ($active && $period->number === 3) {
                $this->session($group, $period, $start->addDays(5)->addHours($hour), $slot);

                continue;
            }
            foreach ([8, 15, 22] as $week => $offset) {
                $when = $start->addDays($offset)->addHours($hour);
                $session = $this->session($group, $period, $when, $slot);
                Date::setTestNow($when->addMinute());
                $workflow->transition($group->teacher, $session, 'start');
                $portal = app(PortalManager::class)->open($group->teacher, $session, ['manual'], 60);
                foreach ($enrollments as $index => $enrollment) {
                    if ($week < 3 - ($index + $slot) % 3) {
                        app(RegisterAttendance::class)->record($group->teacher, $session, 'manual', [
                            'event_id' => (string) Str::uuid(), 'student_id' => $enrollment->student_id,
                            'portal_id' => $portal['portal']->id, 'reason' => 'Registro confirmado con la lista de clase.',
                        ]);
                    }
                }
                Date::setTestNow($when->addHour());
                $workflow->transition($group->teacher, $session, 'finish');
            }
            $student = $enrollments->values()->first(fn ($enrollment, $index) => ($index + $slot) % 3 !== 0)->student;
            Date::setTestNow($when->addDay());
            $absence = app(AbsenceWorkflow::class);
            $request = $absence->submit($student, $session, 'Cita personal en el horario de la clase.', null);
            if ($active && $period->number === 2) {
                if ($slot % 3 !== 0) {
                    $decision = $slot % 3 === 1 ? 'approved' : 'rejected';
                    $absence->resolve($group->teacher, $request, $decision, $decision === 'approved' ? 'La documentación respalda la solicitud.' : 'La solicitud carece de respaldo suficiente.');
                }
                $this->session($group, $period, $start->addDays(35)->addHours($hour), $slot);

                continue;
            }
            $absence->resolve($group->teacher, $request, 'approved', 'La documentación respalda la solicitud.');
            Date::setTestNow($end->addDay());
            app(ClosureWorkflow::class)->closePeriod($this->coordinator, $period);
            if ($period->fresh()->state !== 'closed') {
                throw new RuntimeException('Un cómputo del escenario no se pudo cerrar.');
            }
        }
    }

    private function session(Offering $group, AssessmentPeriod $period, CarbonImmutable $when, int $slot): ClassSession
    {
        Date::setTestNow($when->subDay());

        return app(SessionWorkflow::class)->save($group->teacher, $group, [
            'period_id' => $period->id, 'starts_at' => $when->format('Y-m-d\TH:i'), 'ends_at' => $when->addHour()->format('Y-m-d\TH:i'),
            'modality' => $slot % 3 === 0 ? 'online' : 'in_person',
        ]);
    }
}
