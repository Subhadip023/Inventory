<?php

namespace App\Services;

use App\Models\Batch;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

/** How the last run of backup.sh went, read from the file it writes. */
class BackupStatusService
{
    private const FILE = 'backup-status.json';

    /** It runs every night, so two nights without one means something is wrong. */
    private const LATE_AFTER_HOURS = 36;

    /**
     * @return array{state: string, last_success: ?string, reason: ?string} state is never, ok, failed or late;
     *                                                                       last_success is ready to show
     */
    public function current(): array
    {
        $disk = Storage::disk('local');
        $saved = $disk->exists(self::FILE) ? json_decode((string) $disk->get(self::FILE), true) : null;
        $good = filled($saved['last_success'] ?? null) ? Carbon::parse($saved['last_success']) : null;

        return [
            'state' => match (true) {
                ! is_array($saved) => 'never',
                ($saved['result'] ?? null) !== 'ok' => 'failed',
                ! $good || $good->lt(now()->subHours(self::LATE_AFTER_HOURS)) => 'late',
                default => 'ok',
            },
            'last_success' => $good?->setTimezone(Batch::today()->getTimezone())->format('d M Y, h:i A'),
            'reason' => filled($saved['reason'] ?? null) ? $saved['reason'] : null,
        ];
    }
}
