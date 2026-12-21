<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBudgetRequest;
use App\Http\Requests\UpdateBudgetRequest;
use App\Http\Resources\BudgetResource;
use App\Models\Budget;
use App\Models\Event;
use App\Models\Transaction;
use App\Services\EventFinance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BudgetController extends Controller
{
    public function __construct(private EventFinance $finance) {}

    /** Semua kategori anggaran sebuah event, beserta pengeluaran yang sudah disetujui. */
    public function index(Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        $spent = $this->finance->approvedExpenseByCategory($event);

        $budgets = $event->budgets()->orderBy('budget_id')->get();
        $budgets->each(fn (Budget $budget) => $budget->setAttribute('spent', $spent[$budget->category] ?? '0.00'));

        $plannedTotal = '0.00';
        $spentTotal = '0.00';
        foreach ($budgets as $budget) {
            $plannedTotal = bcadd($plannedTotal, $budget->planned_amount, 2);
            $spentTotal = bcadd($spentTotal, $budget->getAttribute('spent'), 2);
        }

        return BudgetResource::collection($budgets)->additional([
            'totals' => ['planned' => $plannedTotal, 'spent' => $spentTotal],
        ]);
    }

    public function store(StoreBudgetRequest $request, Event $event): JsonResponse
    {
        $budget = $event->budgets()->create($request->validated());
        $budget->setAttribute('spent', '0.00');

        return (new BudgetResource($budget))->response()->setStatusCode(201);
    }

    public function update(UpdateBudgetRequest $request, Budget $budget): BudgetResource
    {
        $budget->update($request->validated());

        $spent = $this->finance->approvedExpenseByCategory($budget->event);
        $budget->setAttribute('spent', $spent[$budget->category] ?? '0.00');

        return new BudgetResource($budget->refresh()->setAttribute('spent', $spent[$budget->category] ?? '0.00'));
    }

    public function destroy(Budget $budget): JsonResponse
    {
        $event = $budget->event;
        abort_if(! $event, 404);
        Gate::authorize('manageFinance', $event);

        $inUse = Transaction::query()
            ->where('event_id', $budget->event_id)
            ->where('type', Transaction::TYPE_PENGELUARAN)
            ->where('category', $budget->category)
            ->exists();

        if ($inUse) {
            throw ValidationException::withMessages([
                'category' => ['Kategori ini sudah dipakai transaksi pengeluaran sehingga tidak bisa dihapus.'],
            ]);
        }

        $budget->delete();

        return response()->json(['message' => 'Kategori anggaran dihapus.']);
    }
}