<?php

namespace App\Console\Commands;

use App\Services\Activity\ActivityRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ActivityPrune extends Command
{
    protected $signature = 'activity:prune
        {--days= : Masa simpan dalam hari (bawaan: ACTIVITY_LOG_RETENTION_DAYS)}
        {--dry-run : Hanya menghitung, tanpa menghapus}';

    protected $description = 'Menghapus catatan aktivitas yang melewati masa simpan';

    private const BATCH = 5000;

    public function handle(ActivityRecorder $recorder): int
    {
        $given = $this->option('days');
        $days = $given !== null ? (int) $given : (int) config('activity.retention_days');

        if ($given !== null && (! ctype_digit((string) $given) || $days < 30)) {
            $this->error('Masa simpan minimal 30 hari, supaya salah ketik tidak menghapus seluruh log.');

            return self::FAILURE;
        }
        if ($days <= 0) {
            $this->info('Masa simpan tidak diatur (catatan disimpan selamanya). Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $old = fn () => DB::table('activity_logs')->where('created_at', '<', $cutoff);
        $count = $old()->count();

        $this->line("Catatan lebih tua dari {$days} hari (sebelum {$cutoff->format('Y-m-d H:i')}): {$count} catatan.");

        if ($this->option('dry-run') || $count === 0) {
            return self::SUCCESS;
        }

        // Dihapus bertahap agar tabel tidak terkunci lama
        $deleted = 0;
        do {
            $batch = $old()->limit(self::BATCH)->delete();
            $deleted += $batch;
        } while ($batch === self::BATCH);

        // Penghapusan itu sendiri meninggalkan jejak
        $recorder->record([
            'actor' => null,
            'action' => 'deleted',
            'category' => 'keamanan',
            'description' => "membersihkan {$deleted} catatan log yang lebih lama dari {$days} hari",
        ]);

        $this->info("Selesai. {$deleted} catatan dihapus.");

        return self::SUCCESS;
    }
}