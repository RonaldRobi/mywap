<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Lanjutkan token Sanctum sedia ada daripada had 30 hari kepada 365 hari
     * supaya pengguna tidak perlu log masuk semula selepas kemas kini app.
     */
    public function up(): void
    {
        $minutes = (int) config('sanctum.expiration');

        if ($minutes <= 0) {
            DB::table('personal_access_tokens')
                ->whereNotNull('expires_at')
                ->update(['expires_at' => null]);

            return;
        }

        DB::table('personal_access_tokens')
            ->whereNotNull('expires_at')
            ->chunkById(500, function ($tokens) use ($minutes) {
                foreach ($tokens as $token) {
                    $extended = $token->created_at
                        ? Carbon::parse($token->created_at)->addMinutes($minutes)
                        : now()->addMinutes($minutes);

                    if ($token->expires_at && Carbon::parse($token->expires_at)->lt($extended)) {
                        DB::table('personal_access_tokens')
                            ->where('id', $token->id)
                            ->update(['expires_at' => $extended]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Tarikh luput asal tidak dipulihkan.
    }
};
