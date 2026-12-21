<?php

namespace App\Services\Gemini;

use App\Support\Vector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiClient
{
    /** Untuk potongan dokumen yang disimpan. */
    public const TASK_DOCUMENT = 'RETRIEVAL_DOCUMENT';

    /** Untuk pertanyaan pengguna. */
    public const TASK_QUERY = 'RETRIEVAL_QUERY';

    /** Jumlah teks maksimal dalam satu permintaan batch. */
    private const BATCH_LIMIT = 100;

    public function isConfigured(): bool
    {
        return filled(config('gemini.api_key'));
    }

    public function embeddingModel(): string
    {
        return (string) config('gemini.embedding_model');
    }

    public function embeddingDimensions(): int
    {
        return (int) config('gemini.embedding_dimensions');
    }

    public function chatModel(): ?string
    {
        return config('gemini.chat_model') ?: null;
    }

    // ---------------------------------------------------------------- embedding

    /** Embedding satu teks, sudah dinormalkan. */
    public function embed(string $text, string $taskType = self::TASK_QUERY): array
    {
        $data = $this->request('POST', "models/{$this->embeddingModel()}:embedContent", $this->embedPayload($text, $taskType));

        return $this->toVector($data['embedding']['values'] ?? null);
    }

    /**
     * Embedding banyak teks sekaligus, dalam urutan yang sama. Dipecah otomatis per 100 teks.
     *
     * @param  string[]  $texts
     * @return array<int, float[]>
     */
    public function embedMany(array $texts, string $taskType = self::TASK_DOCUMENT): array
    {
        $vectors = [];

        foreach (array_chunk(array_values($texts), self::BATCH_LIMIT) as $batch) {
            $data = $this->request('POST', "models/{$this->embeddingModel()}:batchEmbedContents", [
                'requests' => array_map(fn (string $text) => $this->embedPayload($text, $taskType), $batch),
            ]);

            $items = $data['embeddings'] ?? [];
            if (count($items) !== count($batch)) {
                throw new GeminiException('Jumlah hasil embedding tidak sama dengan jumlah teks yang dikirim.');
            }
            foreach ($items as $item) {
                $vectors[] = $this->toVector($item['values'] ?? null);
            }
        }

        return $vectors;
    }

    private function embedPayload(string $text, string $taskType): array
    {
        return [
            'model' => 'models/'.$this->embeddingModel(),
            'content' => ['parts' => [['text' => $text]]],
            'taskType' => $taskType,
            'outputDimensionality' => $this->embeddingDimensions(),
        ];
    }

    private function toVector(mixed $values): array
    {
        if (! is_array($values) || $values === []) {
            throw new GeminiException('Gemini tidak mengembalikan embedding.');
        }
        if (count($values) !== $this->embeddingDimensions()) {
            throw new GeminiException(
                'Jumlah dimensi embedding ('.count($values).') tidak sama dengan GEMINI_EMBEDDING_DIMENSIONS ('.$this->embeddingDimensions().').'
            );
        }

        // Hanya vektor 3072 dimensi yang sudah dinormalkan API, jadi selalu dinormalkan di sini
        return Vector::normalize(array_map('floatval', $values));
    }

    // ---------------------------------------------------------------- jawaban

    /**
     * Menyusun jawaban teks dari satu perintah. Anggaran token mencakup "pemikiran" model,
     * jadi nilainya sengaja longgar agar jawaban tidak terpotong kosong.
     */
    public function generate(string $prompt, ?string $system = null, float $temperature = 0.2, int $maxOutputTokens = 2048): string
    {
        $model = $this->chatModel();
        if (! $model) {
            throw new GeminiException('GEMINI_CHAT_MODEL belum diisi di backend/.env. Jalankan php artisan gemini:check untuk melihat model yang tersedia.');
        }

        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => $temperature, 'maxOutputTokens' => $maxOutputTokens],
        ];
        if ($system) {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        $data = $this->request('POST', "models/{$model}:generateContent", $payload);

        $candidate = $data['candidates'][0] ?? null;
        if (! $candidate) {
            $reason = $data['promptFeedback']['blockReason'] ?? null;
            throw new GeminiException(
                $reason ? "Gemini menolak permintaan ini ({$reason})." : 'Gemini tidak memberikan jawaban.',
                null,
                false,
                $reason,
            );
        }

        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            $text .= $part['text'] ?? '';
        }

        if (trim($text) === '') {
            $finish = $candidate['finishReason'] ?? 'tidak diketahui';
            throw new GeminiException(
                $finish === 'MAX_TOKENS'
                    ? 'Jawaban Gemini terpotong sebelum selesai. Coba pertanyaan yang lebih ringkas.'
                    : "Gemini mengembalikan jawaban kosong ({$finish}).",
                null,
                false,
                $finish,
            );
        }

        return trim($text);
    }

        // ---------------------------------------------------------------- jawaban berbentuk JSON

    /**
     * Jawaban berbentuk JSON dari model tertentu (bawaan: model jawaban biasa).
     * Skema dikirim sebagai responseJsonSchema; bila model menolaknya (galat 400), diulang tanpa skema.
     * Keluaran tetap harus divalidasi oleh pemanggil.
     */
    public function generateJson(string $prompt, ?string $system, array $schema, ?string $model = null, float $temperature = 0.4, int $maxOutputTokens = 4096): array
    {
        $model = $model ?: $this->chatModel();
        if (! $model) {
            throw new GeminiException('Model Gemini belum diisi di backend/.env.');
        }

        $payload = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxOutputTokens,
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $schema,
            ],
        ];
        if ($system) {
            $payload['systemInstruction'] = ['parts' => [['text' => $system]]];
        }

        try {
            $data = $this->request('POST', "models/{$model}:generateContent", $payload, [], 1);
        } catch (GeminiException $e) {
            // Kunci yang salah tidak akan membaik tanpa skema; selain itu skema mungkin tidak didukung model ini
            if ($e->status !== 400 || stripos((string) $e->detail, 'api key') !== false) {
                throw $e;
            }

            unset($payload['generationConfig']['responseJsonSchema']);
            $data = $this->request('POST', "models/{$model}:generateContent", $payload, [], 1);
        }

        // Pagar kode (tiga tanda petik balik) di awal dan akhir dibuang bila model menambahkannya
        $fence = str_repeat('`', 3);
        $text = trim((string) preg_replace('/^'.$fence.'(?:json)?\s*|\s*'.$fence.'$/i', '', trim($this->answerText($data))));

        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            throw new GeminiException('AI mengembalikan format yang tidak dapat dibaca. Coba lagi.', null, true, mb_substr($text, 0, 200));
        }

        return $decoded;
    }

    /** Teks jawaban dari respons generateContent; galat yang jelas bila diblokir atau kosong. */
    private function answerText(array $data): string
    {
        $candidate = $data['candidates'][0] ?? null;
        if (! $candidate) {
            $reason = $data['promptFeedback']['blockReason'] ?? null;

            throw new GeminiException(
                $reason ? "Gemini menolak permintaan ini ({$reason})." : 'Gemini tidak memberikan jawaban.',
                null,
                false,
                $reason,
            );
        }

        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            $text .= $part['text'] ?? '';
        }

        if (trim($text) === '') {
            $finish = $candidate['finishReason'] ?? 'tidak diketahui';

            throw new GeminiException(
                $finish === 'MAX_TOKENS' ? 'Jawaban AI terpotong sebelum selesai. Coba lagi.' : "Gemini mengembalikan jawaban kosong ({$finish}).",
                null,
                $finish === 'MAX_TOKENS',
                $finish,
            );
        }

        return $text;
    }

    // ---------------------------------------------------------------- daftar model

    /** @return array<int, array{name: string, display: string, methods: string[]}> */
    public function listModels(): array
    {
        $models = [];
        $pageToken = null;

        do {
            $data = $this->request('GET', 'models', [], array_filter(['pageSize' => 200, 'pageToken' => $pageToken]));

            foreach ($data['models'] ?? [] as $model) {
                $models[] = [
                    'name' => (string) preg_replace('#^models/#', '', $model['name'] ?? ''),
                    'display' => $model['displayName'] ?? '',
                    'methods' => $model['supportedGenerationMethods'] ?? [],
                ];
            }
            $pageToken = $data['nextPageToken'] ?? null;
        } while ($pageToken);

        return $models;
    }

    // ---------------------------------------------------------------- jaringan

    /** Mengirim permintaan. Kunci dikirim lewat header, bukan di alamat, supaya tidak masuk catatan akses. */
    private function request(string $method, string $path, array $payload = [], array $query = [], int $retries = 3): array
    {
        if (! $this->isConfigured()) {
            throw new GeminiException('GEMINI_API_KEY belum diisi di backend/.env.');
        }

        $client = Http::baseUrl(rtrim((string) config('gemini.base_url'), '/'))
            ->withHeaders(['x-goog-api-key' => (string) config('gemini.api_key')])
            ->acceptJson()
            ->timeout((int) config('gemini.timeout'))
            // Coba lagi bila koneksi gagal, kena batas laju, atau layanan Google sedang bermasalah
            ->retry($retries, 1500, function (Throwable $e) {
                if ($e instanceof ConnectionException) {
                    return true;
                }

                return $e instanceof RequestException
                    && in_array($e->response->status(), [429, 500, 502, 503, 504], true);
            }, throw: false);

        try {
            $response = $method === 'GET' ? $client->get($path, $query) : $client->post($path, $payload);
        } catch (ConnectionException $e) {
            throw new GeminiException(
                'Tidak dapat terhubung ke layanan Gemini. Periksa koneksi internet server.',
                null,
                true,
                $e->getMessage(),
                $e,
            );
        }

        if ($response->failed()) {
            throw $this->errorFor($response);
        }

        return $response->json() ?? [];
    }

    private function errorFor(Response $response): GeminiException
    {
        $status = $response->status();
        $detail = mb_substr((string) $response->json('error.message', $response->body()), 0, 300);

        [$message, $retryable] = match (true) {
            $status === 400 && stripos($detail, 'api key') !== false => ['Kunci API Gemini tidak valid. Periksa GEMINI_API_KEY di backend/.env.', false],
            $status === 400 => ['Permintaan ke Gemini ditolak.', false],
            $status === 401, $status === 403 => ['Kunci API Gemini ditolak atau tidak punya izin untuk layanan ini.', false],
            $status === 404 => ['Model Gemini tidak ditemukan. Periksa nama model di backend/.env.', false],
            $status === 429 => ['Kuota atau batas laju Gemini terlampaui. Coba lagi beberapa saat.', true],
            $status >= 500 => ['Layanan Gemini sedang bermasalah. Coba lagi beberapa saat.', true],
            default => ["Gemini mengembalikan galat ({$status}).", false],
        };

        return new GeminiException($message, $status, $retryable, $detail);
    }
}