<?php

namespace App\Console\Commands;

use App\Models\OtpCode;
use Illuminate\Console\Command;

/**
 * Prunes old OTP rows so the otp_codes table never grows unbounded (A-06 / M-03).
 *
 * Signature: taban:prune-expired-otps {--hours=24}
 *
 * Deletes rows that are expired OR already consumed AND older than the given
 * number of hours (default 24h), in chunks of 500 rows so the command is safe
 * on a large table (no long locks, no huge DELETE statements).
 *
 * Schedule (add to routes/console.php during merge — Track 3 owns that file):
 *   Schedule::command('taban:prune-expired-otps --hours=24')->hourly()->withoutOverlapping();
 */
class PruneExpiredOtps extends Command
{
    protected $signature = 'taban:prune-expired-otps {--hours=24 : حذف کدهای منقضی یا مصرف‌شده‌ای که قدیمی‌تر از این تعداد ساعت هستند}';

    protected $description = 'پاک‌سازی کدهای OTP منقضی/مصرف‌شدهٔ قدیمی به‌صورت تکه‌تکه (۵۰۰ ردیف در هر بار)';

    private const CHUNK_SIZE = 500;

    public function handle(): int
    {
        $hours = (int) $this->option('hours');
        $hours = $hours > 0 ? $hours : 24;
        $cutoff = now()->subHours($hours);

        $deleted = 0;

        do {
            $ids = OtpCode::query()
                ->where(function ($query) use ($cutoff): void {
                    // Expired codes (lease over)
                    $query->where('expires_at', '<', $cutoff)
                        // ...or already consumed OTPs older than the cutoff
                        ->orWhere(function ($inner) use ($cutoff): void {
                            $inner->whereNotNull('consumed_at')
                                ->where('consumed_at', '<', $cutoff);
                        });
                })
                ->orderBy('id')
                ->limit(self::CHUNK_SIZE)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $deleted += (int) OtpCode::query()->whereIn('id', $ids)->delete();
        } while (count($ids) === self::CHUNK_SIZE);

        $this->info('Pruned expired/consumed OTP rows: ' . $deleted);

        return self::SUCCESS;
    }
}
