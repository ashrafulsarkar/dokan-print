<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\DB;

/** System health for the super admin (§11.6). */
class SystemStatus
{
    /** @return list<array{uuid: string, queue: string, job: string, error: string, failed_at: string}> */
    public function failedJobs(int $limit = 50): array
    {
        return DB::table('failed_jobs')->latest('failed_at')->limit($limit)
            ->get(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->map(fn ($j) => [
                'uuid' => $j->uuid,
                'queue' => $j->queue,
                'job' => json_decode($j->payload, true)['displayName'] ?? '?',
                'error' => mb_strimwidth((string) strtok((string) $j->exception, "\n"), 0, 300, '…'),
                'failed_at' => (string) $j->failed_at,
            ])->values()->all();
    }
}
