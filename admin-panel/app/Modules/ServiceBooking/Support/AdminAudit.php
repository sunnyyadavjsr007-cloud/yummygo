<?php

namespace App\Modules\ServiceBooking\Support;

use Illuminate\Support\Facades\DB;

/** Writes the marketplace admin activity log (every override/approval/publish is recorded with who, what and why). */
final class AdminAudit
{
    public static function record(string $action, ?string $subjectType = null, ?int $subjectId = null, ?array $before = null, ?array $after = null, ?string $reason = null, ?int $adminId = null): void
    {
        DB::table('service_admin_activity_logs')->insert([
            'admin_id' => $adminId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'reason' => $reason,
            'before' => $before === null ? null : json_encode($before),
            'after' => $after === null ? null : json_encode($after),
            'ip' => request()?->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
