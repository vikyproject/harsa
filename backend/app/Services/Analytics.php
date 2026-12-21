<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\GameMatch;
use App\Models\Risk;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

class Analytics
{
    public function __construct(private EventFinance $finance) {}

    // ---------------------------------------------------------------- cakupan

    /** Id event (yang belum dihapus) dalam cakupan pengguna: Admin semua, lainnya yang diikuti. */
    public function eventIds(User $user, ?int $year = null): array
    {
        return Event::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereHas(
                'committeeMembers',
                fn ($member) => $member->where('user_id', $user->user_id),
            ))
            ->when($year, fn ($query) => $query->whereYear('start_date', $year))
            ->pluck('event_id')
            ->all();
    }

    // ---------------------------------------------------------------- Dashboard

    public function dashboard(User $user): array
    {
        $ids = $this->eventIds($user);

        return [
            'scope' => $user->isAdmin() ? 'semua' : 'diikuti',
            'events' => [...$this->eventCounts($ids), 'running' => $this->runningEvents($ids, $user)],
            'upcoming' => $this->upcoming($ids),
            'finance' => [...$this->financeTotals($ids), 'monthly' => $this->monthly($ids, $this->lastMonths(6))],
            'sponsors' => $this->sponsors($ids),
            'risks' => $this->risks($ids),
            'live_matches' => $this->liveMatches($ids),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    // ---------------------------------------------------------------- Analytics lintas event

    public function overview(User $user, ?int $year): array
    {
        $allIds = $this->eventIds($user);
        $ids = $year ? $this->eventIds($user, $year) : $allIds;

        return [
            'scope' => $user->isAdmin() ? 'semua' : 'diikuti',
            'year' => $year,
            'years' => $this->years($allIds),
            'events' => $this->eventCounts($ids),
            'finance' => [
                ...$this->financeTotals($ids),
                'monthly' => $this->monthly($ids, $year ? $this->yearMonths($year) : $this->lastMonths(12)),
                'by_event' => $this->financeByEvent($ids),
            ],
            'sponsors' => $this->sponsors($ids),
            'risks' => $this->risks($ids),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    // ---------------------------------------------------------------- Analytics satu event

    public function event(Event $event): array
    {
        $ids = [$event->event_id];
        $spent = $this->finance->approvedExpenseByCategory($event);

        $byCategory = $event->budgets()->orderBy('budget_id')->get()->map(function (Budget $budget) use ($spent) {
            $planned = $budget->planned_amount;
            $used = $spent[$budget->category] ?? '0.00';

            return [
                'category' => $budget->category,
                'planned' => $planned,
                'spent' => $used,
                'remaining' => bcsub($planned, $used, 2),
                'percent' => (float) $planned > 0 ? round((float) $used / (float) $planned * 100, 1) : null,
            ];
        })->values()->all();

        return [
            'event' => [
                'event_id' => $event->event_id,
                'name' => $event->name,
                'status' => $event->status,
                'location' => $event->location,
                'start_date' => $event->start_date->format('Y-m-d'),
                'end_date' => $event->end_date->format('Y-m-d'),
            ],
            'finance' => [
                'summary' => $this->finance->summary($event),
                'by_category' => $byCategory,
                'trend' => $this->weeklyTrend($event),
            ],
            'sponsors' => $this->sponsors($ids),
            'risks' => $this->risks($ids),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    // ---------------------------------------------------------------- event

    private function eventCounts(array $ids): array
    {
        $counts = Event::query()
            ->whereIn('event_id', $ids)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusCounts = [];
        foreach (Event::STATUSES as $status) {
            $statusCounts[$status] = (int) ($counts[$status] ?? 0);
        }

        return ['total' => count($ids), 'status_counts' => $statusCounts];
    }

    private function runningEvents(array $ids, User $user): array
    {
        $positions = CommitteeMember::query()
            ->where('user_id', $user->user_id)
            ->whereIn('event_id', $ids)
            ->pluck('position', 'event_id');

        return Event::query()
            ->whereIn('event_id', $ids)
            ->where('status', Event::STATUS_BERJALAN)
            ->withCount('committeeMembers')
            ->with('ketua.user:user_id,name')
            ->orderBy('start_date')
            ->orderBy('event_id')
            ->limit(5)
            ->get()
            ->map(fn (Event $event) => [
                'event_id' => $event->event_id,
                'name' => $event->name,
                'location' => $event->location,
                'start_date' => $event->start_date->format('Y-m-d'),
                'end_date' => $event->end_date->format('Y-m-d'),
                'committee_count' => (int) $event->committee_members_count,
                'ketua' => $event->ketua?->user?->name,
                'my_position' => $positions[$event->event_id] ?? null,
            ])
            ->all();
    }

    private function years(array $ids): array
    {
        return Event::query()
            ->whereIn('event_id', $ids)
            ->selectRaw('YEAR(start_date) as y')
            ->distinct()
            ->orderByDesc('y')
            ->pluck('y')
            ->map(fn ($year) => (int) $year)
            ->all();
    }

    // ---------------------------------------------------------------- jadwal dan pertandingan

    /** Event yang akan mulai dan pertandingan yang sudah dijadwalkan, diurutkan menurut waktu. */
    private function upcoming(array $ids, int $limit = 8): array
    {
        $today = now()->startOfDay();

        $events = Event::query()
            ->whereIn('event_id', $ids)
            ->whereIn('status', [Event::STATUS_DRAFT, Event::STATUS_BERJALAN])
            ->whereBetween('start_date', [$today->format('Y-m-d'), $today->copy()->addDays(30)->format('Y-m-d')])
            ->get(['event_id', 'name', 'start_date', 'location'])
            ->map(fn (Event $event) => [
                'kind' => 'event',
                'at' => $event->start_date->format('Y-m-d'),
                'sort' => $event->start_date->format('Y-m-d').' 00:00',
                'title' => $event->name,
                'subtitle' => $event->location,
                'event_id' => $event->event_id,
                'match_id' => null,
            ]);

        $matches = GameMatch::query()
            ->join('tournaments', 'tournaments.tournament_id', '=', 'matches.tournament_id')
            ->join('events', 'events.event_id', '=', 'tournaments.event_id')
            ->whereNull('events.deleted_at')
            ->whereIn('tournaments.event_id', $ids)
            ->where('matches.status', GameMatch::STATUS_MENUNGGU)
            ->where('matches.is_bye', false)
            ->whereBetween('matches.scheduled_at', [now(), now()->addDays(14)])
            ->orderBy('matches.scheduled_at')
            ->limit($limit)
            ->select('matches.*', 'tournaments.name as tournament_name', 'tournaments.event_id as ev_id', 'events.name as event_name')
            ->with(['teamA:team_id,name', 'teamB:team_id,name'])
            ->get()
            ->map(fn ($match) => [
                'kind' => 'pertandingan',
                'at' => $match->scheduled_at->format('Y-m-d\TH:i'),
                'sort' => $match->scheduled_at->format('Y-m-d H:i'),
                'title' => $match->teamA && $match->teamB
                    ? $match->teamA->name.' vs '.$match->teamB->name
                    : 'Pertandingan '.$match->position,
                'subtitle' => $match->tournament_name.' · '.$match->event_name,
                'event_id' => (int) $match->ev_id,
                'match_id' => $match->match_id,
            ]);

        return $events->concat($matches)
            ->sortBy('sort')
            ->take($limit)
            ->map(fn (array $item) => Arr::except($item, 'sort'))
            ->values()
            ->all();
    }

    private function liveMatches(array $ids, int $limit = 6): array
    {
        $matches = GameMatch::query()
            ->join('tournaments', 'tournaments.tournament_id', '=', 'matches.tournament_id')
            ->join('events', 'events.event_id', '=', 'tournaments.event_id')
            ->whereNull('events.deleted_at')
            ->whereIn('tournaments.event_id', $ids)
            ->where('matches.status', GameMatch::STATUS_BERLANGSUNG)
            ->orderByDesc('matches.updated_at')
            ->limit($limit)
            ->select('matches.*', 'tournaments.name as tournament_name', 'tournaments.game as game', 'tournaments.event_id as ev_id', 'events.name as event_name')
            ->with(['teamA:team_id,name', 'teamB:team_id,name'])
            ->get();

        if ($matches->isEmpty()) {
            return [];
        }

        $totalRounds = GameMatch::query()
            ->whereIn('tournament_id', $matches->pluck('tournament_id')->unique()->all())
            ->groupBy('tournament_id')
            ->selectRaw('tournament_id, MAX(round) as total')
            ->pluck('total', 'tournament_id');

        return $matches->map(fn ($match) => [
            'match_id' => $match->match_id,
            'tournament_id' => $match->tournament_id,
            'tournament' => $match->tournament_name,
            'game' => $match->game,
            'event' => ['event_id' => (int) $match->ev_id, 'name' => $match->event_name],
            'round_name' => $this->roundName((int) $match->round, (int) ($totalRounds[$match->tournament_id] ?? $match->round)),
            'team_a' => $match->teamA?->name,
            'team_b' => $match->teamB?->name,
            'score_a' => $match->score_a,
            'score_b' => $match->score_b,
            'scheduled_at' => $match->scheduled_at?->format('Y-m-d\TH:i'),
        ])->values()->all();
    }

    private function roundName(int $round, int $totalRounds): string
    {
        $fromEnd = $totalRounds - $round;

        return match ($fromEnd) {
            0 => 'Final',
            1 => 'Semifinal',
            2 => 'Perempat final',
            default => (2 ** ($fromEnd + 1)).' Besar',
        };
    }

    // ---------------------------------------------------------------- keuangan

    /** Total keuangan seluruh event dalam cakupan. Hanya transaksi disetujui yang dihitung. */
    private function financeTotals(array $ids): array
    {
        $approved = Transaction::query()->whereIn('event_id', $ids)->where('status', Transaction::STATUS_DISETUJUI);

        $income = $this->finance->money((clone $approved)->where('type', Transaction::TYPE_PEMASUKAN)->sum('amount'));
        $expense = $this->finance->money((clone $approved)->where('type', Transaction::TYPE_PENGELUARAN)->sum('amount'));
        $budget = $this->finance->money(Budget::query()->whereIn('event_id', $ids)->sum('planned_amount'));
        $pending = Transaction::query()->whereIn('event_id', $ids)->where('status', Transaction::STATUS_MENUNGGU)->count();

        return [
            'income_total' => $income,
            'expense_total' => $expense,
            'balance' => bcsub($income, $expense, 2),
            'budget_total' => $budget,
            'realization_pct' => (float) $budget > 0 ? round((float) $expense / (float) $budget * 100, 1) : null,
            'pending_count' => $pending,
        ];
    }

    /** @return string[] bulan 'Y-m' dari yang terlama ke bulan ini */
    private function lastMonths(int $count): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($count - 1);

        return array_map(fn (int $i) => $start->addMonths($i)->format('Y-m'), range(0, $count - 1));
    }

    /** @return string[] */
    private function yearMonths(int $year): array
    {
        return array_map(fn (int $month) => sprintf('%d-%02d', $year, $month), range(1, 12));
    }

    /** Pemasukan dan pengeluaran (disetujui) per bulan; bulan tanpa transaksi tetap muncul dengan nol. */
    private function monthly(array $ids, array $months): array
    {
        $from = $months[0].'-01';
        $to = CarbonImmutable::parse(end($months).'-01')->endOfMonth()->format('Y-m-d');

        $rows = Transaction::query()
            ->whereIn('event_id', $ids)
            ->where('status', Transaction::STATUS_DISETUJUI)
            ->whereBetween('transaction_date', [$from, $to])
            ->selectRaw("DATE_FORMAT(transaction_date, '%Y-%m') as ym, type, SUM(amount) as total")
            ->groupByRaw("DATE_FORMAT(transaction_date, '%Y-%m'), type")
            ->get();

        $map = [];
        foreach ($rows as $row) {
            $map[$row->ym][$row->type] = $row->total;
        }

        return array_map(fn (string $month) => [
            'month' => $month,
            'income' => $this->finance->money($map[$month][Transaction::TYPE_PEMASUKAN] ?? 0),
            'expense' => $this->finance->money($map[$month][Transaction::TYPE_PENGELUARAN] ?? 0),
        ], $months);
    }

    /** Anggaran lawan realisasi per event: sampai 10 event terbaru yang punya angka. */
    private function financeByEvent(array $ids): array
    {
        $planned = Budget::query()
            ->whereIn('event_id', $ids)
            ->groupBy('event_id')
            ->selectRaw('event_id, SUM(planned_amount) as total')
            ->pluck('total', 'event_id');

        $approved = fn (string $type) => Transaction::query()
            ->whereIn('event_id', $ids)
            ->where('status', Transaction::STATUS_DISETUJUI)
            ->where('type', $type)
            ->groupBy('event_id')
            ->selectRaw('event_id, SUM(amount) as total')
            ->pluck('total', 'event_id');

        $spent = $approved(Transaction::TYPE_PENGELUARAN);
        $income = $approved(Transaction::TYPE_PEMASUKAN);

        return Event::query()
            ->whereIn('event_id', $ids)
            ->orderByDesc('start_date')
            ->orderByDesc('event_id')
            ->get(['event_id', 'name', 'start_date', 'status'])
            ->map(function (Event $event) use ($planned, $spent, $income) {
                $budget = $this->finance->money($planned->get($event->event_id, 0));
                $expense = $this->finance->money($spent->get($event->event_id, 0));

                return [
                    'event_id' => $event->event_id,
                    'name' => $event->name,
                    'status' => $event->status,
                    'start_date' => $event->start_date->format('Y-m-d'),
                    'planned' => $budget,
                    'spent' => $expense,
                    'income' => $this->finance->money($income->get($event->event_id, 0)),
                    'percent' => (float) $budget > 0 ? round((float) $expense / (float) $budget * 100, 1) : null,
                ];
            })
            ->filter(fn (array $row) => (float) $row['planned'] > 0 || (float) $row['spent'] > 0 || (float) $row['income'] > 0)
            ->take(10)
            ->values()
            ->all();
    }

    /** Tren mingguan satu event (tiap minggu dimulai hari Senin) beserta saldo kumulatif. */
    private function weeklyTrend(Event $event): array
    {
        $week = 'DATE_SUB(transaction_date, INTERVAL WEEKDAY(transaction_date) DAY)';

        $rows = Transaction::query()
            ->where('event_id', $event->event_id)
            ->where('status', Transaction::STATUS_DISETUJUI)
            ->selectRaw("{$week} as week_start, type, SUM(amount) as total")
            ->groupByRaw("{$week}, type")
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row->week_start][$row->type] = $row->total;
        }

        $keys = array_keys($map);
        sort($keys);

        $series = [];
        $cumulative = '0.00';
        $cursor = CarbonImmutable::parse($keys[0]);
        $last = CarbonImmutable::parse(end($keys));

        // Minggu tanpa transaksi tetap muncul agar garisnya tidak melompat. Dibatasi sekitar tiga tahun.
        while ($cursor <= $last && count($series) < 156) {
            $key = $cursor->format('Y-m-d');
            $income = $this->finance->money($map[$key][Transaction::TYPE_PEMASUKAN] ?? 0);
            $expense = $this->finance->money($map[$key][Transaction::TYPE_PENGELUARAN] ?? 0);
            $cumulative = bcadd($cumulative, bcsub($income, $expense, 2), 2);

            $series[] = ['week_start' => $key, 'income' => $income, 'expense' => $expense, 'cumulative' => $cumulative];
            $cursor = $cursor->addWeek();
        }

        return $series;
    }

    // ---------------------------------------------------------------- sponsor

    private function sponsors(array $ids): array
    {
        $rows = Sponsorship::query()
            ->whereIn('event_id', $ids)
            ->selectRaw('status, COUNT(*) as total, COALESCE(SUM(value), 0) as total_value')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $byStatus = [];
        $total = 0;
        foreach (Sponsorship::STATUSES as $status) {
            $count = (int) ($rows->get($status)?->total ?? 0);
            $byStatus[$status] = ['count' => $count, 'value' => $this->finance->money($rows->get($status)?->total_value ?? 0)];
            $total += $count;
        }

        $deal = $byStatus[Sponsorship::STATUS_DEAL]['count'];
        $rejected = $byStatus[Sponsorship::STATUS_DITOLAK]['count'];

        $top = Sponsorship::query()
            ->whereIn('event_id', $ids)
            ->where('status', Sponsorship::STATUS_DEAL)
            ->selectRaw('sponsor_id, SUM(value) as total_value, COUNT(DISTINCT event_id) as events_count')
            ->groupBy('sponsor_id')
            ->orderByDesc('total_value')
            ->orderBy('sponsor_id')
            ->limit(5)
            ->get();

        $names = Sponsor::query()->whereIn('sponsor_id', $top->pluck('sponsor_id')->all())->pluck('name', 'sponsor_id');

        return [
            'total' => $total,
            'by_status' => $byStatus,
            'deal_value' => $byStatus[Sponsorship::STATUS_DEAL]['value'],
            // Deal dibanding semua kesepakatan
            'conversion_rate' => $total > 0 ? round($deal / $total * 100, 1) : null,
            // Deal dibanding yang sudah diputuskan (Deal dan Ditolak)
            'win_rate' => ($deal + $rejected) > 0 ? round($deal / ($deal + $rejected) * 100, 1) : null,
            'top' => $top->map(fn ($row) => [
                'sponsor_id' => (int) $row->sponsor_id,
                'name' => $names->get($row->sponsor_id, '-'),
                'value' => $this->finance->money($row->total_value),
                'events_count' => (int) $row->events_count,
            ])->values()->all(),
        ];
    }

    // ---------------------------------------------------------------- risiko

    /** Risiko yang belum ditutup menurut tingkat, status (semua), kategori, dan lima teratas. */
    private function risks(array $ids): array
    {
        $active = fn () => Risk::query()->whereIn('event_id', $ids)->where('status', '!=', Risk::STATUS_DITUTUP);

        $levels = $active()->selectRaw(
            'COUNT(*) as total,
             COALESCE(SUM(score >= ?), 0) as tinggi,
             COALESCE(SUM(score >= ? AND score < ?), 0) as sedang,
             COALESCE(SUM(score < ?), 0) as rendah',
            [Risk::HIGH_FROM, Risk::MEDIUM_FROM, Risk::HIGH_FROM, Risk::MEDIUM_FROM],
        )->first();

        $statusRows = Risk::query()->whereIn('event_id', $ids)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $statusCounts = [];
        foreach (Risk::STATUSES as $status) {
            $statusCounts[$status] = (int) ($statusRows[$status] ?? 0);
        }

        $categories = $active()
            ->whereNotNull('category')
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->orderBy('category')
            ->limit(5)
            ->get()
            ->map(fn ($row) => ['category' => $row->category, 'count' => (int) $row->total])
            ->values()
            ->all();

        $top = $active()
            ->with(['event:event_id,name', 'owner:user_id,name'])
            ->orderByDesc('score')
            ->orderByDesc('risk_id')
            ->limit(5)
            ->get()
            ->map(fn (Risk $risk) => [
                'risk_id' => $risk->risk_id,
                'title' => $risk->title,
                'score' => (int) $risk->score,
                'level' => Risk::levelFor((int) $risk->score),
                'status' => $risk->status,
                'event' => $risk->event ? ['event_id' => $risk->event->event_id, 'name' => $risk->event->name] : null,
                'owner' => $risk->owner?->name,
            ])
            ->values()
            ->all();

        return [
            'open_total' => (int) $levels->total,
            'level_counts' => [
                Risk::LEVEL_TINGGI => (int) $levels->tinggi,
                Risk::LEVEL_SEDANG => (int) $levels->sedang,
                Risk::LEVEL_RENDAH => (int) $levels->rendah,
            ],
            'status_counts' => $statusCounts,
            'categories' => $categories,
            'top' => $top,
        ];
    }
}