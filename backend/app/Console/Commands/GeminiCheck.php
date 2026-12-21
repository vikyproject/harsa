<?php

namespace App\Console\Commands;

use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiException;
use App\Support\Vector;
use Illuminate\Console\Command;

class GeminiCheck extends Command
{
    protected $signature = 'gemini:check {--skip-chat : Lewati uji jawaban (hanya cek kunci, model, dan embedding)}';

    protected $description = 'Memeriksa kunci API, daftar model, embedding, dan jawaban Gemini';

    public function handle(GeminiClient $gemini): int
    {
        if (! $gemini->isConfigured()) {
            $this->error('GEMINI_API_KEY belum diisi di backend/.env.');

            return self::FAILURE;
        }
        $this->info('1. Kunci API terisi ('.strlen((string) config('gemini.api_key')).' karakter).');

        try {
            // 2. Daftar model
            $models = $gemini->listModels();
            $this->info('2. Kunci diterima Google. '.count($models).' model tersedia untuk kunci ini.');

            $embeddingModels = array_values(array_map(
                fn ($m) => $m['name'],
                array_filter($models, fn ($m) => in_array('embedContent', $m['methods'], true)),
            ));
            $chatModels = array_values(array_map(
                fn ($m) => $m['name'],
                array_filter($models, fn ($m) => in_array('generateContent', $m['methods'], true)
                    && str_contains($m['name'], 'flash')
                    && ! preg_match('/(image|tts|live|audio|omni|exp|preview|thinking|8b|latest)/', $m['name'])),
            ));
            rsort($chatModels);

            $this->line('   Model embedding: '.($embeddingModels ? implode(', ', $embeddingModels) : '(tidak ada)'));
            $this->line('   Model jawaban jenis Flash yang stabil (pilih satu untuk GEMINI_CHAT_MODEL):');
            foreach (array_slice($chatModels, 0, 12) as $name) {
                $this->line("     - {$name}");
            }

            $embeddingModel = $gemini->embeddingModel();
            if (! in_array($embeddingModel, $embeddingModels, true)) {
                $this->error("   Model embedding \"{$embeddingModel}\" tidak ada di daftar. Periksa GEMINI_EMBEDDING_MODEL.");

                return self::FAILURE;
            }

            // 3. Embedding
            $query = 'Siapa yang menyetujui pengeluaran dana event?';
            $relevant = 'Pengeluaran dana event disetujui oleh ketua atau koordinator setelah dicatat bendahara.';
            $irrelevant = 'Jadwal pertandingan futsal dimulai pukul sembilan pagi di lapangan kampus.';

            [$vecRelevant, $vecIrrelevant] = $gemini->embedMany([$relevant, $irrelevant], GeminiClient::TASK_DOCUMENT);
            $vecQuery = $gemini->embed($query, GeminiClient::TASK_QUERY);

            $simRelevant = Vector::cosine($vecQuery, $vecRelevant);
            $simIrrelevant = Vector::cosine($vecQuery, $vecIrrelevant);

            $this->info(sprintf(
                '3. Embedding berfungsi: %d dimensi, panjang vektor %.4f (harus mendekati 1).',
                count($vecQuery),
                Vector::norm($vecQuery),
            ));
            $this->line(sprintf('   Kemiripan dengan kalimat yang relevan   : %.4f', $simRelevant));
            $this->line(sprintf('   Kemiripan dengan kalimat yang tak relevan: %.4f', $simIrrelevant));

            if ($simRelevant <= $simIrrelevant) {
                $this->error('   Kalimat yang relevan seharusnya lebih mirip. Ada yang tidak beres dengan embedding.');

                return self::FAILURE;
            }

            // 4. Jawaban
            if ($this->option('skip-chat')) {
                $this->warn('4. Uji jawaban dilewati.');

                return self::SUCCESS;
            }
            if (! $gemini->chatModel()) {
                $this->warn('4. GEMINI_CHAT_MODEL belum diisi. Pilih satu nama dari daftar di atas, isi di backend/.env, lalu jalankan perintah ini lagi.');

                return self::SUCCESS;
            }
            if (! in_array($gemini->chatModel(), array_map(fn ($m) => $m['name'], $models), true)) {
                $this->error('4. Model "'.$gemini->chatModel().'" tidak ada di daftar model untuk kunci ini. Periksa GEMINI_CHAT_MODEL.');

                return self::FAILURE;
            }

            $answer = $gemini->generate('Sebutkan ibu kota Indonesia dalam satu kata saja.');
            $this->info('4. Jawaban berfungsi (model '.$gemini->chatModel().'). Jawaban uji: '.$answer);
        } catch (GeminiException $e) {
            $this->error($e->getMessage());
            if ($e->detail) {
                $this->line('   Rincian: '.$e->detail);
            }

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Semua pemeriksaan lolos.');

        return self::SUCCESS;
    }
}