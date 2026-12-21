<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Services\Activity\ActivityRecorder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActivityLogController extends Controller
{
    private const EXPORT_LIMIT = 5000;

    /** Daftar catatan dengan filter. Hanya Admin. */
    public function index(Request $request): JsonResponse
    {
        $this->admin($request);
        $request->validate($this->rules(), $this->messages());

        $paginator = $this->filtered($request)->paginate((int) $request->input('per_page', 25));

        return ActivityLogResource::collection($paginator)
            ->additional(['summary' => $this->summary()])
            ->response();
    }

    /** Pilihan untuk filter: kategori, aksi, dan pengguna yang pernah tercatat. */
    public function filters(Request $request): JsonResponse
    {
        $this->admin($request);

        $actors = ActivityLog::query()
            ->whereNotNull('actor_id')
            ->selectRaw('actor_id, MAX(actor_name) as name')
            ->groupBy('actor_id')
            ->orderBy('name')
            ->limit(200)
            ->get()
            ->map(fn ($row) => ['user_id' => (int) $row->actor_id, 'name' => $row->name])
            ->all();

        $options = fn (array $map) => array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys($map), array_values($map));

        return response()->json(['data' => [
            'categories' => $options(config('activity.categories')),
            'actions' => $options(config('activity.actions')),
            'actors' => $actors,
        ]]);
    }

    /** Ekspor CSV (sampai 5.000 baris), dengan filter yang sama. Ekspor itu sendiri juga dicatat. */
    public function export(Request $request, ActivityRecorder $recorder): StreamedResponse
    {
        $this->admin($request);
        $request->validate($this->rules(), $this->messages());

        $recorder->record([
            'action' => 'export',
            'category' => 'keamanan',
            'description' => 'mengekspor log aktivitas ke CSV',
        ]);

        $query = $this->filtered($request)->limit(self::EXPORT_LIMIT);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // agar Excel membaca UTF-8 dengan benar
            fputcsv($out, ['Waktu', 'Pengguna', 'Peran', 'Aksi', 'Kategori', 'Event', 'Objek', 'Deskripsi', 'Alamat IP']);

            foreach ($query->cursor() as $log) {
                fputcsv($out, array_map($this->cell(...), [
                    $log->created_at?->format('Y-m-d H:i:s'),
                    $log->actor_name ?? 'Sistem',
                    $log->actor_role,
                    config("activity.actions.{$log->action}", $log->action),
                    config("activity.categories.{$log->category}", $log->category),
                    $log->event_name,
                    $log->subject_label,
                    $log->description,
                    $log->ip_address,
                ]));
            }
            fclose($out);
        }, 'log-aktivitas-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---------------------------------------------------------------- pembantu

    private function admin(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Hanya Admin yang dapat melihat log aktivitas.');
    }

    private function filtered(Request $request): Builder
    {
        $like = $request->filled('q') ? '%'.addcslashes(trim((string) $request->input('q')), '\\%_').'%' : null;

        return ActivityLog::query()
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->input('category')))
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            ->when($request->filled('actor_id'), fn ($q) => $q->where('actor_id', (int) $request->input('actor_id')))
            ->when($request->filled('event_id'), fn ($q) => $q->where('event_id', (int) $request->input('event_id')))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', Carbon::parse($request->input('from'))->startOfDay()))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', Carbon::parse($request->input('to'))->endOfDay()))
            ->when($like, fn ($q) => $q->where(fn ($w) => $w
                ->where('description', 'like', $like)
                ->orWhere('actor_name', 'like', $like)
                ->orWhere('subject_label', 'like', $like)
                ->orWhere('event_name', 'like', $like)))
            ->orderByDesc('created_at')
            ->orderByDesc('activity_log_id');
    }

    private function summary(): array
    {
        $oldest = ActivityLog::query()->min('created_at');

        return [
            'total' => ActivityLog::query()->count(),
            'today' => ActivityLog::query()->where('created_at', '>=', now()->startOfDay())->count(),
            'active_users_7d' => (int) ActivityLog::query()
                ->whereNotNull('actor_id')
                ->where('created_at', '>=', now()->subDays(7))
                ->distinct()
                ->count('actor_id'),
            'failed_logins_24h' => ActivityLog::query()->where('action', 'login_failed')->where('created_at', '>=', now()->subDay())->count(),
            'oldest' => $oldest ? Carbon::parse($oldest)->toIso8601String() : null,
            'retention_days' => (int) config('activity.retention_days'),
        ];
    }

    private function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(config('activity.categories')))],
            'action' => ['nullable', Rule::in(array_keys(config('activity.actions')))],
            'actor_id' => ['nullable', 'integer'],
            'event_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    private function messages(): array
    {
        return [
            'q.max' => 'Kata kunci maksimal 100 karakter.',
            'category.in' => 'Kategori tidak dikenal.',
            'action.in' => 'Aksi tidak dikenal.',
            'actor_id.integer' => 'Pengguna tidak valid.',
            'event_id.integer' => 'Event tidak valid.',
            'from.date_format' => 'Tanggal awal harus berformat YYYY-MM-DD.',
            'to.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'to.after_or_equal' => 'Tanggal akhir tidak boleh sebelum tanggal awal.',
            'per_page.between' => 'Jumlah per halaman harus antara 1 dan 100.',
        ];
    }

    /** Sel yang diawali rumus dibuat aman agar tidak dijalankan saat CSV dibuka di Excel. */
    private function cell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}