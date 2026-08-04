<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseRequestStoreRequest;
use App\Http\Requests\ExpenseSettlementRequest;
use App\Models\Expense;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\ExpenseRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseRequestController extends Controller
{
    public function __construct(private ExpenseRequestService $service)
    {
    }

    public function index(Request $request): View
    {
        $canApprove = $request->user()->can('expense_requests.approve');

        $query = ExpenseRequest::query()->with('employee')->withCount('items');

        // Approvers see everyone's; everyone else sees only their own.
        if (! $canApprove) {
            $query->where('employee_id', $request->user()->id);
        }

        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($canApprove && $request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('requested_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('requested_at', '<=', $request->date('to')));

        // KPIs ignore the filters on purpose so the header stays a stable overview.
        $base = ExpenseRequest::query()->when(! $canApprove, fn ($q) => $q->where('employee_id', $request->user()->id));

        return view('expense-requests.index', [
            'requests'   => $query->latest()->paginate(15)->withQueryString(),
            'canApprove' => $canApprove,
            'employees'  => $canApprove ? User::query()->orderBy('name')->get(['id', 'name']) : collect(),
            'stats'      => [
                'pending'   => (clone $base)->where('status', 'pending')->count(),
                'open'      => (clone $base)->where('status', 'approved')->count(),
                'advanced'  => (float) (clone $base)->whereIn('status', ['approved', 'settled'])->sum('approved_amount'),
                // CASE rather than GREATEST(): portable across MySQL and the SQLite
                // test connection. Overspent rows must not net off the outstanding total.
                'unsettled' => round((float) (clone $base)->where('status', 'approved')
                    ->selectRaw('COALESCE(SUM(CASE WHEN approved_amount - settled_amount - returned_amount > 0'
                        .' THEN approved_amount - settled_amount - returned_amount ELSE 0 END), 0) as t')
                    ->value('t'), 2),
            ],
        ]);
    }

    public function create(): View
    {
        return view('expense-requests.create', ['categories' => Expense::CATEGORIES]);
    }

    public function store(ExpenseRequestStoreRequest $request): RedirectResponse
    {
        $expenseRequest = $this->service->create($request->validated(), $request->user());

        return redirect()->route('expense-requests.show', $expenseRequest)
            ->with('success', 'Expense request submitted for approval.');
    }

    public function show(Request $request, ExpenseRequest $expenseRequest): View
    {
        $this->authorizeView($request, $expenseRequest);

        return view('expense-requests.show', [
            'expenseRequest' => $expenseRequest->load('employee', 'reviewer', 'items', 'expenses.creator'),
            'canApprove'     => $request->user()->can('expense_requests.approve'),
            'isOwner'        => $expenseRequest->employee_id === $request->user()->id,
            'categories'     => Expense::CATEGORIES,
        ]);
    }

    /** Log an actual expense against the approved advance (the "resolve" step). */
    public function settle(ExpenseSettlementRequest $request, ExpenseRequest $expenseRequest): RedirectResponse
    {
        $this->service->settle($expenseRequest, $request->validated(), $request->user());

        return back()->with('success', 'Expense settled — deducted from the balance and booked as a company cost.');
    }

    /** Hand the unspent advance back: debits the wallet and closes the request. */
    public function returnUnused(Request $request, ExpenseRequest $expenseRequest): RedirectResponse
    {
        $this->authorizeSettle($request, $expenseRequest);

        $this->service->returnUnused($expenseRequest, $request->user());

        return back()->with('success', 'Unused advance returned and the request closed.');
    }

    /** Close it and leave the remainder in the wallet as ordinary balance. */
    public function close(Request $request, ExpenseRequest $expenseRequest): RedirectResponse
    {
        $this->authorizeSettle($request, $expenseRequest);

        $this->service->close($expenseRequest, $request->user());

        return back()->with('success', 'Request closed. Any remaining advance stays in the balance.');
    }

    private function authorizeView(Request $request, ExpenseRequest $expenseRequest): void
    {
        abort_unless(
            $expenseRequest->employee_id === $request->user()->id || $request->user()->can('expense_requests.approve'),
            403,
        );
    }

    private function authorizeSettle(Request $request, ExpenseRequest $expenseRequest): void
    {
        $this->authorizeView($request, $expenseRequest);
    }
}
