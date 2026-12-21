<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\CommitteeMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\GameMatch;
use App\Models\Risk;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Daftar "perlu perhatian" milik satu pengguna, dihitung dari data terbaru pada setiap permintaan.
 * Bukan riwayat kejadian: item hilang sendiri begitu urusannya selesai.
 */
class Alerts
{
    private const SEVERITY_ORDER = ['danger' => 0, 'warn' => 1, 'info' => 2];

    private const LIMIT = 20;

    public function __construct(private Analytics $analytics, private DocumentAccess $access) {}

    public function for(User $user): array
    {
        $ids = $this->analytics->eventIds($user);
        $names = Event::query()->whereIn('event_id', $ids)->pluck('name', 'event_id');
        $positions = CommitteeMember::query()
            ->where('user_id', $user->user_id)
            ->whereIn('event_id', $ids)
            ->pluck('position', 'event_id');

        // Event tempat pengguna ini berhak bertindak: Admin di semua event, lainnya menurut jabatannya
        $where = fn (array $allowed) => array_values(array_filter(
            $ids,
            fn ($id) => $user->isAdmin() || in_array($positions->get($id), $allowed, true),
        ));
        $approverIds = $where(CommitteeMember::MANAGER_POSITIONS);
        $financeIds = $where([...CommitteeMember::MANAGER_POSITIONS, CommitteeMember::POSITION_BENDAHARA]);

        $items = [
            ...$this->approvals($approverIds, $user, $names),
            ...$this->rejected($ids, $user, $names),
            ...$this->overBudget($financeIds, $names),
            ...$this->liveMatches($ids, $names),
            ...$this->startingSoon($ids),
            ...$this->ownedRisks($ids, $user),
            ...$this->failedIndexing($user),
        ];

        usort($items, fn ($a, $b) => [self::SEVERITY_ORDER[$a['severity']], $a['title']] <=> [self::SEVERITY_ORDER[$b['severity']], $b['title']]);

        return [
            'items' => array_slice($items, 0, self::LIMIT),
            'total' => count($items),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    // ---------------------------------------------------------------- keuangan

    private function approvals(array $ids, User $user, Collection $names): array
    {
        if ($ids === []) {
            return [];
        }

        return Transaction::query()
            ->whereIn('event_id', $ids)
            ->where('status', Transaction::STATUS_MENUNGGU)
            ->where('recorded_by', '!=', $user->user_id)
            ->groupBy('event_id')
            ->selectRaw('event_id, COUNT(*) as total, MAX(created_at) as latest')
            ->get()
            ->map(fn ($row) => [
                'key' => "approval:{$row->event_id}",
                'type' => 'approval',
                'severity' => 'warn',
                'title' => "{$row->total} transaksi menunggu persetujuanmu",
                'detail' => 'Periksa lalu setujui atau tolak di tab Financial.',
                'event' => $this->eventRef($row->event_id, $names),
                'count' => (int) $row->total,
                'link' => $this->link('event-financial', ['id' => (int) $row->event_id]),
                'signature' => $row->total.':'.$row->latest,
            ])
            ->all();
    }

    private function rejected(array $ids, User $user, Collection $names): array
    {
        if ($ids === []) {
            return [];
        }

        return Transaction::query()
            ->whereIn('event_id', $ids)
            ->where('recorded_by', $user->user_id)
            ->where('status', Transaction::STATUS_DITOLAK)
            ->groupBy('event_id')
            ->selectRaw('event_id, COUNT(*) as total, MAX(updated_at) as latest')
            ->get()
            ->map(fn ($row) => [
                'key' => "rejected:{$row->event_id}",
                'type' => 'rejected',
                'severity' => 'warn',
                'title' => "{$row->total} transaksimu ditolak",
                'detail' => 'Perbaiki lalu ajukan ulang di tab Financial.',
                'event' => $this->eventRef($row->event_id, $names),
                'count' => (int) $row->total,
                'link' => $this->link('event-financial', ['id' => (int) $row->event_id]),
                'signature' => $row->total.':'.$row->latest,
            ])
            ->all();
    }

    private function overBudget(array $ids, Collection $names): array
    {
        if ($ids === []) {
            return [];
        }

        $planned = Budget::query()
            ->whereIn('event_id', $ids)
            ->groupBy('event_id')
            ->selectRaw('event_id, SUM(planned_amount) as total')
            ->pluck('total', 'event_id');

        $spent = Transaction::query()
            ->whereIn('event_id', $ids)
            ->where('status', Transaction::STATUS_DISETUJUI)
            ->where('type', Transaction::TYPE_PENGELUARAN)
            ->groupBy('event_id')
            ->selectRaw('event_id, SUM(amount) as total')
            ->pluck('total', 'event_id');

        $items = [];
        foreach ($planned as $eventId => $plan) {
            $used = (float) $spent->get($eventId, 0);
            if ((float) $plan <= 0 || $used <= (float) $plan) {
                continue;
            }

            $items[] = [
                'key' => "overbudget:{$eventId}",
                'type' => 'overbudget',
                'severity' => 'danger',
                'title' => 'Pengeluaran melebihi anggaran',
                'detail' => 'Terpakai '.$this->rupiah($used).' dari anggaran '.$this->rupiah($plan).'.',
                'event' => $this->eventRef($eventId, $names),
                'count' => 1,
                'link' => $this->link('event-financial', ['id' => (int) $eventId]),
                'signature' => number_format($used, 2, '.', ''),
            ];
        }

        return $items;
    }

    // ---------------------------------------------------------------- pertandingan dan jadwal

    private function liveMatches(array $ids, Collection $names): array
    {
        if ($ids === []) {
            return [];
        }

        return GameMatch::query()
            ->join('tournaments', 'tournaments.tournament_id', '=', 'matches.tournament_id')
            ->whereIn('tournaments.event_id', $ids)
            ->where('matches.status', GameMatch::STATUS_BERLANGSUNG)
            ->groupBy('tournaments.event_id')
            ->selectRaw('tournaments.event_id as event_id, COUNT(*) as total, MAX(matches.updated_at) as latest')
            ->get()
            ->map(fn ($row) => [
                'key' => "live:{$row->event_id}",
                'type' => 'live',
                'severity' => 'info',
                'title' => "{$row->total} pertandingan sedang LIVE",
                'detail' => 'Buka bagan untuk melihat skor.',
                'event' => $this->eventRef($row->event_id, $names),
                'count' => (int) $row->total,
                'link' => $this->link('event-tournament', ['id' => (int) $row->event_id]),
                'signature' => $row->total.':'.$row->latest,
            ])
            ->all();
    }

    private function startingSoon(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $today = now()->startOfDay();

        return Event::query()
            ->whereIn('event_id', $ids)
            ->whereIn('status', [Event::STATUS_DRAFT, Event::STATUS_BERJALAN])
            ->whereBetween('start_date', [$today->format('Y-m-d'), $today->copy()->addDays(3)->format('Y-m-d')])
            ->orderBy('start_date')
            ->get(['event_id', 'name', 'start_date'])
            ->map(function (Event $event) use ($today) {
                $days = (int) round(abs($today->diffInDays($event->start_date->copy()->startOfDay())));
                $when = $days === 0 ? 'hari ini' : ($days === 1 ? 'besok' : "{$days} hari lagi");

                return [
                    'key' => "soon:{$event->event_id}",
                    'type' => 'soon',
                    'severity' => 'info',
                    'title' => "{$event->name} dimulai {$when}",
                    'detail' => 'Pastikan panitia, anggaran, dan jadwal sudah siap.',
                    'event' => ['event_id' => $event->event_id, 'name' => $event->name],
                    'count' => 1,
                    'link' => $this->link('event-detail', ['id' => $event->event_id]),
                    'signature' => $event->event_id.':'.$event->start_date->format('Y-m-d'),
                ];
            })
            ->all();
    }

    // ---------------------------------------------------------------- risiko dan dokumen

    /** Risiko tinggi yang belum ditutup dan penanggung jawabnya adalah pengguna ini. */
    private function ownedRisks(array $ids, User $user): array
    {
        if ($ids === []) {
            return [];
        }

        return Risk::query()
            ->whereIn('event_id', $ids)
            ->where('owner_id', $user->user_id)
            ->where('status', '!=', Risk::STATUS_DITUTUP)
            ->where('score', '>=', Risk::HIGH_FROM)
            ->with('event:event_id,name')
            ->orderByDesc('score')
            ->limit(5)
            ->get()
            ->map(fn (Risk $risk) => [
                'key' => "risk:{$risk->risk_id}",
                'type' => 'risk',
                'severity' => 'danger',
                'title' => 'Risiko tinggi menjadi tanggung jawabmu',
                'detail' => "{$risk->title} (skor {$risk->score})",
                'event' => $risk->event ? ['event_id' => $risk->event->event_id, 'name' => $risk->event->name] : null,
                'count' => 1,
                'link' => $this->link('event-risiko', ['id' => (int) $risk->event_id]),
                'signature' => "{$risk->risk_id}:{$risk->score}:{$risk->status}",
            ])
            ->all();
    }

    private function failedIndexing(User $user): array
    {
        // Hanya yang boleh mengelola dokumen (Admin dan sekretaris)
        if (! $this->access->canCreate($user, null)) {
            return [];
        }

        $count = $this->access->restrict(Document::query(), $user)
            ->where('documents.is_confidential', false)
            ->where('documents.index_status', Document::INDEX_GAGAL)
            ->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'key' => 'index-failed',
            'type' => 'index-failed',
            'severity' => 'warn',
            'title' => "{$count} dokumen gagal diindeks AI",
            'detail' => 'Buka menu Dokumen, lihat alasannya, lalu klik Coba lagi.',
            'event' => null,
            'count' => $count,
            'link' => $this->link('dokumen', [], ['index_status' => 'gagal']),
            'signature' => (string) $count,
        ]];
    }

    // ---------------------------------------------------------------- pembantu

    private function eventRef(int|string $eventId, Collection $names): array
    {
        return ['event_id' => (int) $eventId, 'name' => $names->get($eventId, '-')];
    }

    private function link(string $name, array $params = [], array $query = []): array
    {
        return ['name' => $name, 'params' => (object) $params, 'query' => (object) $query];
    }

    private function rupiah(float|string $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }
}