<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LinkTransactionProofRequest;
use App\Http\Requests\StoreTransactionProofRequest;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Http\Resources\TransactionLogResource;
use App\Http\Resources\TransactionResource;
use App\Models\Document;
use App\Models\Event;
use App\Models\Transaction;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\DocumentStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class TransactionController extends Controller
{
    private const PROOF_CATEGORY = 'Bukti transaksi';

    public function __construct(private DocumentAccess $access, private DocumentStorage $storage) {}

    /**
     * Parameter: type, status, category, from, to (YYYY-MM-DD), q (keterangan atau kategori), per_page.
     * Urutan: tanggal terbaru dulu.
     */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        $user = $request->user();
        $abilities = $this->abilities($event, $user);
        $perPage = max(1, min($request->integer('per_page', 10), 100));

        $transactions = $event->transactions()
            ->with($this->relations())
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->input('type')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->input('category')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('transaction_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('transaction_date', '<=', $request->input('to')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->input('q').'%';
                $query->where(fn ($w) => $w->where('description', 'like', $term)->orWhere('category', 'like', $term));
            })
            ->orderByDesc('transaction_date')
            ->orderByDesc('transaction_id')
            ->paginate($perPage);

        $transactions->getCollection()->each(fn (Transaction $item) => $this->decorate($item, $abilities, $user));

        return TransactionResource::collection($transactions)->additional(['abilities' => $abilities]);
    }

    public function store(StoreTransactionRequest $request, Event $event): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $transaction = DB::transaction(function () use ($event, $user, $data) {
            $transaction = $event->transactions()->create([
                ...$data,
                'description' => $data['description'] ?? null,
                'sponsorship_id' => $data['sponsorship_id'] ?? null,
                'status' => Transaction::STATUS_MENUNGGU,
                'recorded_by' => $user->user_id,
            ]);

            $this->log($transaction, $user, TransactionLog::ACTION_DIBUAT, $this->snapshot($transaction));

            return $transaction;
        });

        return $this->respond($transaction, $event, $user)->response()->setStatusCode(201);
    }

    public function show(Request $request, Transaction $transaction): TransactionResource
    {
        $event = $this->eventOf($transaction);
        Gate::authorize('view', $event);

        return $this->respond($transaction, $event, $request->user());
    }

    public function update(UpdateTransactionRequest $request, Transaction $transaction): TransactionResource
    {
        $event = $this->eventOf($transaction);
        $user = $request->user();

        if ($transaction->status === Transaction::STATUS_DISETUJUI) {
            throw ValidationException::withMessages([
                'status' => ['Transaksi yang sudah disetujui tidak dapat diubah.'],
            ]);
        }

        $transaction->fill($request->validated());

        // Transaksi yang ditolak lalu diperbaiki kembali diajukan untuk persetujuan
        if ($transaction->getOriginal('status') === Transaction::STATUS_DITOLAK) {
            $transaction->status = Transaction::STATUS_MENUNGGU;
            $transaction->approved_by = null;
        }

        $changes = $this->diff($transaction);

        if ($changes) {
            DB::transaction(function () use ($transaction, $user, $changes) {
                $transaction->save();
                $this->log($transaction, $user, TransactionLog::ACTION_DIUBAH, $changes);
            });
        }

        return $this->respond($transaction, $event, $user);
    }

    public function destroy(Request $request, Transaction $transaction): JsonResponse
    {
        $event = $this->eventOf($transaction);
        Gate::authorize('manageFinance', $event);

        if ($transaction->status === Transaction::STATUS_DISETUJUI) {
            throw ValidationException::withMessages([
                'status' => ['Transaksi yang sudah disetujui tidak dapat dihapus.'],
            ]);
        }

        DB::transaction(function () use ($transaction, $request) {
            $this->log($transaction, $request->user(), TransactionLog::ACTION_DIHAPUS, $this->snapshot($transaction));
            $transaction->delete(); // soft delete: riwayatnya tetap ada
        });

        return response()->json(['message' => 'Transaksi dihapus.']);
    }

    /** Menyetujui atau menolak transaksi yang berstatus menunggu. */
    public function updateStatus(Request $request, Transaction $transaction): TransactionResource
    {
        $event = $this->eventOf($transaction);
        Gate::authorize('approveTransactions', $event);

        $user = $request->user();
        $data = $request->validate([
            'status' => ['required', Rule::in([Transaction::STATUS_DISETUJUI, Transaction::STATUS_DITOLAK])],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'status.required' => 'Keputusan wajib dipilih.',
            'status.in' => 'Keputusan harus Disetujui atau Ditolak.',
            'note.max' => 'Catatan maksimal 500 karakter.',
        ]);

        // Pencatat tidak boleh memutuskan transaksinya sendiri
        if ((int) $transaction->recorded_by === (int) $user->user_id) {
            abort(403, 'Kamu tidak dapat menyetujui atau menolak transaksi yang kamu catat sendiri.');
        }

        if ($transaction->status !== Transaction::STATUS_MENUNGGU) {
            throw ValidationException::withMessages([
                'status' => ['Hanya transaksi yang menunggu persetujuan yang dapat diputuskan.'],
            ]);
        }

        DB::transaction(function () use ($transaction, $user, $data) {
            $transaction->update(['status' => $data['status'], 'approved_by' => $user->user_id]);

            $note = trim((string) ($data['note'] ?? ''));
            $this->log(
                $transaction,
                $user,
                $data['status'] === Transaction::STATUS_DISETUJUI ? TransactionLog::ACTION_DISETUJUI : TransactionLog::ACTION_DITOLAK,
                $note !== '' ? ['catatan' => $note] : null
            );
        });

        return $this->respond($transaction, $event, $user);
    }

    /** Riwayat perubahan satu transaksi, terbaru di atas. */
    public function logs(Transaction $transaction): AnonymousResourceCollection
    {
        $event = $this->eventOf($transaction);
        Gate::authorize('viewTransactionLogs', $event);

        $logs = $transaction->logs()
            ->with('user:user_id,name')
            ->orderByDesc('transaction_log_id')
            ->get();

        return TransactionLogResource::collection($logs);
    }

    // ---------------------------------------------------------------- bukti transaksi

    /** Mengunggah berkas baru sebagai bukti. Berkasnya menjadi dokumen di event ini. */
    public function storeProof(StoreTransactionProofRequest $request, Transaction $transaction): TransactionResource
    {
        $event = $this->eventOf($transaction);
        $user = $request->user();
        $this->ensureProofEditable($transaction);

        $path = null;
        try {
            DB::transaction(function () use ($request, $transaction, $event, $user, &$path) {
                $document = $this->storage->createFromUpload($request->file('file'), [
                    'event_id' => $event->event_id,
                    'category' => self::PROOF_CATEGORY,
                    'title' => $this->proofTitle($transaction),
                    'access_level' => Document::ACCESS_PANITIA,
                    // Nota dan bukti transfer tidak dibaca AI
                    'is_confidential' => true,
                    'index_status' => Document::INDEX_DIKECUALIKAN,
                ], $user);
                $path = $document->file_path;

                $this->applyProof($transaction, $document->document_id, $user);
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return $this->respond($transaction, $event, $user);
    }

    /** Memilih dokumen yang sudah ada (di event yang sama) sebagai bukti. */
    public function linkProof(LinkTransactionProofRequest $request, Transaction $transaction): TransactionResource
    {
        $event = $this->eventOf($transaction);
        $user = $request->user();
        $this->ensureProofEditable($transaction);

        $document = Document::query()
            ->where('document_id', $request->integer('document_id'))
            ->where('event_id', $event->event_id)
            ->whereNotNull('file_path')
            ->first();

        if (! $document || ! $this->access->canView($user, $document)) {
            throw ValidationException::withMessages([
                'document_id' => ['Pilih dokumen berkas dari event ini yang dapat kamu lihat.'],
            ]);
        }

        $this->applyProof($transaction, $document->document_id, $user);

        return $this->respond($transaction, $event, $user);
    }

    /** Melepas bukti dari transaksi. Dokumennya tidak dihapus. */
    public function removeProof(Request $request, Transaction $transaction): TransactionResource
    {
        $event = $this->eventOf($transaction);
        Gate::authorize('manageFinance', $event);
        $this->ensureProofEditable($transaction);

        $this->applyProof($transaction, null, $request->user());

        return $this->respond($transaction, $event, $request->user());
    }

    private function ensureProofEditable(Transaction $transaction): void
    {
        if ($transaction->status === Transaction::STATUS_DISETUJUI) {
            throw ValidationException::withMessages([
                'status' => ['Transaksi yang sudah disetujui tidak dapat diubah.'],
            ]);
        }
    }

    /** Menautkan atau melepas bukti, mencatatnya di riwayat. Transaksi yang ditolak kembali menunggu. */
    private function applyProof(Transaction $transaction, ?int $documentId, User $user): void
    {
        $current = $transaction->proof_document_id !== null ? (int) $transaction->proof_document_id : null;
        if ($current === $documentId) {
            return;
        }

        $transaction->proof_document_id = $documentId;

        if ($transaction->getOriginal('status') === Transaction::STATUS_DITOLAK) {
            $transaction->status = Transaction::STATUS_MENUNGGU;
            $transaction->approved_by = null;
        }

        $changes = $this->diff($transaction);

        DB::transaction(function () use ($transaction, $user, $changes) {
            $transaction->save();
            $this->log($transaction, $user, TransactionLog::ACTION_DIUBAH, $changes);
        });
    }

    private function proofTitle(Transaction $transaction): string
    {
        $date = $transaction->transaction_date?->format('d/m/Y');

        return mb_substr("Bukti {$transaction->type} {$transaction->category} ({$date})", 0, 255);
    }

    // ---------------------------------------------------------------- pembantu

    private function relations(): array
    {
        return [
            'recorder:user_id,name',
            'approver:user_id,name',
            'sponsorship.sponsor:sponsor_id,name',
            'proofDocument.event:event_id,name',
        ];
    }

    private function eventOf(Transaction $transaction): Event
    {
        $event = $transaction->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        return $event;
    }

    /** Kemampuan pengguna pada event ini. Dihitung sekali, bukan per transaksi. */
    private function abilities(Event $event, User $user): array
    {
        $gate = Gate::forUser($user);

        return [
            'manage_finance' => $gate->allows('manageFinance', $event),
            'approve' => $gate->allows('approveTransactions', $event),
            'view_logs' => $gate->allows('viewTransactionLogs', $event),
        ];
    }

    private function decorate(Transaction $transaction, array $abilities, User $user): Transaction
    {
        $editable = $abilities['manage_finance'] && $transaction->status !== Transaction::STATUS_DISETUJUI;

        $transaction->setAttribute('abilities', [
            'can_edit' => $editable,
            'can_delete' => $editable,
            'can_approve' => $abilities['approve']
                && $transaction->status === Transaction::STATUS_MENUNGGU
                && (int) $transaction->recorded_by !== (int) $user->user_id,
        ]);

        $proof = $transaction->proofDocument;
        $transaction->setAttribute('proof_can_view', $proof ? $this->access->canView($user, $proof) : false);

        return $transaction;
    }

    /** Memuat ulang transaksi lengkap dengan relasi dan kemampuan pengguna, lalu membungkusnya. */
    private function respond(Transaction $transaction, Event $event, User $user): TransactionResource
    {
        $transaction->refresh()->load($this->relations());

        return new TransactionResource($this->decorate($transaction, $this->abilities($event, $user), $user));
    }

    private function log(Transaction $transaction, User $actor, string $action, ?array $changes = null): void
    {
        $transaction->logs()->create([
            'user_id' => $actor->user_id,
            'action' => $action,
            'changes' => $changes,
        ]);
    }

    private function snapshot(Transaction $transaction): array
    {
        return [
            'type' => $transaction->type,
            'category' => $transaction->category,
            'amount' => number_format((float) $transaction->amount, 2, '.', ''),
            'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
            'description' => $transaction->description,
            'sponsorship_id' => $transaction->sponsorship_id,
        ];
    }

    /** Kolom yang berubah: { kolom: { dari, ke } }. */
    private function diff(Transaction $transaction): array
    {
        $changes = [];
        foreach ($transaction->getDirty() as $field => $new) {
            $changes[$field] = [
                'dari' => $this->normalize($field, $transaction->getOriginal($field)),
                'ke' => $this->normalize($field, $new),
            ];
        }

        return $changes;
    }

    private function normalize(string $field, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if ($field === 'amount' && $value !== null) {
            return number_format((float) $value, 2, '.', '');
        }

        return $value;
    }
}