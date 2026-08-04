<?php

namespace App\Http\Requests;

use App\Models\Expense;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A settlement line: what the employee actually spent out of an approved advance.
 * Same shape as a standalone expense — the request it settles comes from the route.
 */
class ExpenseSettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $expenseRequest = $this->route('expenseRequest');

        // The owner settles their own advance; an approver can settle on their behalf.
        return $this->user() !== null
            && ($expenseRequest->employee_id === $this->user()->id
                || $this->user()->can('expense_requests.approve'));
    }

    public function rules(): array
    {
        return [
            'category'     => ['required', 'string', Rule::in(Expense::CATEGORIES)],
            'description'  => ['required', 'string', 'max:255'],
            'amount'       => ['required', 'numeric', 'min:0.01', 'max:99999999.99'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'note'         => ['nullable', 'string', 'max:1000'],
        ];
    }
}
