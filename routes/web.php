<?php

use App\Http\Controllers\AbsenceRequestController;
use App\Http\Controllers\AcademicClosureController;
use App\Http\Controllers\AcademicTimelineController;
use App\Http\Controllers\Admin\AcademicCycleController;
use App\Http\Controllers\Admin\AssessmentPeriodController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\CycleFormatController;
use App\Http\Controllers\Admin\EnrollmentController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\NfcCredentialController;
use App\Http\Controllers\Admin\OfferingController as AdminOfferingController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardTrackingCsvController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfferingController;
use App\Http\Controllers\PhysicalTerminalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReadinessController;
use App\Http\Controllers\ReportCsvController;
use App\Http\Controllers\ReportPdfController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\TerminalController;
use App\Http\Controllers\TerminalQrController;
use App\Http\Controllers\TerminalWriteBatchController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::get('/health/ready', ReadinessController::class)->name('health.ready');
Route::get('/check-in/{portal}', [CheckInController::class, 'show'])->name('checkin.show');
Route::middleware(['auth', 'active', 'auth.session', 'password.changed'])->group(function (): void {
    Route::prefix('student/terminal-qr')->name('terminal.qr.')->middleware('role:student')->group(function (): void {
        Route::view('/', 'terminal.scan')->name('show');
        Route::post('/resolve', [TerminalQrController::class, 'resolve'])->middleware('throttle:20,1')->name('resolve');
        Route::post('/check-in', [TerminalQrController::class, 'store'])->middleware('throttle:30,1')->name('store');
    });
    Route::prefix('sessions/{session}/physical-terminal')->name('sessions.physical-terminal.')->middleware('role:coordinator,teacher')->group(function (): void {
        Route::get('/', [PhysicalTerminalController::class, 'assignment'])->name('show');
        Route::post('/', [PhysicalTerminalController::class, 'assign'])->middleware('throttle:20,1')->name('assign');
        Route::delete('/{assignment}', [PhysicalTerminalController::class, 'release'])->whereUuid('assignment')->name('release');
    });
    Route::view('/student/shared-tag', 'attendance.shared-tag')->middleware('role:student')->name('student.shared-tag');
    Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::get('/sessions/{session}', [SessionController::class, 'show'])->name('sessions.show');
    Route::get('/offerings/{offering}/sessions/create', [SessionController::class, 'create'])->name('offerings.sessions.create');
    Route::post('/offerings/{offering}/sessions', [SessionController::class, 'store'])->name('offerings.sessions.store');
    Route::get('/offerings/{offering}/sessions/{session}/edit', [SessionController::class, 'edit'])->scopeBindings()->name('offerings.sessions.edit');
    Route::put('/offerings/{offering}/sessions/{session}', [SessionController::class, 'update'])->scopeBindings()->name('offerings.sessions.update');
    Route::post('/sessions/{session}/state/{operation}', [SessionController::class, 'transition'])->whereIn('operation', ['start', 'finish', 'cancel'])->name('sessions.state');
    Route::post('/sessions/{session}/portals', [AttendanceController::class, 'open'])->middleware('throttle:20,1')->name('sessions.portals');
    Route::post('/portals/{portal}/close', [AttendanceController::class, 'close'])->name('portals.close');
    Route::post('/teacher/reader-sessions', [AttendanceController::class, 'reader'])->middleware('role:coordinator,teacher')->name('readers.store');
    Route::delete('/teacher/reader-sessions/{readerSession}', [AttendanceController::class, 'closeReader'])->middleware('role:coordinator,teacher')->name('readers.close');
    Route::post('/teacher/nfc-readings', [AttendanceController::class, 'nfc'])->middleware(['role:coordinator,teacher', 'throttle:120,1'])->name('readings.store');
    Route::post('/sessions/{session}/manual-attendance', [AttendanceController::class, 'manual'])->middleware(['role:coordinator,teacher', 'throttle:120,1'])->name('sessions.manual');
    Route::post('/sessions/{session}/attendances/{attendance}/correct', [AttendanceController::class, 'correct'])->name('sessions.correct');
    Route::post('/check-in/{portal}', [CheckInController::class, 'store'])->middleware(['role:student', 'throttle:30,1'])->name('checkin.store');
    Route::get('/requests', [AbsenceRequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/eligible-sessions', [AbsenceRequestController::class, 'eligible'])->name('requests.eligible');
    Route::get('/sessions/{session}/request', [AbsenceRequestController::class, 'create'])->name('requests.create');
    Route::post('/sessions/{session}/request', [AbsenceRequestController::class, 'store'])->middleware('throttle:12,1')->name('requests.store');
    Route::get('/requests/{absenceRequest}', [AbsenceRequestController::class, 'show'])->name('requests.show');
    Route::post('/requests/{absenceRequest}/resolve', [AbsenceRequestController::class, 'resolve'])->name('requests.resolve');
    Route::get('/requests/{absenceRequest}/evidence', [AbsenceRequestController::class, 'evidence'])->name('requests.evidence');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/history', [AcademicTimelineController::class, 'history'])->name('history.index');
    Route::get('/calendar', [AcademicTimelineController::class, 'calendar'])->name('calendar.index');
    Route::get('/news', [NewsController::class, 'index'])->name('news.index');
    Route::get('/news/create', [NewsController::class, 'create'])->middleware('role:coordinator,teacher')->name('news.create');
    Route::post('/news', [NewsController::class, 'store'])->middleware(['role:coordinator,teacher', 'throttle:10,1'])->name('news.store');
    Route::get('/news/{news}', [NewsController::class, 'show'])->name('news.show');
    Route::get('/news/{news}/edit', [NewsController::class, 'edit'])->middleware('role:coordinator,teacher')->name('news.edit');
    Route::put('/news/{news}', [NewsController::class, 'update'])->middleware(['role:coordinator,teacher', 'throttle:10,1'])->name('news.update');
    Route::post('/news/{news}/publish', [NewsController::class, 'publish'])->middleware(['role:coordinator,teacher', 'throttle:10,1'])->name('news.publish');
    Route::post('/news/{news}/archive', [NewsController::class, 'archive'])->middleware(['role:coordinator,teacher', 'throttle:10,1'])->name('news.archive');
    Route::get('/dashboard/seguimiento.csv', DashboardTrackingCsvController::class)
        ->middleware(['role:teacher', 'throttle:10,1'])->name('dashboard.tracking.csv');
    Route::middleware('role:coordinator,teacher')->group(function (): void {
        Route::get('/reports', [ReportPdfController::class, 'index'])->name('reports.index');
        Route::post('/reports/{reportVersion}/generate', [ReportPdfController::class, 'generate'])->middleware('throttle:10,1')->name('reports.generate');
        Route::get('/reports/{reportVersion}/download', [ReportPdfController::class, 'download'])->name('reports.download');
        Route::post('/reports/{reportVersion}/csv/generate', [ReportCsvController::class, 'generate'])->middleware('throttle:10,1')->name('reports.csv.generate');
        Route::get('/reports/{reportVersion}/csv/download', [ReportCsvController::class, 'download'])->name('reports.csv.download');
    });
    Route::get('/help', [HelpController::class, 'index'])->name('help.index');
    Route::post('/help/tour/skip', [HelpController::class, 'skip'])->middleware('throttle:12,1')->name('help.tour.skip');
    Route::post('/help/tour/complete', [HelpController::class, 'complete'])->middleware('throttle:12,1')->name('help.tour.complete');
    Route::get('/profile', ProfileController::class)->name('profile');
    Route::put('/profile/password', [ProfileController::class, 'changePassword'])->middleware('throttle:6,1')->name('profile.password');
    Route::get('/offerings', [OfferingController::class, 'index'])->name('offerings.index');
    Route::get('/offerings/{offering}', [OfferingController::class, 'show'])->name('offerings.show');
    Route::redirect('/modules/imports', '/admin/imports')->middleware('role:coordinator');
    Route::redirect('/modules/attendance', '/sessions');
    Route::redirect('/modules/requests', '/requests');
    Route::redirect('/modules/credentials', '/admin/nfc-credentials')->middleware('role:coordinator');
    Route::get('/modules/news', fn () => to_route('news.index'));
    Route::get('/modules/reports', fn () => to_route('reports.index'))->middleware('role:coordinator,teacher');
    Route::prefix('admin')->name('admin.')->middleware('role:coordinator')->group(function (): void {
        Route::prefix('physical-terminals')->name('physical-terminals.')->group(function (): void {
            Route::get('/', [PhysicalTerminalController::class, 'index'])->name('index');
            Route::post('/', [PhysicalTerminalController::class, 'provision'])->middleware('throttle:10,1')->name('create');
            Route::post('/{terminal}/rotate', [PhysicalTerminalController::class, 'provision'])->whereUuid('terminal')->middleware('throttle:10,1')->name('rotate');
            Route::post('/{terminal}/enable-nfc', [PhysicalTerminalController::class, 'enableNfc'])->whereUuid('terminal')->name('enable-nfc');
            Route::post('/{terminal}/disable', [PhysicalTerminalController::class, 'disable'])->whereUuid('terminal')->name('disable');
        });
        Route::prefix('nfc-credentials/terminal-jobs')->name('terminal-jobs.')->group(function (): void {
            Route::get('/', [PhysicalTerminalController::class, 'jobs'])->name('index');
            Route::post('/', [PhysicalTerminalController::class, 'issue'])->middleware('throttle:20,1')->name('issue');
            Route::get('/batch', [TerminalWriteBatchController::class, 'show'])->name('batch.show');
            Route::post('/batch', [TerminalWriteBatchController::class, 'start'])->middleware('throttle:10,1')->name('batch.start');
            Route::get('/batch/{batch}/signal', [TerminalWriteBatchController::class, 'signal'])->whereUuid('batch')->middleware('throttle:45,1')->name('batch.signal');
            Route::post('/batch/{batch}/{operation}', [TerminalWriteBatchController::class, 'operate'])->whereUuid('batch')
                ->whereIn('operation', ['prepare', 'retry', 'skip', 'finish'])->middleware('throttle:30,1')->name('batch.operate');
            Route::delete('/{command}', [PhysicalTerminalController::class, 'cancel'])->whereUuid('command')->name('cancel');
        });
        Route::post('/offerings/{offering}/state/{operation}', [AdminOfferingController::class, 'state'])->whereIn('operation', ['deactivate', 'reactivate', 'expire-resources'])->name('offerings.state');
        Route::delete('/offerings/{offering}', [AdminOfferingController::class, 'destroy'])->name('offerings.destroy');
        Route::post('/periods/{period}/close', [AcademicClosureController::class, 'closePeriod'])->name('periods.close');
        Route::post('/periods/{period}/reopen', [AcademicClosureController::class, 'reopenPeriod'])->name('periods.reopen');
        Route::post('/cycles/{cycle}/close', [AcademicClosureController::class, 'closeCycle'])->name('cycles.close');
        Route::post('/cycles/{cycle}/reopen', [AcademicClosureController::class, 'reopenCycle'])->name('cycles.reopen');
        Route::post('/sessions/{session}/review/{operation}', [AcademicClosureController::class, 'reviewSession'])->whereIn('operation', ['recover-start', 'reconcile'])->name('sessions.review');
        Route::post('/requests/{absenceRequest}/reopen', [AcademicClosureController::class, 'reopenDecision'])->name('requests.reopen');
        Route::get('/students/batch', [ImportController::class, 'manualForm'])->name('students.batch');
        Route::post('/students/batch', [ImportController::class, 'manualPreview'])->block(60, 10)->middleware('throttle:12,1')->name('students.batch.preview');
        foreach (['students' => 'student', 'teachers' => 'teacher'] as $directory => $role) {
            Route::get('/'.$directory, [UserController::class, 'index'])->defaults('directory_role', $role)->name($directory.'.index');
            Route::get('/'.$directory.'/create', [UserController::class, 'create'])->defaults('directory_role', $role)->name($directory.'.create');
            Route::post('/'.$directory, [UserController::class, 'store'])->defaults('directory_role', $role)->name($directory.'.store');
            Route::get('/'.$directory.'/{user}/edit', [UserController::class, 'edit'])->defaults('directory_role', $role)->name($directory.'.edit');
            Route::put('/'.$directory.'/{user}', [UserController::class, 'update'])->defaults('directory_role', $role)->name($directory.'.update');
        }
        Route::resource('formats', CycleFormatController::class)->except(['show', 'destroy']);
        Route::get('/nfc-credentials', [NfcCredentialController::class, 'index'])->name('credentials.index');
        Route::post('/nfc-credentials', [NfcCredentialController::class, 'store'])->middleware('throttle:20,1')->name('credentials.store');
        Route::post('/nfc-credentials/{credential}/confirm', [NfcCredentialController::class, 'confirm'])->middleware('throttle:60,1')->name('credentials.confirm');
        Route::post('/nfc-credentials/{credential}/revoke', [NfcCredentialController::class, 'revoke'])->middleware('throttle:20,1')->name('credentials.revoke');
        Route::get('/offerings/{offering}/students', [EnrollmentController::class, 'batch'])->name('offerings.students');
        Route::post('/offerings/{offering}/students', [EnrollmentController::class, 'storeBatch'])->name('offerings.students.store');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::put('/users/{user}/password', [UserController::class, 'resetPassword'])->middleware('throttle:10,1')->name('users.password');
        Route::resource('cycles', AcademicCycleController::class)->except(['show', 'destroy']);
        Route::resource('subjects', SubjectController::class)->except(['show', 'destroy']);
        Route::resource('offerings', AdminOfferingController::class)->only(['create', 'store', 'edit', 'update']);
        Route::resource('offerings.periods', AssessmentPeriodController::class)->only(['create', 'store', 'edit', 'update'])->scoped();
        Route::resource('offerings.enrollments', EnrollmentController::class)->only(['create', 'store', 'edit', 'update'])->scoped();
        Route::get('/audit', AuditController::class)->name('audit.index');
        Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
        Route::get('/imports/templates/{kind}', [ImportController::class, 'template'])->name('imports.template');
        Route::post('/imports/preview', [ImportController::class, 'preview'])->middleware('throttle:12,1')->block(60, 10)->name('imports.preview');
        Route::post('/imports/confirm', [ImportController::class, 'confirm'])->middleware('throttle:12,1')->block(60, 10)->name('imports.confirm');
    });
    Route::get('/teacher/terminal', TerminalController::class)->middleware('role:coordinator,teacher')->name('terminal.index');
});

// Keep the web session available on unknown pages so the recovery links can use it.
// Exclude disabled registration so the GET fallback cannot turn POST /register into 405.
Route::fallback(fn () => abort(404))
    ->where('fallbackPlaceholder', '(?!register/?$|(?:api|build|storage)(?:/|$)).*');
