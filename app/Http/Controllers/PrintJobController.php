<?php

namespace App\Http\Controllers;

use App\Models\PrintJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrintJobController extends Controller
{
    public function health(Request $request): JsonResponse
    {
        if (! $this->isAuthorizedAgent($request)) {
            return response()->json(['message' => 'Unauthorized print agent.'], 401);
        }

        $this->expireStaleJobs();

        return response()->json([
            'ok' => true,
            'paper_width' => (int) config('thermal_print.paper_width', 58),
            'pending_count' => PrintJob::where('status', PrintJob::STATUS_PENDING)->count(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function next(Request $request): JsonResponse
    {
        if (! $this->isAuthorizedAgent($request)) {
            return response()->json(['message' => 'Unauthorized print agent.'], 401);
        }

        $this->expireStaleJobs();

        $job = DB::transaction(function () {
            // Reclaim jobs stuck in "printing" for more than 2 minutes (up to 3 attempts)
            PrintJob::where('status', PrintJob::STATUS_PRINTING)
                ->where('claimed_at', '<', now()->subMinutes(2))
                ->where('attempts', '<', 3)
                ->update([
                    'status' => PrintJob::STATUS_PENDING,
                    'claimed_at' => null,
                ]);

            $nextJob = PrintJob::where('status', PrintJob::STATUS_PENDING)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $nextJob) {
                return null;
            }

            $nextJob->update([
                'status' => PrintJob::STATUS_PRINTING,
                'claimed_at' => now(),
                'attempts' => $nextJob->attempts + 1,
                'error_message' => null,
            ]);

            return $nextJob->fresh();
        });

        if (! $job) {
            return response()->json(['job' => null]);
        }

        return response()->json([
            'job' => [
                'id' => $job->id,
                'kode_transaksi' => $job->kode_transaksi,
                'paper_width' => $job->paper_width,
                'payload_base64' => $job->payload_base64,
                'preview_text' => $job->preview_text,
                'attempts' => $job->attempts,
                'created_at' => $job->created_at?->toIso8601String(),
            ],
        ]);
    }

    public function complete(Request $request, PrintJob $printJob): JsonResponse
    {
        if (! $this->isAuthorizedAgent($request)) {
            return response()->json(['message' => 'Unauthorized print agent.'], 401);
        }

        $printJob->update([
            'status' => PrintJob::STATUS_DONE,
            'printed_at' => now(),
            'error_message' => null,
        ]);

        return response()->json([
            'ok' => true,
            'id' => $printJob->id,
            'status' => $printJob->status,
        ]);
    }

    public function fail(Request $request, PrintJob $printJob): JsonResponse
    {
        if (! $this->isAuthorizedAgent($request)) {
            return response()->json(['message' => 'Unauthorized print agent.'], 401);
        }

        $errorMessage = trim((string) $request->input('error_message', 'Unknown print error'));

        $printJob->update([
            'status' => PrintJob::STATUS_FAILED,
            'error_message' => mb_substr($errorMessage, 0, 1000),
        ]);

        return response()->json([
            'ok' => true,
            'id' => $printJob->id,
            'status' => $printJob->status,
        ]);
    }

    private function isAuthorizedAgent(Request $request): bool
    {
        $configuredToken = (string) config('thermal_print.agent_token', '');
        if ($configuredToken === '') {
            return false;
        }

        $providedToken = (string) ($request->bearerToken() ?: $request->header('X-Print-Agent-Token', ''));
        if ($providedToken === '') {
            return false;
        }

        return hash_equals($configuredToken, $providedToken);
    }

    private function expireStaleJobs(): void
    {
        $ttlMinutes = (int) config('thermal_print.job_ttl_minutes', 10);
        if ($ttlMinutes <= 0) {
            return;
        }

        PrintJob::where('status', PrintJob::STATUS_PENDING)
            ->where('created_at', '<', now()->subMinutes($ttlMinutes))
            ->update([
                'status' => PrintJob::STATUS_EXPIRED,
                'error_message' => "Antrean cetak kedaluwarsa (>{$ttlMinutes} menit).",
            ]);
    }
}
