<?php

namespace App\Console\Commands;

use App\Actions\Academic\AuditRecorder;
use App\Models\User;
use App\Rules\PasswordByteLimit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CreateCoordinator extends Command
{
    protected $signature = 'app:create-coordinator {--name=} {--email=} {--password-stdin} {--local-defaults : Usa la cuenta provisional configurada en el .env local}';

    protected $description = 'Crea la primera cuenta de Coordinación de una instalación vacía, sin contraseña predeterminada.';

    public function handle(AuditRecorder $audit): int
    {
        $local = $this->option('local-defaults');
        if ($local && ! app()->environment('local', 'testing')) {
            $this->error('La cuenta provisional se usa únicamente en instalaciones locales.');

            return self::FAILURE;
        }
        if ($local && ! $this->localConnection()) {
            $this->error('Configura PostgreSQL en el equipo local antes de crear la cuenta provisional.');

            return self::FAILURE;
        }
        $database = DB::connection()->getPdo()->query('select current_database()')->fetchColumn();
        $this->line('Base efectiva: '.$database.'.');
        if ($local && app()->environment('testing') && $database !== 'siaa_test') {
            $this->error('La base efectiva para pruebas debe ser siaa_test.');

            return self::FAILURE;
        }
        if ($local && User::exists()) {
            $this->info('La base ya contiene cuentas. Se conserva el acceso existente.');

            return self::SUCCESS;
        }
        if (User::where('role', 'coordinator')->exists()) {
            $this->error('Ya existe Coordinación. Usa la administración de cuentas de la aplicación.');

            return self::FAILURE;
        }
        $name = $local ? config('smartaulaues.local_coordinator.name') : ($this->option('name') ?: $this->ask('Nombre completo'));
        $email = $local ? config('smartaulaues.local_coordinator.email') : ($this->option('email') ?: $this->ask('Correo'));
        $email = mb_strtolower(trim((string) $email));
        $password = $local ? config('smartaulaues.local_coordinator.password')
            : ($this->option('password-stdin') ? rtrim(stream_get_contents(STDIN), "\r\n") : $this->secret('Contraseña (mínimo 12 caracteres)'));
        if ($local && blank($password)) {
            $this->info('Define LOCAL_COORDINATOR_PASSWORD en el .env o crea la cuenta con php artisan app:create-coordinator.');

            return self::SUCCESS;
        }
        if (! $local && ! $this->option('password-stdin') && $password !== $this->secret('Confirma la contraseña')) {
            $this->error('Las contraseñas no coinciden. No se creó la cuenta.');

            return self::FAILURE;
        }
        Validator::make(compact('name', 'email', 'password'), ['name' => 'required|string|max:255', 'email' => 'required|email:rfc|max:255',
            'password' => ['required', 'string', 'min:12', new PasswordByteLimit]])->validate();

        return DB::transaction(function () use ($name, $email, $password, $audit, $local): int {
            DB::select("select pg_advisory_xact_lock(hashtextextended('smartaulaues:first-coordinator', 0))");
            if ($local && User::exists()) {
                $this->info('La base ya contiene cuentas. Se conserva el acceso existente.');

                return self::SUCCESS;
            }
            if (User::where('role', 'coordinator')->exists()) {
                $this->error('Otra operación ya creó Coordinación. No se modificaron sus datos.');

                return self::FAILURE;
            }
            Validator::make(compact('email'), ['email' => 'unique:users'])->validate();
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'coordinator',
                'active' => true, 'must_change_password' => $local]);
            $audit->record($user, $user, 'user.created', reason: 'Alta inicial de Coordinación desde la administración del servidor.');
            $this->info('Cuenta de Coordinación creada. Inicia sesión con la contraseña elegida.');

            return self::SUCCESS;
        });
    }

    private function localConnection(): bool
    {
        if (config('database.default') !== 'pgsql') {
            return false;
        }
        if (app()->environment('testing')) {
            return config('database.connections.pgsql.database') === 'siaa_test';
        }
        $host = config('database.connections.pgsql.host');

        return in_array($host, ['db', 'localhost', '127.0.0.1', '::1'], true);
    }
}
