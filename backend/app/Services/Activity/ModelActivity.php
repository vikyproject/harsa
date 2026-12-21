<?php

namespace App\Services\Activity;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

class ModelActivity
{
    /** Jumlah kolom maksimal yang dirinci pada satu catatan. */
    private const MAX_FIELDS = 15;

    public function __construct(private ActivityRecorder $recorder, private ActivityDescriber $describer) {}

    public function handle(string $event, Model $model): void
    {
        if (! config('activity.enabled')) {
            return;
        }

        try {
            $diff = $this->diff($event, $model);

            // Hanya kolom yang diabaikan (misalnya status indeks) yang berubah: bukan aktivitas pengguna
            if ($event === 'updated' && $diff === []) {
                return;
            }

            $entry = $this->describer->describe($event, $model, $diff);
            if ($entry === null) {
                return;
            }

            $this->recorder->record($entry + ['diff' => $this->present($diff)]);
        } catch (Throwable $e) {
            report($e); // tidak boleh menggagalkan aksi yang sedang berjalan
        }
    }

    /** @return array<string, array{old: mixed, new: mixed}> nilai mentah */
    private function diff(string $event, Model $model): array
    {
        $ignore = config('activity.ignore');
        $diff = [];

        if ($event === 'updated') {
            foreach ($model->getChanges() as $key => $new) {
                if (! in_array($key, $ignore, true)) {
                    $diff[$key] = ['old' => $model->getRawOriginal($key), 'new' => $new];
                }
            }

            return $diff;
        }

        // Dibuat atau dihapus: nilai pada saat itu (yang kosong dilewati)
        foreach ($model->getAttributes() as $key => $value) {
            if ($value === null || in_array($key, $ignore, true) || $key === $model->getKeyName()) {
                continue;
            }
            $diff[$key] = $event === 'deleted' ? ['old' => $value, 'new' => null] : ['old' => null, 'new' => $value];
        }

        return $diff;
    }

    /** Rincian yang disimpan: diberi nama, data sensitif disamarkan, nilai panjang dipotong. */
    private function present(array $diff): array
    {
        $out = [];
        foreach (array_slice($diff, 0, self::MAX_FIELDS, true) as $key => $pair) {
            $out[$key] = [
                'label' => $this->describer->label($key),
                'old' => $this->value($key, $pair['old']),
                'new' => $this->value($key, $pair['new']),
            ];
        }

        return $out;
    }

    private function value(string $key, mixed $value): mixed
    {
        if (in_array($key, config('activity.redact'), true)) {
            return $value === null ? null : '(diubah)';
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i');
        }
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return Str::limit((string) $value, 200);
    }
}