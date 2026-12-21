<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\User;
use App\Services\Gemini\GeminiException;
use App\Services\RiskAi\RiskAiAnalyzer;
use App\Services\RiskAi\RiskAiContext;
use App\Services\RiskAi\RiskAiException;
use Illuminate\Console\Command;

class RiskAnalyze extends Command
{
    protected $signature = 'risk:analyze
        {event : Nomor event}
        {--refresh : Abaikan hasil tersimpan dan panggil Gemini (memakai satu jatah harian)}
        {--show-input : Tampilkan data yang dikirim ke AI, tanpa memanggil Gemini}';

    protected $description = 'Menjalankan analisis risiko AI untuk satu event dan menampilkan hasilnya';

    public function handle(RiskAiAnalyzer $analyzer, RiskAiContext $context): int
    {
        $event = Event::find((int) $this->argument('event'));
        if (! $event) {
            $this->error('Event tidak ditemukan.');

            return self::FAILURE;
        }

        if ($this->option('show-input')) {
            $this->line('Data yang akan dikirim ke AI:');
            $this->line(json_encode($context->build($event), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));

            return self::SUCCESS;
        }

        $user = User::where('role', User::ROLE_ADMIN)->orderBy('user_id')->first();
        $this->line("Event  : {$event->name}");
        $this->line('Model  : '.($analyzer->model() ?? '(belum diisi)'));

        try {
            $result = $analyzer->analyze($event, $user, (bool) $this->option('refresh'));
        } catch (RiskAiException|GeminiException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->line('Sumber : '.($result['meta']['cached'] ? 'hasil tersimpan (tidak memakai kuota)' : 'panggilan baru ke Gemini'));
        $this->line('Sisa jatah hari ini: '.($result['meta']['remaining_today'] ?? 'tanpa batas').' dari '.$result['meta']['limit_today']);

        $this->newLine();
        $this->info('RINGKASAN');
        $this->line($result['summary'] ?: '(kosong)');

        $this->newLine();
        $this->info('PRIORITAS');
        foreach ($result['priorities'] as $i => $text) {
            $this->line(($i + 1).'. '.$text);
        }

        $this->newLine();
        $this->info('USULAN RISIKO ('.count($result['suggestions']).')');
        foreach ($result['suggestions'] as $i => $s) {
            $this->newLine();
            $this->line(sprintf('%d. %s  [%s]  K%d x D%d = %d (%s)', $i + 1, $s['title'], $s['category'] ?? '-', $s['likelihood'], $s['impact'], $s['score'], $s['level']));
            $this->line('   Alasan   : '.$s['reason']);
            $this->line('   Mitigasi : '.$s['mitigation']);
        }

        return self::SUCCESS;
    }
}