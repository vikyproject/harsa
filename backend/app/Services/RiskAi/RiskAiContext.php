<?php

namespace App\Services\RiskAi;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\Risk;
use App\Models\Sponsorship;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\EventFinance;
use App\Services\RiskInsights;

/**
 * Menyusun data event yang boleh dikirim ke AI. Sengaja tanpa nama atau email orang, tanpa nominal rupiah,
 * tanpa nama sponsor dan nama tim. Teks bebas yang diketik pengguna dibersihkan dan dipendekkan.
 */
class RiskAiContext
{
    public function __construct(private EventFinance $finance, private RiskInsights $insights) {}

    public function build(Event $event): array
    {
        $summary = $this->finance->summary($event);
        $budget = (float) $summary['budget_total'];

        // Jumlah panitia per jabatan (tanpa nama)
        $positions = CommitteeMember::query()
            ->where('event_id', $event->event_id)
            ->selectRaw('position, COUNT(*) as total')
            ->groupBy('position')
            ->pluck('total', 'position');
        $perPosition = [];
        foreach (['ketua', 'koordinator', 'sekretaris', 'bendahara', 'anggota'] as $position) {
            $perPosition[$position] = (int) ($positions[$position] ?? 0);
        }

        // Kategori anggaran: nama dan porsi persen saja
        $categories = $event->budgets()->orderBy('budget_id')->get()->take(10)->map(fn ($row) => [
            'nama' => self::clean($row->category, 60),
            'porsi_persen' => $budget > 0 ? round((float) $row->planned_amount / $budget * 100, 1) : null,
        ])->values()->all();

        // Sponsor: jumlah per status dan nilai deal sebagai persen dari anggaran (tanpa nama dan nominal)
        $rows = Sponsorship::query()
            ->where('event_id', $event->event_id)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(value), 0) as total_value')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
        $perStatus = [];
        foreach (Sponsorship::STATUSES as $status) {
            $perStatus[$status] = (int) ($rows->get($status)?->total ?? 0);
        }
        $deal = (float) ($rows->get(Sponsorship::STATUS_DEAL)?->total_value ?? 0);

        // Turnamen: jumlah, nama gim, dan jumlah tim (tanpa nama tim)
        $tournaments = Tournament::query()->where('event_id', $event->event_id)->get(['tournament_id', 'game', 'status']);
        $teams = $tournaments->isEmpty() ? 0 : Team::query()->whereIn('tournament_id', $tournaments->pluck('tournament_id')->all())->count();

        $risks = Risk::query()
            ->where('event_id', $event->event_id)
            ->orderByDesc('score')
            ->orderBy('risk_id')
            ->limit((int) config('risk.ai.max_existing_risks'))
            ->get()
            ->map(fn (Risk $risk) => [
                'judul' => self::clean($risk->title, 120),
                'kategori' => $risk->category ? self::clean($risk->category, 50) : null,
                'kemungkinan' => (int) $risk->likelihood,
                'dampak' => (int) $risk->impact,
                'skor' => (int) $risk->score,
                'tingkat' => Risk::levelFor((int) $risk->score),
                'status' => $risk->status,
                'ada_penanggung_jawab' => $risk->owner_id !== null,
            ])
            ->values()
            ->all();

        $signals = array_map(fn (array $signal) => self::clean($signal['title'], 200), $this->insights->for($event)['signals']);

        return [
            'event' => [
                'nama' => self::clean($event->name, 120),
                'status' => $event->status,
                'lokasi' => $event->location ? self::clean($event->location, 100) : null,
                'hari_hingga_mulai' => (int) now()->startOfDay()->diffInDays($event->start_date->copy()->startOfDay(), false),
                'durasi_hari' => (int) $event->start_date->copy()->startOfDay()->diffInDays($event->end_date->copy()->startOfDay()) + 1,
            ],
            'panitia' => ['total' => array_sum($perPosition), 'per_jabatan' => $perPosition],
            'keuangan' => [
                'ada_anggaran' => $budget > 0,
                'realisasi_persen' => $summary['realization_pct'],
                'kategori_anggaran' => $categories,
                'transaksi_menunggu_persetujuan' => (int) $summary['pending']['count'],
            ],
            'sponsor' => [
                'jumlah_per_status' => $perStatus,
                'nilai_deal_persen_dari_anggaran' => $budget > 0 ? round($deal / $budget * 100, 1) : null,
            ],
            'turnamen' => [
                'jumlah' => $tournaments->count(),
                'gim' => $tournaments->pluck('game')->filter()->unique()->take(3)->map(fn ($game) => self::clean($game, 50))->values()->all(),
                'total_tim' => $teams,
            ],
            'risiko_tercatat' => $risks,
            'temuan_pemeriksaan_otomatis' => $signals,
        ];
    }

    public function json(array $context): string
    {
        return (string) json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Teks bebas dibersihkan: email dan nomor telepon disamarkan, tag dan karakter kontrol dibuang, lalu dipendekkan. */
    public static function clean(?string $text, int $max): string
    {
        $text = (string) $text;
        $text = (string) preg_replace('/[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+/u', '[email]', $text);
        $text = (string) preg_replace('/(?:\+?62|0)[\s.\-]?\d{2,3}[\s.\-]?\d{3,4}[\s.\-]?\d{3,5}/u', '[nomor]', $text);
        $text = (string) preg_replace('/\b\d{10,}\b/u', '[nomor]', $text);
        $text = strip_tags($text);
        $text = (string) preg_replace('/\p{C}+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, $max);
    }
}