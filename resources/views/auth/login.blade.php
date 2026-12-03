<!doctype html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#171717">
    <title>Iniciar sesión · {{ config('smartaulaues.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}?v={{ config('smartaulaues.version') }}" type="image/svg+xml">@vite('resources/js/app.js')
</head>

<body class="login-page">
    <main class="login-shell">
        <section class="login-story" aria-label="Universidad de El Salvador">
            <x-logo />
            <div class="login-story-copy">
                <h2>Universidad de El Salvador</h2>
                <p>Registro de asistencia y seguimiento de clases.</p>
            </div>
        </section>
        <section class="login-form-area">
            <div class="login-form-wrap">
                <h1>Iniciar sesión</h1>
                <p class="text-secondary mb-4">Accede con la cuenta que te asignó Coordinación.</p>
                @if ($errors->any())
                    <div class="alert alert-danger" id="login-error" role="alert">{{ $errors->first() }}</div>
                @endif
                @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
                @php($emailInvalid = $errors->has('email') && !filter_var(old('email'), FILTER_VALIDATE_EMAIL))
                <form method="POST" action="{{ route('login') }}" @if($errors->any()) aria-describedby="login-error" @endif><input type="hidden" name="_form" value="{{ hash('sha256', 'auth/login.blade.php:1'.'|'.(route('login'))) }}">@csrf
                    <div class="mb-3"><label class="form-label" for="email">Correo electrónico</label><input
                            class="form-control form-control-lg @if($emailInvalid) is-invalid @endif" @if($emailInvalid) aria-invalid="true" @endif id="email"
                            type="email" name="email" value="{{ \App\Support\FormState::old(hash('sha256', 'auth/login.blade.php:1'.'|'.(route('login'))), 'email') }}"
                            autocomplete="username" required autofocus></div>
                    <div class="mb-3"><label class="form-label" for="password">Contraseña</label>
                        <div class="password-field"><input class="form-control form-control-lg" id="password"
                                type="password" name="password" autocomplete="current-password" required><button
                                type="button" data-password-toggle aria-controls="password"
                                aria-label="Mostrar contraseña" aria-pressed="false"><x-icon name="eye" /></button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg w-100 login-submit">Iniciar sesión<x-icon
                            name="arrow" /></button>
                </form>
                <div class="login-help"><x-icon name="lock" />
                    <p>Si olvidaste tu contraseña, solicita el restablecimiento a Coordinación.</p>
                </div>
                <small class="login-version">{{ config('smartaulaues.name') }} · v{{ config('smartaulaues.version') }}</small>
            </div>
        </section>
    </main>
</body>

</html>
