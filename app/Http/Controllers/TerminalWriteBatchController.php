<?php

namespace App\Http\Controllers;

use App\Actions\Attendance\TerminalWriteBatch;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class TerminalWriteBatchController extends Controller
{
    private function key(Request $request): string
    {
        return TerminalWriteBatch::key($request->user(), $request->session()->getId());
    }

    public function start(Request $request, TerminalWriteBatch $batches): RedirectResponse
    {
        $data = $request->validate([
            'terminal_id' => ['required', 'uuid'],
            'student_ids' => ['required', 'array', 'list', 'min:1', 'max:'.TerminalWriteBatch::MAX_STUDENTS],
            'student_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        try {
            $batches->start($this->key($request), $data['terminal_id'], array_map('intval', $data['student_ids']));
        } catch (LockTimeoutException) {
            return to_route('admin.terminal-jobs.index')->withErrors(['batch' => 'Otra solicitud está preparando el lote. Vuelve a consultar.']);
        }

        return to_route('admin.terminal-jobs.batch.show');
    }

    public function show(Request $request, TerminalWriteBatch $batches): View|RedirectResponse
    {
        $progress = $batches->progress($this->key($request));

        return $progress ? view('terminal.batch', ['batch' => $progress])
            : to_route('admin.terminal-jobs.index')->with('status', 'Puedes preparar un nuevo lote.');
    }

    public function signal(Request $request, TerminalWriteBatch $batches, string $batch): JsonResponse
    {
        $progress = $batches->progress($this->key($request));
        abort_unless($progress && $progress['id'] === $batch, 404);
        $entry = $progress['entries'][$progress['current']] ?? null;

        return response()->json(['command_id' => $entry['command_id'] ?? null, 'status' => $entry['status'] ?? null],
            200, ['Cache-Control' => 'private, no-store']);
    }

    public function operate(Request $request, TerminalWriteBatch $batches, string $batch, string $operation): RedirectResponse
    {
        $data = $request->validate(['command_id' => ['nullable', 'uuid']]);
        try {
            $batches->operate($this->key($request), $request->user(), $batch, $data['command_id'] ?? null, $operation);
        } catch (LockTimeoutException) {
            return to_route('admin.terminal-jobs.batch.show')->withErrors(['batch' => 'Otra solicitud está actualizando el lote. Vuelve a consultar.']);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 409) {
                throw $exception;
            }
            return to_route('admin.terminal-jobs.batch.show')->withErrors([
                'batch' => $exception->getMessage() ?: 'Verifica que la terminal esté conectada y disponible para escribir.',
            ]);
        }

        return to_route($operation === 'finish' ? 'admin.terminal-jobs.index' : 'admin.terminal-jobs.batch.show');
    }
}
