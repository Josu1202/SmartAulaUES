<?php

namespace Tests\Feature;

use App\Models\AcademicCycle;
use App\Models\AssessmentPeriod;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\User;
use App\Queries\DashboardStatistics;
use Tests\TestCase;

class DashboardPaginationTest extends TestCase
{
    public function test_student_counts_distinct_subjects_and_separate_enrollments(): void
    {
        $student = User::factory()->create();
        $first = Offering::factory()->create();
        $second = Offering::factory()->create(['subject_id' => $first->subject_id, 'cycle_id' => $first->cycle_id, 'group_code' => '02']);
        foreach ([$first, $second] as $group) {
            Enrollment::factory()->create(['student_id' => $student->id, 'offering_id' => $group->id]);
        }

        $this->actingAs($student)->withSession(['password_hash_web' => $student->password])->get('/dashboard')
            ->assertOk()->assertSee('Hola, '.$student->name)->assertViewHas('subjectCount', 1)->assertViewHas('studentCount', 2);
    }

    public function test_student_attendance_weights_current_periods_and_explains_missing_results(): void
    {
        $this->travelTo(now('America/El_Salvador')->setDate(2026, 11, 28)->setTime(14, 0));
        $student = User::factory()->create();
        $makeSession = function (int $daysAgo, ?string $status) use ($student): ClassSession {
            $group = Offering::factory()->create();
            $enrollment = Enrollment::factory()->create(['offering_id' => $group->id, 'student_id' => $student->id, 'active_from' => '2026-11-01']);
            $period = AssessmentPeriod::factory()->create(['offering_id' => $group->id, 'starts_on' => '2026-11-01']);
            $session = ClassSession::factory()->create(['offering_id' => $group->id, 'period_id' => $period->id, 'state' => 'completed',
                'starts_at' => now()->subDays($daysAgo), 'ends_at' => now()->subDays($daysAgo)->addHour()]);
            if ($status !== null) {
                Attendance::create(['session_id' => $session->id, 'offering_id' => $group->id, 'enrollment_id' => $enrollment->id,
                    'status' => $status, 'recorded_by' => $group->teacher_id, 'recorded_at' => now()]);
            }

            return $session;
        };
        $present = $makeSession(2, 'present');
        $makeSession(2, 'absent');
        $second = ClassSession::factory()->create(['offering_id' => $present->offering_id, 'period_id' => $present->period_id, 'state' => 'completed',
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour()]);
        Attendance::create(['session_id' => $second->id, 'offering_id' => $second->offering_id,
            'enrollment_id' => Enrollment::where('offering_id', $second->offering_id)->sole()->id,
            'status' => 'present', 'recorded_by' => $present->offering->teacher_id, 'recorded_at' => now()]);

        $this->actingAs($student)->withSession(['password_hash_web' => $student->password])->get('/dashboard')
            ->assertOk()->assertSee('66.67 % general')->assertSee('Por debajo del 75 %')
            ->assertSee('2 evaluables · 2 con resultado');
        $makeSession(1, null);
        $this->get('/dashboard')->assertOk()->assertSee('1 evaluables · 0 con resultado')
            ->assertSee('El porcentaje general no está disponible')->assertDontSee('66.67 % general');
    }

    public function test_dashboard_bounds_loaded_groups_but_keeps_totals_and_upcoming_sessions_from_all_pages(): void
    {
        $this->travelTo(now()->setDateTime(2026, 10, 24, 12, 0));
        $admin = User::factory()->coordinator()->create();
        $teacher = User::factory()->teacher()->create();
        $cycle = AcademicCycle::factory()->create();
        $groups = Offering::factory()->count(14)->create(['cycle_id' => $cycle->id, 'teacher_id' => $teacher->id]);
        foreach ($groups as $group) {
            Enrollment::factory()->create(['offering_id' => $group->id]);
        }
        $last = $groups->last();
        $period = AssessmentPeriod::factory()->create(['offering_id' => $last->id]);
        $session = ClassSession::factory()->create(['offering_id' => $last->id, 'period_id' => $period->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertDontSee('pagination.')->assertDontSee('Showing')->assertSee('Mostrando')
            ->assertViewHas('offerings', fn ($page) => $page->count() === 6 && $page->total() === 14)
            ->assertViewHas('sessions', fn ($sessions) => $sessions->modelKeys() === [$session->id]);
        $this->get('/dashboard?groups_page=3')->assertOk()->assertViewHas('offerings', fn ($page) => $page->count() === 2 && $page->total() === 14);
        $this->actingAs($teacher)->withSession(['password_hash_web' => $teacher->password])->get('/dashboard')->assertOk()->assertViewHas('studentCount', 14);
    }

    public function test_graduates_and_unassigned_years_have_independent_counts(): void
    {
        $admin = User::factory()->coordinator()->create();
        User::factory()->count(3)->create(['graduated' => true, 'study_year' => null]);
        User::factory()->count(2)->create(['graduated' => false, 'study_year' => null]);
        User::factory()->create(['study_year' => 1]);
        User::factory()->inactive()->create(['graduated' => true]);
        $this->assertEquals(['1º año' => 1, 'Sin asignar' => 2, 'Egresados' => 3], app(DashboardStatistics::class)->forUser($admin)['years']);
    }
}
