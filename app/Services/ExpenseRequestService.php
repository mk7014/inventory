<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The expense advance lifecycle: request → approve (wallet credited) → settle
 * (wallet debited, cost booked) → close.
 *
 * Money only ever moves through BalanceService, and the actual spend is always
 * written as a normal `expenses` row via ExpenseService — so a settled expense is
 * counted exactly once in the P&L, by the same code path as a standalone expense.
 */
class ExpenseRequestService
{
    public function __construct(
        private AuditService $auditService,
        private BalanceService $balanceService,
        private ExpenseService $expenseService,
        private SequenceService $sequenceService,
    ) {
    }

    public function create(array $data, User $employee): ExpenseRequest
    {
        return DB::transaction(function () use ($data, $employee) {
            $request = ExpenseRequest::create([
                'request_number' => $this->sequenceService->next('EXR'),
                'employee_id'    => $employee->id,
                'purpose'        => $data['purpose'],
                'status'         => 'pending',
                'total_amount'   => 0,
                'needed_by'      => $data['needed_by'] ?? null,
                'requested_at'   => now(),
            ]);

            $total = 0;
            foreach ($data['items'] as $item) {
                $amount = round((float) $item['amount'], 2);
                $total += $amount;

                $request->items()->create([
                    'category'    => $item['category'],
                    'description' => $item['description'],
                    'amount'      => $amount,
                ]);
            }

            $request->update(['total_amount' => round($total, 2)]);

            $this->auditService->record('expense_request.created', $request, null, $request->fresh()->toArray());

            $admins = User::query()->whereRelation('role', 'slug', 'admin')->where('status', 'active')->get();
            Notification::send($admins, new SystemNotification('New expense request submitted', route('expense-requests.show', $request), 'expense'));

            return $request->load('items');
        }, 3);
    }

    /**
     * Approve / reject / hold. Approving credits the approved amount straight into
     * the employee's wallet — that IS the disbursement, so there is no separate
     * payment step. The UNIQUE (reference, type) index on balance_transactions is
     * the backstop against a double credit.
     */
    public function review(ExpenseRequest $request, string $status, ?float $approvedAmount, ?string $note, User $admin): ExpenseRequest
    {
        return DB::transaction(function () use ($request, $status, $approvedAmount, $note, $admin) {
            $locked = ExpenseRequest::query()->with('employee')->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['pending', 'hold'], true)) {
                throw ValidationException::withMessages(['status' => 'Only pending or on-hold expense requests can be reviewed.']);
            }

            if ($status === 'rejected' && blank($note)) {
                throw ValidationException::withMessages(['admin_note' => 'Reject reason is required.']);
            }

            $amount = $status === 'approved' ? round($approvedAmount ?: (float) $locked->total_amount, 2) : null;

            if ($status === 'approved' && $amount <= 0) {
                throw ValidationException::withMessages(['approved_amount' => 'Approved amount must be greater than zero.']);
            }

            $old = $locked->only(['status', 'approved_amount', 'admin_note']);

            $locked->update([
                'status'          => $status,
                'approved_amount' => $amount,
                'admin_note'      => $note,
                'reviewed_at'     => now(),
                'reviewed_by'     => $admin->id,
            ]);

            if ($status === 'approved') {
                $this->balanceService->credit(
                    $locked->employee,
                    $amount,
                    $locked,
                    $admin->id,
                    'credit_expense_advance',
                    'Expense advance '.$locked->request_number.' — '.$locked->purpose,
                );
            }

            $this->auditService->record('expense_request.reviewed', $locked, $old, $locked->fresh()->only(['status', 'approved_amount', 'admin_note']), $note);
            $locked->employee->notify(new SystemNotification('Expense request '.$status, route('expense-requests.show', $locked), 'expense'));

            return $locked->fresh(['items', 'employee', 'expenses']);
        }, 3);
    }

    /**
     * Log what was actually spent against an approved advance. Delegates to
     * ExpenseService so the wallet debit, the audit row and the P&L booking all
     * happen through the single existing path.
     */
    public function settle(ExpenseRequest $request, array $data, User $actor): Expense
    {
        return DB::transaction(function () use ($request, $data, $actor) {
            $locked = ExpenseRequest::query()->with('employee')->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['approved', 'settled'], true)) {
                throw ValidationException::withMessages(['amount' => 'Only an approved expense request can be settled.']);
            }

            $expense = $this->expenseService->record(
                $locked->employee,
                $data + ['expense_request_id' => $locked->id],
                $actor,
            );

            $this->auditService->record('expense_request.settled', $locked, null, [
                'expense_id' => $expense->id,
                'amount'     => (float) $expense->amount,
            ]);

            return $expense;
        }, 3);
    }

    /**
     * The employee hands unused advance cash back. Debits the wallet by the
     * unaccounted remainder and closes the request.
     */
    public function returnUnused(ExpenseRequest $request, User $actor): ExpenseRequest
    {
        return DB::transaction(function () use ($request, $actor) {
            $locked = ExpenseRequest::query()->with('employee')->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Only an open approved request can have unused money returned.']);
            }

            $remaining = $locked->unsettledAmount();

            if ($remaining <= 0) {
                throw ValidationException::withMessages(['status' => 'Nothing is left to return on this request.']);
            }

            $this->balanceService->debit(
                $locked->employee,
                $remaining,
                $locked,
                $actor->id,
                'debit_expense_advance_return',
                'Unused advance returned — '.$locked->request_number,
            );

            $locked->forceFill(['returned_amount' => $remaining])->save();

            // Recompute against the new returned_amount; this flips it to settled.
            $this->expenseService->syncSettlement($locked);

            $this->auditService->record('expense_request.returned', $locked, null, ['returned_amount' => $remaining]);

            return $locked->fresh(['items', 'employee', 'expenses']);
        }, 3);
    }

    /**
     * Close the request without returning the leftover — the unspent advance stays
     * in the employee's wallet as ordinary spendable balance. No money moves.
     */
    public function close(ExpenseRequest $request, User $actor): ExpenseRequest
    {
        return DB::transaction(function () use ($request, $actor) {
            $locked = ExpenseRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Only an open approved request can be closed.']);
            }

            $locked->forceFill([
                'status'     => 'settled',
                'settled_at' => now(),
            ])->save();

            $this->auditService->record('expense_request.closed', $locked, ['status' => 'approved'], [
                'status'             => 'settled',
                'unsettled_left_in_wallet' => $locked->unsettledAmount(),
            ]);

            return $locked->fresh(['items', 'employee', 'expenses']);
        }, 3);
    }
}
