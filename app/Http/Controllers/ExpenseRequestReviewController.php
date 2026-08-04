<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseRequestReviewRequest;
use App\Models\ExpenseRequest;
use App\Services\ExpenseRequestService;
use Illuminate\Http\RedirectResponse;

class ExpenseRequestReviewController extends Controller
{
    public function __invoke(ExpenseRequestReviewRequest $request, ExpenseRequest $expenseRequest, ExpenseRequestService $service): RedirectResponse
    {
        $service->review(
            $expenseRequest,
            $request->string('status')->toString(),
            $request->validated('approved_amount') ? (float) $request->validated('approved_amount') : null,
            $request->validated('admin_note'),
            $request->user(),
        );

        return back()->with('success', 'Expense request reviewed.');
    }
}
