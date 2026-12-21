<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pembersihan log aktivitas yang melewati masa simpan, tiap hari pukul 02.00 (waktu aplikasi: WIB)
Schedule::command('activity:prune')->dailyAt('02:00')->withoutOverlapping();
// Token masuk yang sudah kedaluwarsa lebih dari 24 jam dihapus tiap hari
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('02:30')->withoutOverlapping();