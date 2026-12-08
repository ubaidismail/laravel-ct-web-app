<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MarketingDailyQuota
{
    public function reserve(int $dailyLimit): bool
    {
        return DB::transaction(function () use ($dailyLimit): bool {
            $date = today()->toDateString();
            $legacyAttempts = DB::table('marketing_deliveries')
                ->whereDate('attempted_at', $date)
                ->count();
            DB::table('marketing_send_quotas')->insertOrIgnore([
                'send_date' => $date,
                'reserved_count' => $legacyAttempts,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $quota = DB::table('marketing_send_quotas')
                ->where('send_date', $date)
                ->lockForUpdate()
                ->first();

            if ($quota->reserved_count >= max(0, $dailyLimit)) {
                return false;
            }

            DB::table('marketing_send_quotas')
                ->where('send_date', $date)
                ->update([
                    'reserved_count' => $quota->reserved_count + 1,
                    'updated_at' => now(),
                ]);

            return true;
        });
    }

    public function usedToday(): int
    {
        $reserved = DB::table('marketing_send_quotas')
            ->where('send_date', today()->toDateString())
            ->value('reserved_count');

        return $reserved === null
            ? (int) DB::table('marketing_deliveries')->whereDate('attempted_at', today())->count()
            : (int) $reserved;
    }
}
