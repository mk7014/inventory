<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expense requests — the advance/settlement flow for money an employee needs to
 * spend on running costs (transport, food, packaging …).
 *
 *   request  → the employee lists what they need money for (estimated lines)
 *   approve  → the owner approves an amount; that amount is credited to the
 *              employee's wallet as an ADVANCE (ledger: credit_expense_advance)
 *   settle   → the employee logs what was actually spent. Each settlement writes a
 *              normal `expenses` row, so the wallet is debited (debit_expense) and
 *              the cost lands in the P&L exactly once, through the existing path.
 *   close    → leftover is either returned (debit_expense_advance_return) or left
 *              in the wallet as spendable balance.
 *
 * settled_amount / returned_amount are derived caches — the `expenses` rows and the
 * balance ledger stay the source of truth, and the service recomputes them under a
 * row lock after every change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_number')->unique();
            $table->foreignId('employee_id')->constrained('users')->cascadeOnDelete();
            $table->string('purpose');

            // pending -> approved | rejected | hold; approved -> settled.
            $table->string('status')->default('pending')->index();

            $table->decimal('total_amount', 12, 2)->default(0);      // requested
            $table->decimal('approved_amount', 12, 2)->nullable();   // advanced to the wallet
            $table->decimal('settled_amount', 12, 2)->default(0);    // actually spent (sum of expenses)
            $table->decimal('returned_amount', 12, 2)->default(0);   // unused cash handed back

            $table->text('admin_note')->nullable();
            $table->date('needed_by')->nullable();

            $table->timestamp('requested_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
            $table->index('created_at');
        });

        Schema::create('expense_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_request_id')->constrained()->cascadeOnDelete();
            $table->string('category')->index();
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        // The settlement link: an expense logged against an approved request.
        // nullOnDelete so purging a request never destroys the recorded cost.
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('expense_request_id')->nullable()->after('user_id')
                ->constrained('expense_requests')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropForeign(['expense_request_id']);
            $table->dropColumn('expense_request_id');
        });

        Schema::dropIfExists('expense_request_items');
        Schema::dropIfExists('expense_requests');
    }
};
