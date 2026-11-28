<?php

namespace Tests\Feature;

use App\Models\AcademicCycle;
use App\Models\Offering;
use App\Models\User;
use Database\Seeders\SimulatedDeploymentSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class SimulatedDeploymentTest extends TestCase
{
    public function test_three_cycles_have_closed_history_and_individual_login_credentials(): void
    {
        $this->travelTo(now('America/El_Salvador')->setDate(2026, 11, 28)->setTime(14, 0));
        config(['queue.default' => 'database']);

        $credentials = app(SimulatedDeploymentSeeder::class)->seed('siaa_test');

        $this->assertCount(81, array_unique($credentials));
        $this->assertDatabaseCount('users', 81);
        $this->assertDatabaseCount('academic_cycles', 3);
        $this->assertDatabaseCount('report_versions', 128);
        $this->assertDatabaseCount('absence_requests', 148);
        $this->assertDatabaseCount('offerings', 56);
        $this->assertDatabaseCount('class_sessions', 484);
        $this->assertDatabaseCount('attendances', 4662);
        $this->assertDatabaseCount('news', 3);
        $this->assertDatabaseCount('jobs', 131);
        $this->assertSame(0, DB::table('jobs')->where('available_at', '>', now()->timestamp)->count());
        $cycles = AcademicCycle::orderBy('starts_on')->get();
        $this->assertSame(['closed', 'closed', 'active'], $cycles->pluck('status')->all());
        foreach ($cycles as $index => $cycle) {
            $groups = Offering::whereBelongsTo($cycle, 'cycle')->get()->groupBy('subject_id');
            $this->assertCount($index === 0 ? 12 : 15, $groups);
            $this->assertEqualsCanonicalizing([1, 2], $groups->map->count()->unique()->values()->all());
        }
        $this->assertSame([14, 14, 14, 14, 14], User::where('role', 'student')->get()->groupBy('study_year')->sortKeys()->map->count()->values()->all());
        $this->assertSame(10, User::where('role', 'teacher')->count());
        $this->assertSame(1, User::where('role', 'coordinator')->count());
        foreach (User::all() as $user) {
            $this->assertTrue($user->active);
            $this->assertTrue(Hash::check($credentials[$user->email], $user->password));
            if ($user->role->value === 'student') {
                $this->assertMatchesRegularExpression('/^[A-Z]{2}\d{5}$/', $user->student_code);
                $this->assertSame(strtolower($user->student_code).'@ues.edu.sv', $user->email);
            }
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('base recién migrada y vacía');
        app(SimulatedDeploymentSeeder::class)->seed('siaa_test');
    }

    public function test_deployment_seed_rejects_an_unconfirmed_destination(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La base efectiva no corresponde');
        app(SimulatedDeploymentSeeder::class)->seed('smartaulaues');
    }
}
