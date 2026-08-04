<?php

namespace Tests\Feature;

use App\Models\BalanceTransaction;
use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The expense advance lifecycle: request → approve (wallet credited) → settle
 * (wallet debited + cost booked) → close.
 */
class ExpenseRequestTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolePermissionSeeder::class);

        return User::create([
            'name'     => 'Owner',
            'email'    => 'owner@example.com',
            'password' => bcrypt('secret'),
            'role_id'  => Role::where('slug', 'admin')->value('id'),
            'status'   => 'active',
        ]);
    }

    private function employee(): User
    {
        return User::create([
            'name'     => 'Rakib',
            'email'    => 'rakib@example.com',
            'password' => bcrypt('secret'),
            'role_id'  => Role::where('slug', 'employee')->value('id'),
            'status'   => 'active',
        ]);
    }

    /** Employees need the module permissions; the admin bypasses via Gate::before. */
    private function grantEmployeePermissions(): void
    {
        $role = Role::where('slug', 'employee')->firstOrFail();
        $role->permissions()->sync(
            \App\Models\Permission::whereIn('name', ['expense_requests.view', 'expense_requests.create'])->pluck('id'),
        );
    }

    private function submittedRequest(User $employee, float $amount = 5000): ExpenseRequest
    {
        $this->actingAs($employee)->post(route('expense-requests.store'), [
            'purpose' => 'Weekly delivery costs',
            'items'   => [
                ['category' => 'Transport', 'description' => 'CNG fares', 'amount' => $amount],
            ],
        ])->assertRedirect();

        return ExpenseRequest::firstOrFail();
    }

    public function test_an_employee_submits_a_request_and_no_money_moves_yet(): void
    {
        $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();

        $request = $this->submittedRequest($employee, 5000);

        $this->assertSame('pending', $request->status);
        $this->assertSame('5000.00', $request->total_amount);
        $this->assertCount(1, $request->items);
        $this->assertSame(0.0, (float) $employee->fresh()->balance);
    }

    public function test_approval_credits_the_advance_into_the_employee_wallet(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 5000);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'          => 'approved',
            'approved_amount' => 4500,
        ])->assertRedirect();

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(4500.0, (float) $employee->fresh()->balance);

        $ledger = BalanceTransaction::where('type', 'credit_expense_advance')->sole();
        $this->assertSame(4500.0, (float) $ledger->amount);
        $this->assertSame(ExpenseRequest::class, $ledger->reference_type);
    }

    public function test_rejection_moves_no_money(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'     => 'rejected',
            'admin_note' => 'Not needed this week',
        ])->assertRedirect();

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame(0.0, (float) $employee->fresh()->balance);
        $this->assertSame(0, BalanceTransaction::count());
    }

    public function test_settling_deducts_from_the_balance_and_books_the_expense(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 5000);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'          => 'approved',
            'approved_amount' => 5000,
        ]);

        $this->actingAs($employee)->post(route('expense-requests.settle', $request), [
            'category'     => 'Transport',
            'description'  => 'CNG to Mirpur warehouse',
            'amount'       => 1200,
            'expense_date' => now()->toDateString(),
        ])->assertRedirect();

        // The wallet is down by the spend, and the cost exists as a normal expense row
        // (which is what the dashboard/report P&L sums) linked back to the advance.
        $this->assertSame(3800.0, (float) $employee->fresh()->balance);

        $expense = Expense::sole();
        $this->assertSame($request->id, $expense->expense_request_id);
        $this->assertSame($employee->id, $expense->user_id);

        $request->refresh();
        $this->assertSame('1200.00', $request->settled_amount);
        $this->assertSame(3800.0, $request->unsettledAmount());
        $this->assertSame('approved', $request->status);

        $this->assertSame(-1200.0, (float) BalanceTransaction::where('type', 'debit_expense')->sole()->amount);
    }

    public function test_settling_the_full_advance_closes_the_request(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 2000);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'          => 'approved',
            'approved_amount' => 2000,
        ]);

        $this->actingAs($employee)->post(route('expense-requests.settle', $request), [
            'category'     => 'Food & Meals',
            'description'  => 'Team lunch',
            'amount'       => 2000,
            'expense_date' => now()->toDateString(),
        ]);

        $request->refresh();
        $this->assertSame('settled', $request->status);
        $this->assertNotNull($request->settled_at);
        $this->assertSame(0.0, $request->unsettledAmount());
        $this->assertSame(0.0, (float) $employee->fresh()->balance);
    }

    public function test_returning_unused_advance_debits_the_wallet_and_closes_the_request(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 3000);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'          => 'approved',
            'approved_amount' => 3000,
        ]);

        $this->actingAs($employee)->post(route('expense-requests.settle', $request), [
            'category'     => 'Packaging & Delivery',
            'description'  => 'Cartons',
            'amount'       => 1800,
            'expense_date' => now()->toDateString(),
        ]);

        $this->actingAs($employee)->post(route('expense-requests.return', $request))->assertRedirect();

        $request->refresh();
        $this->assertSame('settled', $request->status);
        $this->assertSame('1200.00', $request->returned_amount);
        $this->assertSame(0.0, $request->unsettledAmount());

        // 3000 in, 1800 spent, 1200 handed back — the wallet nets to zero.
        $this->assertSame(0.0, (float) $employee->fresh()->balance);
        $this->assertSame(-1200.0, (float) BalanceTransaction::where('type', 'debit_expense_advance_return')->sole()->amount);

        // The returned money must NOT be booked as a cost — only the real spend is.
        $this->assertSame(1800.0, (float) Expense::sum('amount'));
    }

    public function test_closing_leaves_the_remainder_in_the_wallet_without_moving_money(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 1000);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'          => 'approved',
            'approved_amount' => 1000,
        ]);

        $this->actingAs($employee)->post(route('expense-requests.close', $request))->assertRedirect();

        $request->refresh();
        $this->assertSame('settled', $request->status);
        $this->assertSame('0.00', $request->returned_amount);
        $this->assertSame(1000.0, (float) $employee->fresh()->balance);
    }

    public function test_deleting_a_settlement_refunds_the_wallet_and_reopens_the_amount(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 2000);

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status'          => 'approved',
            'approved_amount' => 2000,
        ]);

        $this->actingAs($employee)->post(route('expense-requests.settle', $request), [
            'category'     => 'Transport',
            'description'  => 'Wrong amount',
            'amount'       => 500,
            'expense_date' => now()->toDateString(),
        ]);

        $expense = Expense::sole();
        $this->actingAs($employee)->delete(route('expenses.destroy', $expense))->assertRedirect();

        $request->refresh();
        $this->assertSame('0.00', $request->settled_amount);
        $this->assertSame(2000.0, $request->unsettledAmount());
        $this->assertSame(2000.0, (float) $employee->fresh()->balance);
    }

    public function test_a_request_cannot_be_reviewed_twice(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 1000);

        $payload = ['status' => 'approved', 'approved_amount' => 1000];
        $this->actingAs($admin)->post(route('expense-requests.review', $request), $payload);
        $this->actingAs($admin)->post(route('expense-requests.review', $request), $payload)
            ->assertSessionHasErrors('status');

        // Still exactly one advance credit — the wallet was not funded twice.
        $this->assertSame(1, BalanceTransaction::where('type', 'credit_expense_advance')->count());
        $this->assertSame(1000.0, (float) $employee->fresh()->balance);
    }

    public function test_a_pending_request_cannot_be_settled(): void
    {
        $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 1000);

        $this->actingAs($employee)->post(route('expense-requests.settle', $request), [
            'category'     => 'Transport',
            'description'  => 'Too early',
            'amount'       => 100,
            'expense_date' => now()->toDateString(),
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, Expense::count());
    }

    public function test_every_page_renders(): void
    {
        $admin = $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 2500);

        $this->actingAs($employee)->get(route('expense-requests.create'))->assertOk()->assertSee('Expense Lines');
        $this->actingAs($employee)->get(route('expense-requests.index'))->assertOk()->assertSee($request->request_number);
        $this->actingAs($employee)->get(route('expense-requests.show', $request))->assertOk()->assertSee('Requested Lines');

        // The approver sees the review panel; after approval, the settle panel.
        $this->actingAs($admin)->get(route('expense-requests.show', $request))->assertOk()->assertSee('Review Request');

        $this->actingAs($admin)->post(route('expense-requests.review', $request), [
            'status' => 'approved', 'approved_amount' => 2500,
        ]);

        $this->actingAs($employee)->get(route('expense-requests.show', $request))->assertOk()->assertSee('Settle an Expense');
        $this->actingAs($employee)->get(route('expenses.index'))->assertOk();
        $this->actingAs($employee)->get(route('balance.received'))->assertOk()->assertSee($request->request_number);
    }

    public function test_an_employee_cannot_see_someone_elses_request(): void
    {
        $this->admin();
        $this->grantEmployeePermissions();
        $employee = $this->employee();
        $request = $this->submittedRequest($employee, 1000);

        $other = User::create([
            'name'     => 'Other',
            'email'    => 'other@example.com',
            'password' => bcrypt('secret'),
            'role_id'  => Role::where('slug', 'employee')->value('id'),
            'status'   => 'active',
        ]);

        $this->actingAs($other)->get(route('expense-requests.show', $request))->assertForbidden();
    }
}
