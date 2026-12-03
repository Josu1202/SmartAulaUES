<?php

namespace App\Actions\Attendance;

use App\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TerminalWriteBatch
{
    public const MAX_STUDENTS = 25;

    public function __construct(private PhysicalTerminalWorkflow $workflow) {}

    public static function key(User $actor, string $sessionId): string
    {
        return 'terminal-write-batch:'.$actor->id.':'.hash('sha256', $sessionId);
    }

    public function exists(string $key): bool
    {
        return Cache::has($key);
    }

    public function start(string $key, string $terminalId, array $studentIds): void
    {
        Cache::lock($key.':lock', 30)->block(5, function () use ($key, $terminalId, $studentIds): void {
            if ($this->exists($key)) {
                $this->fail('Finaliza el lote anterior antes de crear otro.');
            }
            $terminal = DB::table('physical_terminals')->where('id', $terminalId)->where('enabled', true)
                ->whereRaw("capabilities @> '[\"write\"]'::jsonb")
                ->where('last_seen_at', '>', now()->subSeconds(config('physical-terminal.offline_seconds')))->first(['name']);
            if (! $terminal) {
                $this->fail('Selecciona una terminal conectada con escritura NFC.');
            }
            $students = User::where('role', Role::Student)->where('active', true)->whereKey($studentIds)
                ->get(['id', 'name', 'student_code'])->keyBy('id');
            if ($students->count() !== count($studentIds)) {
                $this->fail('Selecciona únicamente estudiantes activos.');
            }
            $entries = [];
            foreach ($studentIds as $id) {
                $student = $students->get($id);
                $entries[] = ['student_id' => $student->id, 'name' => $student->name, 'code' => $student->student_code,
                    'command_id' => (string) Str::uuid(), 'skipped' => false];
            }
            $this->store($key, ['id' => (string) Str::uuid(), 'terminal_id' => $terminalId,
                'terminal_name' => $terminal->name, 'entries' => $entries]);
        });
    }

    public function progress(string $key): ?array
    {
        $batch = Cache::get($key);
        if ($batch === null) {
            return null;
        }
        $jobs = DB::table('terminal_commands')->join('nfc_credentials', 'nfc_credentials.id', '=', 'terminal_commands.credential_id')
            ->whereIn('terminal_commands.id', array_column($batch['entries'], 'command_id'))
            ->get(['terminal_commands.id', 'terminal_commands.state', 'terminal_commands.expires_at', 'terminal_commands.lease_until',
                'nfc_credentials.state as credential_state'])->keyBy('id');
        $current = null;
        $confirmed = 0;
        foreach ($batch['entries'] as $index => &$entry) {
            $job = $jobs->get($entry['command_id']);
            $entry['status'] = $entry['skipped'] ? 'skipped' : $this->status($job);
            if ($entry['status'] === 'confirmed') {
                $confirmed++;
            } elseif ($entry['status'] !== 'skipped' && $current === null) {
                $current = $index;
            }
        }
        unset($entry);

        return [...$batch, 'current' => $current, 'confirmed' => $confirmed];
    }

    public function operate(string $key, User $actor, string $batchId, ?string $commandId, string $operation): void
    {
        Cache::lock($key.':lock', 30)->block(5, fn () => DB::transaction(function () use ($key, $actor, $batchId, $commandId, $operation): void {
            $batch = $this->progress($key);
            abort_unless($batch && $batch['id'] === $batchId, 404);
            $this->workflow->terminal($batch['terminal_id'], allowDisabled: true);
            $batch = $this->progress($key);
            abort_unless($batch, 404);
            $entry = $batch['entries'][$batch['current']] ?? null;

            if ($operation === 'finish') {
                if ($this->isPending($entry['status'] ?? null)) {
                    $this->fail('Espera la confirmación o cancela la escritura en curso antes de cerrar el lote.');
                }
                if (($entry['command_id'] ?? null) !== $commandId) {
                    $this->fail('El lote avanzó. Revisa el turno actual antes de cerrarlo.');
                }
                Cache::forget($key);

                return;
            }

            if (! $entry || $entry['command_id'] !== $commandId) {
                $this->fail('El turno cambió. Revisa el progreso del lote.');
            }
            if ($this->isPending($entry['status'])) {
                $this->fail('Todavía hay una etiqueta en proceso.');
            }

            if ($operation === 'prepare') {
                abort_unless($entry['status'] === 'ready', 409);
                $this->workflow->issue($actor, User::findOrFail($entry['student_id']), $batch['terminal_id'], $entry['command_id']);
            } elseif ($operation === 'retry') {
                abort_if($entry['status'] === 'ready', 409);
                $batch['entries'][$batch['current']]['command_id'] = (string) Str::uuid();
            } else {
                $batch['entries'][$batch['current']]['skipped'] = true;
            }

            $this->store($key, $batch);
        }));
    }

    private function status(?object $job): string
    {
        return match (true) {
            $job === null => 'ready',
            $job->state !== 'pending' => $job->state,
            CarbonImmutable::parse($job->expires_at)->lte(now()) => 'expired',
            $job->credential_state !== 'pending' => 'replaced',
            $job->lease_until && CarbonImmutable::parse($job->lease_until)->gt(now()) => 'leased',
            default => 'pending',
        };
    }

    private function isPending(?string $status): bool
    {
        return in_array($status, ['pending', 'leased'], true);
    }

    private function store(string $key, array $batch): void
    {
        Cache::put($key, ['id' => $batch['id'], 'terminal_id' => $batch['terminal_id'], 'terminal_name' => $batch['terminal_name'],
            'entries' => array_map(fn ($entry) => array_diff_key($entry, ['status' => null]), $batch['entries'])], now()->addHours(2));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['batch' => $message]);
    }
}
