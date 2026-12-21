<?php

namespace App\Services\Gemini;

use Illuminate\Support\Facades\Cache;

/** Hitungan harian potongan teks yang dikirim ke embedding. Hari berganti pukul 00.00 waktu Pasifik, seperti kuota Gemini. */
class EmbedQuota
{
    private const TIMEZONE = 'America/Los_Angeles';

    private function key(): string
    {
        return 'knowledge:embeds:'.now(self::TIMEZONE)->format('Y-m-d');
    }

    private function store()
    {
        return Cache::store('file');
    }

    public function limit(): int
    {
        return (int) config('knowledge.embed_daily_limit');
    }

    public function used(): int
    {
        return (int) $this->store()->get($this->key(), 0);
    }

    public function record(int $count): void
    {
        $this->store()->put($this->key(), $this->used() + $count, now()->addDays(2));
    }

    /** Apakah $count potongan lagi masih muat dalam jatah hari ini. */
    public function allows(int $count): bool
    {
        $limit = $this->limit();

        return $limit <= 0 || $this->used() + $count <= $limit;
    }

    /** Detik sampai kuota harian direset, ditambah selisih aman lima menit. */
    public function secondsUntilReset(): int
    {
        $reset = now(self::TIMEZONE)->addDay()->startOfDay();

        return max(60, (int) abs(now()->diffInSeconds($reset))) + 300;
    }

    /** Jam reset berikutnya dalam WIB, misalnya "14.00". Berubah mengikuti waktu musim panas Amerika. */
    public function resetTimeJakarta(): string
    {
        return now(self::TIMEZONE)->addDay()->startOfDay()->setTimezone('Asia/Jakarta')->format('H.i');
    }
}