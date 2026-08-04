<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExpenseService
{
    public function __construct(
        private BalanceService $balanceService,
        private AuditService $auditService,
    ) {
    }

    /**
     * Record a personal expense and deduct it from the user's balance in a single
     * atomic step. BalanceService::debit is the choke point — it row-locks the
     * user and rejects a debit that would push the balance below zero (surfaced
     * as a validation error on `amount`, prompting the user to request funds).
     *
     * `expense_request_id` (optional) settles an approved expense request: the row
     * is linked to the advance and the request's settled cache is recomputed. The
     * money still moves through exactly this one path, so the cost is booked once.
     */
    public function record(User $user, array $data, User $actor): Expense
    {
        return DB::transaction(function () use ($user, $data, $actor) {
            $expense = Expense::create([
                'user_id'            => $user->id,
                'expense_request_id' => $data['expense_request_id'] ?? null,
                'category'           => $data['category'],
                'description'        => $data['description'],
                'amount'             => $data['amount'],
                'expense_date'       => $data['expense_date'],
                'note'               => $data['note'] ?? null,
                'created_by'         => $actor->id,
            ]);

            $this->balanceService->debit(
                $user,
                (float) $expense->amount,
                $expense,
                $actor->id,
                'debit_expense',
                $expense->category.' — '.$expense->description,
            );

            if ($expense->expense_request_id !== null) {
                $this->syncSettlement($expense->expenseRequest);
            }

            $this->auditService->record('expense.created', $expense, null, $expense->toArray());

            return $expense;
        }, 3);
    }

    /**
     * Delete an expense and refund its amount back to the owner's balance.
     *
     * The row is re-fetched under lockForUpdate so two concurrent deletes cannot both
     * refund it: the second request blocks on the lock, then finds the row already
     * gone and returns without crediting. The delete IS the idempotency token.
     */
    public function remove(Expense $expense, User $actor): void
    {
        DB::transaction(function () use ($expense, $actor) {
            $locked = Expense::query()->whereKey($expense->id)->lockForUpdate()->first();

            if ($locked === null) {
                return; // Already refunded and deleted by a concurrent request.
            }

            $this->balanceService->credit(
                $locked->user,
                (float) $locked->amount,
                $locked,
                $actor->id,
                'credit_expense_refund',
                'Refund — '.$locked->category.' — '.$locked->description,
            );

            $request = $locked->expenseRequest;

            $this->auditService->record('expense.deleted', $locked, $locked->toArray(), null);

            $locked->delete();

            // Deleting a settlement line puts that money back on the advance, so the
            // request owes an account for it again — recompute after the delete.
            if ($request !== null) {
                $this->syncSettlement($request);
            }
        }, 3);
    }

    /**
     * Recompute an expense request's settled cache from its expense rows and flip
     * the status between approved/settled accordingly.
     *
     * The `expenses` rows are the source of truth — settled_amount is only a cache,
     * so it is always re-derived rather than incremented, which keeps it correct
     * after a delete or a concurrent settlement.
     */
    public function syncSettlement(ExpenseRequest $request): void
    {
        $locked = ExpenseRequest::query()->whereKey($request->id)->lockForUpdate()->first();

        if ($locked === null) {
            return;
        }

        $settled = round((float) $locked->expenses()->sum('amount'), 2);
        $accounted = round($settled + (float) $locked->returned_amount, 2);

        // Closing is one-way: an approved request auto-closes once the advance is
        // fully accounted for, but a closed one is never reopened by a later edit —
        // reversing a settlement line simply leaves that money in the wallet, which
        // is the same end state as closing with a leftover.
        $closes = $locked->status === 'approved' && $accounted >= round((float) $locked->approved_amount, 2);

        $locked->forceFill([
            'settled_amount' => $settled,
            'status'         => $closes ? 'settled' : $locked->status,
            'settled_at'     => $closes ? now() : $locked->settled_at,
        ])->save();
    }
}
