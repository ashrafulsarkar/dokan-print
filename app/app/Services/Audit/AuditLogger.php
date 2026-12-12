<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Who changed what, when, and how it looked before and after (§11.2, §11.4). */
class AuditLogger
{
    public function log(string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?User $user = null, ?int $shopId = null): AuditLog
    {
        $user ??= auth()->user();

        return AuditLog::query()->create([
            'user_id' => $user?->id,
            'shop_id' => $shopId,
            'action' => $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /** Only the attributes that changed, before and after. */
    public function diff(array $before, array $after): array
    {
        $keys = array_keys(array_filter($after, fn ($v, $k) => ($before[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH));

        return [array_intersect_key($before, array_flip($keys)), array_intersect_key($after, array_flip($keys))];
    }
}
