@php($role = auth()->user()->role->value)
<aside class="smartaulaues-sidebar" id="sidebar" aria-label="Menú principal">
    <a class="sidebar-brand" href="{{ route('dashboard') }}" aria-label="{{ config('smartaulaues.name') }}, ir al inicio"><x-logo /></a>
    <div class="sidebar-section-title">ESPACIO ACADÉMICO</div>
    <nav class="sidebar-nav">
        <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
            @if (request()->routeIs('dashboard')) aria-current="page" @endif><x-icon name="grid" />Inicio</a>
        <a href="{{ route('offerings.index') }}"
            class="sidebar-link {{ request()->routeIs('offerings.*', 'admin.offerings.*') && !request()->routeIs('offerings.sessions.*') ? 'active' : '' }}"
            @if (request()->routeIs('offerings.*') && !request()->routeIs('offerings.sessions.*')) aria-current="page" @endif><x-icon
                name="book" />{{ $role === 'student' ? 'Mis materias' : 'Materias y grupos' }}</a>
        @if ($role === 'coordinator')
            <a href="{{ route('admin.students.index') }}" class="sidebar-link {{ request()->routeIs('admin.students.*') ? 'active' : '' }}"><x-icon name="users" />Estudiantes</a>
            <a href="{{ route('admin.teachers.index') }}" class="sidebar-link {{ request()->routeIs('admin.teachers.*') ? 'active' : '' }}"><x-icon name="user" />Docentes</a>
            <a href="{{ route('admin.formats.index') }}" class="sidebar-link {{ request()->routeIs('admin.formats.*') ? 'active' : '' }}"><x-icon name="calendar" />Formatos de ciclos</a>
            <a href="{{ route('admin.subjects.index') }}" class="sidebar-link {{ request()->routeIs('admin.subjects.*') ? 'active' : '' }}"><x-icon name="book" />Catálogo de materias</a>
            <a href="{{ route('admin.cycles.index') }}"
                class="sidebar-link {{ request()->routeIs('admin.cycles.*') ? 'active' : '' }}"><x-icon
                    name="calendar" />Ciclos académicos</a>
            <a href="{{ route('admin.users.index') }}"
                class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}"><x-icon
                    name="users" />Coordinación</a>
            <a href="{{ route('admin.audit.index') }}" class="sidebar-link {{ request()->routeIs('admin.audit.*') ? 'active' : '' }}"><x-icon name="clock" />Bitácora de cambios</a>
        @endif
        <div class="sidebar-section-title">SEGUIMIENTO</div>
        <a href="{{ route('calendar.index') }}" class="sidebar-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}"><x-icon name="calendar" />Calendario</a>
        <a href="{{ route('history.index') }}" class="sidebar-link {{ request()->routeIs('history.*') ? 'active' : '' }}"><x-icon name="chart" />Historial académico</a>
        <a href="{{ route('sessions.index') }}" class="sidebar-link {{ request()->routeIs('sessions.*', 'offerings.sessions.*') ? 'active' : '' }}"><x-icon name="calendar" />Sesiones y asistencia</a>
        <a href="{{ route('requests.index') }}" class="sidebar-link {{ request()->routeIs('requests.*') ? 'active' : '' }}"><x-icon name="file" />Permisos</a>
        <a href="{{ route('notifications.index') }}" class="sidebar-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}"><x-icon name="bell" />Avisos <span class="badge-soft ms-auto">{{ auth()->user()->unreadNotifications()->count() }}</span></a>
        @if($role === 'coordinator')<a href="{{ route('admin.credentials.index') }}" class="sidebar-link {{ request()->routeIs('admin.credentials.*') ? 'active' : '' }}"><x-icon name="nfc" />Credenciales NFC</a>@endif
        @if ($role === 'coordinator')
            <a class="sidebar-link" href="{{ route('admin.physical-terminals.index') }}"><x-icon name="nfc" />Terminales físicas</a>
        @endif
        @if ($role === 'student')
            <a class="sidebar-link" href="{{ route('terminal.qr.show') }}"><x-icon name="checklist" />Escanear QR de terminal</a>
        @endif
        @if (in_array($role, config('modules.reports.roles'), true))
            <a href="{{ route('reports.index') }}" class="sidebar-link {{ request()->routeIs('reports.*') ? 'active' : '' }}"
                @if (request()->routeIs('reports.index')) aria-current="page" @endif><x-icon name="chart" />{{ config('modules.reports.title') }}</a>
        @endif
        @foreach (config('modules') as $key => $module)
            @if (in_array($role, $module['roles'], true) && !in_array($key, ['attendance', 'requests', 'credentials', 'reports']))
                <a href="{{ $key === 'imports' ? route('admin.imports.index') : ($key === 'news' ? route('news.index') : route('modules.show', $key)) }}"
                    class="sidebar-link {{ (request()->routeIs('modules.show') && request()->route('module') === $key) || ($key === 'imports' && request()->routeIs('admin.imports.*')) || ($key === 'news' && request()->routeIs('news.*')) ? 'active' : '' }}"><x-icon
                        :name="$module['icon']" />{{ $module['title'] }}</a>
            @endif
        @endforeach
        @if (in_array($role, ['coordinator', 'teacher'], true))
            <div class="sidebar-section-title">TERMINAL MÓVIL</div>
            <a href="{{ route('terminal.index') }}"
                class="sidebar-link {{ request()->routeIs('terminal.*') ? 'active' : '' }}"><x-icon
                    name="nfc" />Terminal NFC</a>
        @endif
    @if(auth()->user()?->role === \App\Enums\Role::Student)<a class="sidebar-link {{ request()->routeIs('student.shared-tag') ? 'active' : '' }}" href="{{ route('student.shared-tag') }}" @if(request()->routeIs('student.shared-tag')) aria-current="page" @endif><x-icon name="nfc" />Leer etiqueta compartida</a>@endif</nav>
    <a href="{{ route('help.index') }}" class="sidebar-link mx-3 {{ request()->routeIs('help.*') ? 'active' : '' }}"
        @if (request()->routeIs('help.*')) aria-current="page" @endif><x-icon name="help" />Ayuda</a>
    <div class="sidebar-bottom"><span
            class="sidebar-dot"></span>{{ auth()->user()->role->label() }}<small>v{{ config('smartaulaues.version') }}</small>
    </div>
</aside>
