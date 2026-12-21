<?php

namespace App\Services\RiskAi;

use Illuminate\Support\Facades\Cache;

class RiskAiQuota
{
    private const TIMEZONE = 'America/Los_Angeles';

    public function key(): string
    {
        return 'risk-ai:daily:'.now(self::TIMEZONE)->format('Y-m-d');
    }

    private function store()
    {
        return Cache::store('file');
    }

    public function limit(): int
    {
        return (int) config('risk.ai.daily_limit');
    }

    public function used(): int
    {
        return (int) $this->store()->get($this->key(), 0);
    }

    /** Sisa jatah hari ini, atau null bila tanpa batas. */
    public function remaining(): ?int
    {
        return $this->limit() <= 0 ? null : max(0, $this->limit() - $this->used());
    }

    public function allows(): bool
    {
        return $this->limit() <= 0 || $this->used() < $this->limit();
    }

    public function record(): void
    {
        $this->store()->put($this->key(), $this->used() + 1, now()->addDays(2));
    }

    /** Jam reset berikutnya dalam WIB, misalnya "14.00". */
    public function resetTimeJakarta(): string
    {
        return now(self::TIMEZONE)->addDay()->startOfDay()->setTimezone('Asia/Jakarta')->format('H.i');
    }
}