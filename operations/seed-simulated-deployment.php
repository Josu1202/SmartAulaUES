<?php

use App\Models\User;
use Database\Seeders\SimulatedDeploymentSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($argc !== 2) {
    fwrite(STDERR, "Indica la base de preparación. Redirige la salida a un archivo privado.\n");
    exit(2);
}

try {
    $credentials = $app->make(SimulatedDeploymentSeeder::class)->seed($argv[1]);
    $users = User::orderBy('role')->orderBy('name')->get();
    echo "# Accesos privados de SmartAulaUES\n\n";
    echo 'Sitio: '.config('app.url')."/login\n\n";
    echo "Estas cuentas ficticias sirven para iniciar sesión en SmartAulaUES. Cada una tiene una contraseña inicial propia. El correo estudiantil reproduce el formato institucional de la UES. Guarda el archivo fuera de Git.\n\n";
    echo "| Perfil | Nombre | Carné | Correo de acceso | Contraseña inicial |\n| --- | --- | --- | --- | --- |\n";
    foreach ($users as $user) {
        $role = match ($user->role->value) {
            'coordinator' => 'Coordinación',
            'teacher' => 'Docente',
            'student' => 'Estudiante',
        };
        $card = $user->student_code ?? '—';
        echo "| {$role} | {$user->name} | {$card} | `{$user->email}` | `{$credentials[$user->email]}` |\n";
    }
} catch (ValidationException $error) {
    fwrite(STDERR, 'Falló la preparación: '.implode(' ', array_merge(...array_values($error->errors())))."\n");
    exit(1);
} catch (Throwable $error) {
    $detail = get_class($error) === RuntimeException::class ? $error->getMessage() : get_class($error);
    fwrite(STDERR, 'Falló la preparación: '.$detail."\n");
    exit(1);
}
