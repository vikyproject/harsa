<?php

namespace App\Services;

use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\Risk;
use App\Models\Sponsorship;
use App\Models\Tournament;
use Illuminate\Support\Collection;

/**
 * Pemeriksaan risiko berbasis aturan untuk satu event: hasilnya pasti dan konsisten, tanpa AI.
 * Setiap temuan menunjuk tab yang perlu dibuka.
 */
class RiskInsights
{
    private const SEVERITY_ORDER = ['danger' => 0, 'warn' => 1, 'info' => 2];

    private const RULES = 9;

    public function __construct(private EventFinance $finance) {}

    public function for(Event $event): array
    {
        $risks = Risk::query()->where('event_id', $event->event_id)->get();
        $active = $risks->where('status', '!=', Risk::STATUS_DITUTUP)->values();
        $high = $active->filter(fn (Risk $risk) => (int) $risk->score >= Risk::HIGH_FROM)->values();

        $ctx = [
            'over' => in_array($event->status, ['selesai', 'dibatalkan'], true),
            'running' => $event->status === Event::STATUS_BERJALAN,
            'days' => $this->daysToStart($event), // negatif bila sudah mulai
        ];

        $signals = [
            ...$this->highWithoutOwner($high),
            ...$this->highStillOpen($high, $ctx),
            ...$this->budget($event, $active, $ctx),
            ...$this->committeeGaps($event, $ctx),
            ...$this->noRisks($risks, $ctx),
            ...$this->staleOpen($active),
            ...$this->tournamentGap($event, $active, $ctx),
            ...$this->sponsorGap($event, $ctx),
            ...$this->closing($active, $event),
        ];

        // usort stabil: urutan aturan dipertahankan di dalam tingkat yang sama
        usort($signals, fn ($a, $b) => self::SEVERITY_ORDER[$a['severity']] <=> self::SEVERITY_ORDER[$b['severity']]);

        $counts = ['danger' => 0, 'warn' => 0, 'info' => 0];
        foreach ($signals as $signal) {
            $counts[$signal['severity']]++;
        }

        return [
            'event_id' => $event->event_id,
            'overall' => $counts['danger'] > 0 ? 'mendesak' : ($counts['warn'] > 0 ? 'perhatian' : ($counts['info'] > 0 ? 'catatan' : 'baik')),
            'counts' => $counts,
            'signals' => $signals,
            'rules_checked' => self::RULES,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    // ---------------------------------------------------------------- aturan

    private function highWithoutOwner(Collection $high): array
    {
        $unowned = $high->whereNull('owner_id')->values();
        if ($unowned->isEmpty()) {
            return [];
        }

        return [$this->signal(
            'high_no_owner',
            'danger',
            "{$unowned->count()} risiko tinggi belum punya penanggung jawab",
            'Tetapkan penanggung jawab untuk '.$this->titles($unowned).'.',
            'risiko',
            $unowned->pluck('risk_id')->all(),
        )];
    }

    private function highStillOpen(Collection $high, array $ctx): array
    {
        $near = $ctx['running'] || ($ctx['days'] >= 0 && $ctx['days'] <= (int) config('risk.soon_days'));
        $open = $high->where('status', 'terbuka')->values();

        if ($ctx['over'] || ! $near || $open->isEmpty()) {
            return [];
        }

        $when = $ctx['running'] ? 'sedang berjalan' : 'mulai '.$this->daysText($ctx['days']);

        return [$this->signal(
            'high_still_open',
            'danger',
            "Event {$when}, {$open->count()} risiko tinggi masih berstatus Terbuka",
            'Susun rencana mitigasi lalu ubah statusnya menjadi Dimitigasi: '.$this->titles($open).'.',
            'risiko',
            $open->pluck('risk_id')->all(),
        )];
    }

    private function budget(Event $event, Collection $active, array $ctx): array
    {
        if ($ctx['over']) {
            return [];
        }

        $pct = $this->finance->summary($event)['realization_pct'];
        if ($pct === null) {
            return [];
        }

        $uncovered = $this->mentions($active, config('risk.keywords.finance')) ? '' : ' Belum ada risiko tentang dana yang tercatat.';
        $text = str_replace('.', ',', (string) $pct);

        if ($pct > 100) {
            return [$this->signal('over_budget', 'danger', "Pengeluaran melebihi anggaran ({$text}%)", 'Tinjau pengeluaran di tab Financial dan catat risikonya.'.$uncovered, 'financial')];
        }

        if ($pct >= (int) config('risk.budget_warn_pct')) {
            return [$this->signal('over_budget', 'warn', "Anggaran sudah terpakai {$text}%", 'Sisa anggaran menipis; pantau pengeluaran berikutnya.'.$uncovered, 'financial')];
        }

        return [];
    }

    private function committeeGaps(Event $event, array $ctx): array
    {
        if ($ctx['over'] || (! $ctx['running'] && $ctx['days'] > (int) config('risk.horizon_days'))) {
            return [];
        }

        $positions = CommitteeMember::query()->where('event_id', $event->event_id)->pluck('position')->all();
        $signals = [];

        if (! in_array('bendahara', $positions, true)) {
            $signals[] = $this->signal(
                'committee_gap_bendahara',
                'warn',
                'Belum ada bendahara',
                'Pencatatan keuangan dan bukti transaksi bergantung pada bendahara.',
                'panitia',
            );
        }
        if (! in_array('sekretaris', $positions, true)) {
            $signals[] = $this->signal(
                'committee_gap_sekretaris',
                'info',
                'Belum ada sekretaris',
                'Dokumen event dan bagan turnamen dikelola sekretaris.',
                'panitia',
            );
        }

        return $signals;
    }

    private function noRisks(Collection $risks, array $ctx): array
    {
        if ($risks->isNotEmpty() || $ctx['over']) {
            return [];
        }
        if (! $ctx['running'] && $ctx['days'] > (int) config('risk.horizon_days')) {
            return [];
        }

        return [$this->signal(
            'no_risks',
            'warn',
            'Event ini belum punya catatan risiko',
            'Tambahkan risiko secara manual, atau minta usulan awal lewat Analisis AI.',
            'risiko',
        )];
    }

    private function staleOpen(Collection $active): array
    {
        $cut = now()->subDays((int) config('risk.stale_days'));
        $stale = $active
            ->where('status', 'terbuka')
            ->filter(fn (Risk $risk) => $risk->updated_at && $risk->updated_at->lt($cut))
            ->values();

        if ($stale->isEmpty()) {
            return [];
        }

        return [$this->signal(
            'stale_open',
            'info',
            "{$stale->count()} risiko Terbuka tidak diperbarui lebih dari ".config('risk.stale_days').' hari',
            'Tinjau ulang, mitigasi atau tutup bila sudah tidak relevan: '.$this->titles($stale).'.',
            'risiko',
            $stale->pluck('risk_id')->all(),
        )];
    }

    private function tournamentGap(Event $event, Collection $active, array $ctx): array
    {
        if ($ctx['over'] || ! Tournament::query()->where('event_id', $event->event_id)->exists()) {
            return [];
        }
        if ($this->mentions($active, config('risk.keywords.schedule'))) {
            return [];
        }

        return [$this->signal(
            'tournament_gap',
            'info',
            'Event punya turnamen, tetapi belum ada risiko tentang jadwal atau peserta',
            'Pertimbangkan risiko seperti tim mundur, jadwal molor, atau kekurangan wasit. Pencocokan ini berdasarkan kata pada judul dan kategori risiko.',
            'risiko',
        )];
    }

    private function sponsorGap(Event $event, array $ctx): array
    {
        if ($ctx['over'] || $ctx['days'] < 0 || $ctx['days'] > (int) config('risk.horizon_days')) {
            return [];
        }

        $budget = (float) $this->finance->summary($event)['budget_total'];
        if ($budget <= 0) {
            return [];
        }

        $deal = (float) Sponsorship::query()
            ->where('event_id', $event->event_id)
            ->where('status', Sponsorship::STATUS_DEAL)
            ->sum('value');
        $pct = round($deal / $budget * 100, 1);

        if ($pct >= (int) config('risk.sponsor_min_pct')) {
            return [];
        }

        return [$this->signal(
            'sponsor_gap',
            'info',
            'Nilai sponsor Deal baru '.str_replace('.', ',', (string) $pct).'% dari anggaran',
            'Pastikan sumber dana lain sudah jelas, atau catat risiko kekurangan dana.',
            'sponsorship',
        )];
    }

    private function closing(Collection $active, Event $event): array
    {
        if (! in_array($event->status, ['selesai', 'dibatalkan'], true) || $active->isEmpty()) {
            return [];
        }

        return [$this->signal(
            'closing',
            'info',
            "Event sudah {$event->status}, {$active->count()} risiko belum ditutup",
            'Tutup risiko yang sudah tidak relevan agar matriks tetap bersih.',
            'risiko',
            $active->pluck('risk_id')->all(),
        )];
    }

    // ---------------------------------------------------------------- pembantu

    private function signal(string $key, string $severity, string $title, string $detail, string $tab, array $riskIds = []): array
    {
        return ['key' => $key, 'severity' => $severity, 'title' => $title, 'detail' => $detail, 'tab' => $tab, 'risk_ids' => $riskIds];
    }

    private function daysToStart(Event $event): int
    {
        return (int) now()->startOfDay()->diffInDays($event->start_date->copy()->startOfDay(), false);
    }

    private function daysText(int $days): string
    {
        return $days === 0 ? 'hari ini' : ($days === 1 ? 'besok' : "{$days} hari lagi");
    }

    /** Tiga judul pertama, dengan jumlah sisanya. */
    private function titles(Collection $risks): string
    {
        $names = $risks->take(3)->map(fn (Risk $risk) => "\"{$risk->title}\"")->implode(', ');
        $more = $risks->count() - 3;

        return $more > 0 ? "{$names} dan {$more} lainnya" : $names;
    }

    /** Apakah ada risiko aktif yang judul atau kategorinya diawali salah satu kata kunci. */
    private function mentions(Collection $risks, array $words): bool
    {
        foreach ($risks as $risk) {
            $text = mb_strtolower($risk->title.' '.$risk->category);
            foreach ($words as $word) {
                if (preg_match('/(?<![\p{L}])'.preg_quote($word, '/').'/u', $text) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}