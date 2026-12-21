<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\Event;
use App\Models\Transaction;

class EventFinance
{
    /** Total pengeluaran yang sudah disetujui per kategori: ['Konsumsi' => '3200000.00', ...]. */
    public function approvedExpenseByCategory(Event $event): array
    {
        return Transaction::query()
            ->where('event_id', $event->event_id)
            ->where('type', Transaction::TYPE_PENGELUARAN)
            ->where('status', Transaction::STATUS_DISETUJUI)
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->map(fn ($total) => $this->money($total))
            ->all();
    }

    /** Ringkasan keuangan event. Hanya transaksi berstatus disetujui yang dihitung. */
    public function summary(Event $event): array
    {
        $approved = Transaction::query()
            ->where('event_id', $event->event_id)
            ->where('status', Transaction::STATUS_DISETUJUI);

        $income = $this->money((clone $approved)->where('type', Transaction::TYPE_PEMASUKAN)->sum('amount'));
        $expense = $this->money((clone $approved)->where('type', Transaction::TYPE_PENGELUARAN)->sum('amount'));
        $budgetTotal = $this->money(Budget::where('event_id', $event->event_id)->sum('planned_amount'));

        $pending = Transaction::query()
            ->where('event_id', $event->event_id)
            ->where('status', Transaction::STATUS_MENUNGGU);

        return [
            'income_total' => $income,
            'expense_total' => $expense,
            'balance' => bcsub($income, $expense, 2),
            'budget_total' => $budgetTotal,
            // Persentase pengeluaran terhadap total anggaran; kosong bila belum ada anggaran
            'realization_pct' => (float) $budgetTotal > 0 ? round((float) $expense / (float) $budgetTotal * 100, 1) : null,
            // Menunggu persetujuan: belum dihitung di angka di atas
            'pending' => [
                'count' => (clone $pending)->count(),
                'income_total' => $this->money((clone $pending)->where('type', Transaction::TYPE_PEMASUKAN)->sum('amount')),
                'expense_total' => $this->money((clone $pending)->where('type', Transaction::TYPE_PENGELUARAN)->sum('amount')),
            ],
        ];
    }

    public function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}