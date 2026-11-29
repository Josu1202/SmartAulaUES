<?php

namespace Tests\Feature;

use App\Actions\Attendance\ClosureWorkflow;
use App\Models\AssessmentPeriod;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\User;
use Tests\TestCase;

final class B03TimelineTest extends TestCase
{
    public function test_error_page_offers_only_a_recognized_local_section_as_return(): void
    {
        $this->login(User::factory()->create());
        $this->get('/pagina-inexistente-qa', ['Referer' => route('calendar.index').'?private=hidden'])
            ->assertNotFound()->assertSee('href="/calendar"', false)->assertDontSee('private=hidden')
            ->assertSee('Ir al inicio')->assertDontSee('Iniciar sesión');
        $this->get('/pagina-inexistente-qa', ['Referer' => 'https://outside.example.test/calendar'])
            ->assertNotFound()->assertDontSee('Volver a la sección anterior');
        $this->getJson('/api/pagina-inexistente-qa')->assertNotFound();
    }

    private function login(User $actor): static
    {
        return $this->withSession(['password_hash_web' => $actor->password])->actingAs($actor);
    }

    public function test_student_history_is_own_only_and_zero_eligible_is_not_a_percentage(): void
    {
        $this->travelTo(now()->setDateTime(2026, 11, 7, 14, 0));
        $group = Offering::factory()->create();
        $student = User::factory()->create();
        $other = User::factory()->create(['name' => 'OTRO_ESTUDIANTE_SECRETO']);
        $mine = Enrollment::factory()->create(['offering_id' => $group->id, 'student_id' => $student->id]);
        $foreign = Enrollment::factory()->create(['offering_id' => $group->id, 'student_id' => $other->id]);
        $period = AssessmentPeriod::factory()->create(['offering_id' => $group->id]);
        $this->login($student)->get(route('history.index', ['enrollment_id' => $mine->id, 'period_id' => $period->id]))
            ->assertOk()->assertSee('No existen sesiones evaluables')->assertDontSee('OTRO_ESTUDIANTE_SECRETO');
        $this->get(route('history.index', ['enrollment_id' => $foreign->id]))->assertNotFound();
    }

    public function test_calendar_denies_future_sessions_after_withdrawal(): void
    {
        $this->travelTo(now()->setDateTime(2026, 11, 7, 14, 0));
        $group = Offering::factory()->create();
        $period = AssessmentPeriod::factory()->create(['offering_id' => $group->id]);
        $student = User::factory()->create();
        Enrollment::factory()->create(['offering_id' => $group->id, 'student_id' => $student->id,
            'active_from' => '2026-01-01', 'active_to' => '2026-11-07']);
        ClassSession::factory()->create(['offering_id' => $group->id, 'period_id' => $period->id,
            'starts_at' => '2026-11-08T16:00:00Z', 'ends_at' => '2026-11-08T17:00:00Z']);
        $this->login($student)->get(route('calendar.index', ['from' => '2026-11-07', 'to' => '2026-11-10']))
            ->assertOk()->assertSee('Sin sesiones en este intervalo.');
    }

    public function test_history_prefers_applicable_period_and_keeps_old_closure_accessible_after_enrollment(): void
    {
        $this->travelTo(now()->setDateTime(2026, 11, 7, 14, 0));
        $group = Offering::factory()->create();
        $earlier = AssessmentPeriod::factory()->create([
            'offering_id' => $group->id, 'ends_on' => '2026-06-30',
        ]);
        $current = AssessmentPeriod::factory()->create([
            'offering_id' => $group->id, 'number' => 2, 'starts_on' => '2026-07-01',
        ]);
        app(ClosureWorkflow::class)->closePeriod(User::factory()->coordinator()->create(), $earlier);
        $student = User::factory()->create();
        $enrollment = Enrollment::factory()->create([
            'offering_id' => $group->id, 'student_id' => $student->id, 'active_from' => '2026-07-01',
        ]);

        $this->login($student)->get(route('history.index', ['enrollment_id' => $enrollment->id]))
            ->assertOk()->assertViewHas('selectedPeriod', fn ($period) => $period->is($current));
        $this->get(route('history.index', ['enrollment_id' => $enrollment->id, 'period_id' => $earlier->id]))
            ->assertOk()->assertSee('Tu inscripción queda fuera de las fechas de este cómputo.');
    }

    public function test_teacher_calendar_is_restricted_to_currently_assigned_groups(): void
    {
        $this->travelTo(now()->setDateTime(2026, 11, 7, 14, 0));
        $teacher = User::factory()->teacher()->create();
        $own = Offering::factory()->create(['teacher_id' => $teacher->id]);
        $foreign = Offering::factory()->create();
        $periodA = AssessmentPeriod::factory()->create(['offering_id' => $own->id]);
        $periodB = AssessmentPeriod::factory()->create(['offering_id' => $foreign->id]);
        ClassSession::factory()->create(['offering_id' => $own->id, 'period_id' => $periodA->id,
            'starts_at' => '2026-11-08T16:00:00Z', 'ends_at' => '2026-11-08T17:00:00Z']);
        ClassSession::factory()->create(['offering_id' => $foreign->id, 'period_id' => $periodB->id,
            'starts_at' => '2026-11-08T17:00:00Z', 'ends_at' => '2026-11-08T18:00:00Z']);
        $this->login($teacher)->get(route('calendar.index', ['from' => '2026-11-07', 'to' => '2026-11-10']))
            ->assertOk()->assertSee($own->subject->name)->assertDontSee($foreign->subject->name);
        $this->get(route('calendar.index', ['teacher_id' => $foreign->teacher_id]))->assertForbidden();
    }

    public function test_student_can_choose_only_sessions_in_their_enrollment_to_request_permission(): void
    {
        $student = User::factory()->create();
        $own = Offering::factory()->create();
        $foreign = Offering::factory()->create();
        Enrollment::factory()->create(['offering_id' => $own->id, 'student_id' => $student->id, 'active_from' => '2026-01-01']);
        $period = AssessmentPeriod::factory()->create(['offering_id' => $own->id]);
        $foreignPeriod = AssessmentPeriod::factory()->create(['offering_id' => $foreign->id]);
        $class = ClassSession::factory()->create(['offering_id' => $own->id, 'period_id' => $period->id]);
        $otherClass = ClassSession::factory()->create(['offering_id' => $foreign->id, 'period_id' => $foreignPeriod->id]);

        $this->login($student)->get(route('requests.eligible'))->assertOk()
            ->assertSee(route('requests.create', $class))
            ->assertDontSee(route('requests.create', $otherClass));
        $this->login($own->teacher)->get(route('requests.eligible'))->assertForbidden();
    }
}
