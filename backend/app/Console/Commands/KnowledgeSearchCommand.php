<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Gemini\GeminiException;
use App\Services\Knowledge\KnowledgeAnswerer;
use App\Services\Knowledge\KnowledgeSearch;
use Illuminate\Console\Command;

class KnowledgeSearchCommand extends Command
{
    protected $signature = 'knowledge:search
        {question : Pertanyaan}
        {--user= : Nomor pengguna yang bertanya (bawaan: Admin pertama)}
        {--event= : Batasi pada satu event}
        {--limit=8 : Jumlah hasil mentah yang ditampilkan}
        {--ask : Sekaligus minta jawaban dari model}';

    protected $description = 'Menampilkan skor kemiripan mentah untuk menyetel ambang pencarian (memakai kuota embedding)';

    public function handle(KnowledgeSearch $search, KnowledgeAnswerer $answerer): int
    {
        $user = $this->option('user')
            ? User::find((int) $this->option('user'))
            : User::where('role', User::ROLE_ADMIN)->orderBy('user_id')->first();

        if (! $user) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        $question = (string) $this->argument('question');
        $eventId = $this->option('event') ? (int) $this->option('event') : null;

        try {
            $found = $search->search($user, $question, $eventId, raw: true, limit: max(1, (int) $this->option('limit')));

            $this->line("Penanya : {$user->name} (".$user->role.')');
            $this->line("Dokumen yang bisa dicari: {$found['documents']} | potongan dibandingkan: {$found['considered']}");
            $this->line('Ambang saat ini: '.config('knowledge.min_similarity').' (KNOWLEDGE_MIN_SIMILARITY), selisih maksimum dari yang terbaik: '.config('knowledge.relative_margin'));
            $this->newLine();

            if ($found['results'] === []) {
                $this->warn('Tidak ada potongan yang dibandingkan. Pastikan ada dokumen berstatus Terindeks yang boleh dilihat penanya.');

                return self::SUCCESS;
            }

            $threshold = (float) config('knowledge.min_similarity');
            foreach ($found['results'] as $rank => $result) {
                $lolos = $result['score'] >= $threshold ? 'lolos ' : 'DIBUANG';
                $this->line(sprintf(
                    '%d. [%s] %.3f  %s%s',
                    $rank + 1,
                    $lolos,
                    $result['score'],
                    $result['document']->title,
                    $result['section'] ? ' · '.$result['section'] : '',
                ));
                $this->line('      '.str_replace("\n", ' ', mb_substr($result['content'], 0, 140)).' ...');
            }

            if ($this->option('ask')) {
                $this->newLine();
                $this->info('Jawaban model:');
                $result = $answerer->ask($user, $question, [], $eventId);
                $this->line($result['answer']);
                $this->line('Sumber: '.($result['sources'] === [] ? '(tidak ada)' : implode('; ', array_map(
                    fn ($s) => '['.$s['number'].'] '.$s['title'].($s['cited'] ? ' (dirujuk)' : ''),
                    $result['sources'],
                ))));
            }
        } catch (GeminiException $e) {
            $this->error($e->getMessage());
            if ($e->detail) {
                $this->line('Rincian: '.$e->detail);
            }

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}