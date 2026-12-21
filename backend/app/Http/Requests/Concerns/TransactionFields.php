<?php

namespace App\Http\Requests\Concerns;

use App\Models\Event;
use App\Models\Sponsorship;
use App\Models\Transaction;
use Illuminate\Validation\Rule;

trait TransactionFields
{
    protected function fieldRules(Event $event): array
    {
        $isExpense = $this->input('type') === Transaction::TYPE_PENGELUARAN;

        return [
            'type' => ['required', Rule::in(Transaction::TYPES)],
            'category' => array_filter([
                'required',
                'string',
                'max:100',
                // Pengeluaran wajib memakai kategori anggaran event ini
                $isExpense ? Rule::exists('budgets', 'category')->where('event_id', $event->event_id) : null,
            ]),
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sponsorship_id' => [
                'nullable',
                'integer',
                'prohibited_unless:type,'.Transaction::TYPE_PEMASUKAN,
                Rule::exists('sponsorships', 'sponsorship_id')
                    ->where('event_id', $event->event_id)
                    ->where('status', Sponsorship::STATUS_DEAL),
            ],
        ];
    }

    protected function fieldMessages(): array
    {
        return [
            'type.required' => 'Jenis transaksi wajib dipilih.',
            'type.in' => 'Jenis transaksi tidak dikenal.',
            'category.required' => 'Kategori wajib diisi.',
            'category.max' => 'Kategori maksimal 100 karakter.',
            'category.exists' => 'Kategori pengeluaran harus salah satu kategori anggaran event ini.',
            'amount.required' => 'Jumlah wajib diisi.',
            'amount.numeric' => 'Jumlah harus berupa angka.',
            'amount.gt' => 'Jumlah harus lebih dari nol.',
            'amount.max' => 'Jumlah terlalu besar.',
            'transaction_date.required' => 'Tanggal transaksi wajib diisi.',
            'transaction_date.date_format' => 'Format tanggal harus YYYY-MM-DD.',
            'description.max' => 'Keterangan maksimal 1000 karakter.',
            'sponsorship_id.prohibited_unless' => 'Tautan sponsor hanya untuk pemasukan.',
            'sponsorship_id.exists' => 'Kesepakatan sponsor harus berstatus Deal di event ini.',
        ];
    }
}