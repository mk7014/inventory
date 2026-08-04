@php
    $req        = $expenseRequest;
    $approved   = (float) $req->approved_amount;
    $settled    = (float) $req->settled_amount;
    $returned   = (float) $req->returned_amount;
    $unsettled  = $req->unsettledAmount();
    $overspent  = $req->overspentAmount();
    $progress   = $approved > 0 ? min(100, round(($settled + $returned) / $approved * 100)) : 0;
    $canSettle  = $req->status === 'approved' && ($isOwner || $canApprove);
@endphp

<x-app-layout title="Expense Request {{ $req->request_number }}">
    @include('partials.page-header', [
        'title'    => 'Expense Request '.$req->request_number,
        'subtitle' => $req->purpose,
        'actions'  => '<a href="'.route('expense-requests.index').'"
                          class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2.5
                                 text-[12px] font-semibold text-slate-600 shadow-sm transition hover:bg-slate-50">
                           Back to list
                       </a>',
    ])

    {{-- ── Money summary ────────────────────────────────────────────── --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat-card rounded-2xl border border-slate-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-slate-500">Requested</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">৳ {{ number_format($req->total_amount, 2) }}</p>
            <p class="mt-1 text-xs text-slate-400">By {{ $req->employee?->name ?? '—' }}</p>
        </div>
        <div class="stat-card rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-emerald-600">Advanced</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">
                {{ $req->approved_amount === null ? '—' : '৳ '.number_format($approved, 2) }}
            </p>
            <p class="mt-1 text-xs text-slate-400">Credited to the balance on approval</p>
        </div>
        <div class="stat-card rounded-2xl border border-rose-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-rose-600">Settled</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">৳ {{ number_format($settled, 2) }}</p>
            <p class="mt-1 text-xs text-slate-400">Spent &amp; deducted from the balance</p>
        </div>
        <div class="stat-card rounded-2xl border border-amber-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-amber-600">Unsettled</p>
            <p class="mt-2 text-2xl font-bold {{ $unsettled > 0 ? 'text-amber-600' : 'text-[#17211c]' }}">৳ {{ number_format($unsettled, 2) }}</p>
            <p class="mt-1 text-xs text-slate-400">
                @if($returned > 0)৳ {{ number_format($returned, 2) }} returned@else Still to spend or return @endif
            </p>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">

        {{-- ── Left: lines + settlements ────────────────────────────── --}}
        <div class="space-y-5 xl:col-span-2">

            {{-- Status + progress --}}
            <div class="rounded-2xl border border-slate-200/60 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        @include('partials.status', ['status' => $req->status])
                        <span class="text-[11px] text-slate-400">
                            Requested {{ $req->requested_at?->format('d M Y, h:i A') }}
                            @if($req->reviewed_at)
                                · Reviewed {{ $req->reviewed_at->format('d M Y') }} by {{ $req->reviewer?->name ?? '—' }}
                            @endif
                        </span>
                    </div>
                    @if($req->needed_by)
                        <span class="text-[11px] text-slate-400">Needed by {{ $req->needed_by->format('d M Y') }}</span>
                    @endif
                </div>
                @if($approved > 0)
                <div class="mt-4">
                    <div class="mb-1.5 flex justify-between text-[11px] font-semibold text-slate-400">
                        <span>Accounted for</span>
                        <span>{{ $progress }}%</span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-[#287857]" style="width: {{ $progress }}%"></div>
                    </div>
                </div>
                @endif
                @if($overspent > 0)
                <p class="mt-3 rounded-xl border border-rose-100 bg-rose-50 px-4 py-2.5 text-[12px] text-rose-700">
                    Spent ৳ {{ number_format($overspent, 2) }} above the advance — the extra came out of
                    {{ $req->employee?->name }}'s own balance.
                </p>
                @endif
            </div>

            {{-- Requested lines --}}
            <section class="rounded-2xl border border-slate-200/60 bg-white shadow-sm overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-[13px] font-bold text-[#17211c]">Requested Lines</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">What the money was asked for (estimates)</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-150 text-left text-sm">
                        <thead class="bg-slate-50/70">
                            <tr class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                <th class="px-5 py-3">Category</th>
                                <th class="px-5 py-3">Description</th>
                                <th class="px-5 py-3 text-right">Estimated</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($req->items as $item)
                                <tr class="tbl-row">
                                    <td class="px-5 py-3">
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">{{ $item->category }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-slate-700">{{ $item->description }}</td>
                                    <td class="px-5 py-3 text-right text-slate-600">৳ {{ number_format($item->amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-50/70 text-sm font-bold text-[#17211c]">
                                <td class="px-5 py-3" colspan="2">Total requested</td>
                                <td class="px-5 py-3 text-right">৳ {{ number_format($req->total_amount, 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            {{-- Settlements — the actual money spent --}}
            <section class="rounded-2xl border border-slate-200/60 bg-white shadow-sm overflow-hidden">
                <div class="border-b border-slate-100 px-5 py-4">
                    <h2 class="text-[13px] font-bold text-[#17211c]">Settled Expenses</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">
                        Each line is deducted from {{ $req->employee?->name }}'s balance and booked as a company expense
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-160 text-left text-sm">
                        <thead class="bg-slate-50/70">
                            <tr class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                <th class="px-5 py-3">Date</th>
                                <th class="px-5 py-3">Category</th>
                                <th class="px-5 py-3">Description</th>
                                <th class="px-5 py-3 text-right">Amount</th>
                                <th class="px-5 py-3 text-right"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($req->expenses->sortByDesc('expense_date') as $expense)
                                <tr class="tbl-row">
                                    <td class="px-5 py-3 whitespace-nowrap text-slate-500">{{ $expense->expense_date->format('d M Y') }}</td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">{{ $expense->category }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-slate-700">
                                        {{ $expense->description }}
                                        @if($expense->note)<span class="block text-[11px] text-slate-400">{{ $expense->note }}</span>@endif
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-rose-600">− ৳ {{ number_format($expense->amount, 2) }}</td>
                                    <td class="px-5 py-3 text-right">
                                        @if($isOwner || $canApprove)
                                        <form method="post" action="{{ route('expenses.destroy', $expense) }}"
                                              onsubmit="return confirm('Delete this settlement? ৳{{ number_format($expense->amount, 2) }} will be refunded to the balance.');">
                                            @csrf @method('delete')
                                            <button class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-600 hover:text-white hover:border-transparent">
                                                Delete
                                            </button>
                                        </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-10 text-center text-sm text-slate-400">
                                        Nothing settled yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="bg-slate-50/70 text-sm font-bold text-[#17211c]">
                                <td class="px-5 py-3" colspan="3">Total settled</td>
                                <td class="px-5 py-3 text-right">৳ {{ number_format($settled, 2) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            @if($req->admin_note)
            <div class="rounded-xl border border-amber-100 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <span class="font-semibold">Admin note:</span> {{ $req->admin_note }}
            </div>
            @endif
        </div>

        {{-- ── Right sidebar: actions ───────────────────────────────── --}}
        <aside class="space-y-5">

            {{-- Review (approver, pending/hold) --}}
            @if($canApprove && in_array($req->status, ['pending', 'hold'], true))
            <form method="post" action="{{ route('expense-requests.review', $req) }}"
                  class="space-y-3 rounded-2xl border border-slate-200/60 bg-white p-5 shadow-sm">
                @csrf
                <h2 class="text-[13px] font-bold text-[#17211c]">Review Request</h2>
                <select name="status" class="ppp-field" required>
                    <option value="approved">Approve</option>
                    <option value="hold">Hold</option>
                    <option value="rejected">Reject</option>
                </select>
                <div>
                    <input name="approved_amount" type="number" step="0.01" min="0.01"
                           value="{{ old('approved_amount', $req->total_amount) }}"
                           placeholder="Approved amount" class="ppp-field">
                    <p class="mt-1 text-[11px] text-slate-400">
                        Requested ৳ {{ number_format($req->total_amount, 2) }}. Approving credits this amount
                        straight into {{ $req->employee?->name }}'s balance as an advance.
                    </p>
                    @error('approved_amount')<p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>@enderror
                </div>
                <textarea name="admin_note" rows="3" placeholder="Note or reject reason" class="ppp-field"></textarea>
                @error('admin_note')<p class="text-[11px] text-red-500">{{ $message }}</p>@enderror
                <button class="w-full rounded-xl bg-[#287857] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f6046]">
                    Submit Review
                </button>
            </form>
            @endif

            {{-- Settle — log what was actually spent --}}
            @if($canSettle)
            <form method="post" action="{{ route('expense-requests.settle', $req) }}"
                  class="space-y-3 rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
                @csrf
                <div>
                    <h2 class="text-[13px] font-bold text-[#17211c]">Settle an Expense</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">
                        Deducts from the balance and books the cost. ৳ {{ number_format($unsettled, 2) }} left on this advance.
                    </p>
                </div>
                <select name="category" class="ppp-field" required>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" @selected(old('category') === $cat)>{{ $cat }}</option>
                    @endforeach
                </select>
                <input name="description" placeholder="What was it spent on?" required value="{{ old('description') }}" class="ppp-field">
                <div>
                    <input name="amount" type="number" step="0.01" min="0.01" placeholder="Amount (৳)" required
                           value="{{ old('amount') }}" class="ppp-field">
                    @error('amount')<p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>@enderror
                </div>
                <input name="expense_date" type="date" required max="{{ now()->toDateString() }}"
                       value="{{ old('expense_date', now()->toDateString()) }}" class="ppp-field">
                <textarea name="note" rows="2" placeholder="Optional note" class="ppp-field">{{ old('note') }}</textarea>
                <button class="w-full rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-700">
                    Settle Expense
                </button>
            </form>

            {{-- Close out the advance --}}
            <div class="space-y-3 rounded-2xl border border-slate-200/60 bg-white p-5 shadow-sm">
                <h2 class="text-[13px] font-bold text-[#17211c]">Close This Advance</h2>
                @if($unsettled > 0)
                    <p class="text-[11px] text-slate-400">
                        ৳ {{ number_format($unsettled, 2) }} of the advance is still unaccounted for.
                    </p>
                    <form method="post" action="{{ route('expense-requests.return', $req) }}"
                          onsubmit="return confirm('Return ৳{{ number_format($unsettled, 2) }} of unused advance? It will be deducted from the balance.');">
                        @csrf
                        <button class="w-full rounded-xl bg-[#17211c] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-black">
                            Return ৳ {{ number_format($unsettled, 2) }} Unused
                        </button>
                    </form>
                    <form method="post" action="{{ route('expense-requests.close', $req) }}"
                          onsubmit="return confirm('Close this request and leave ৳{{ number_format($unsettled, 2) }} in the balance?');">
                        @csrf
                        <button class="w-full rounded-xl border border-slate-200 px-4 py-2.5 text-[12px] font-semibold text-slate-600 transition hover:bg-slate-50">
                            Close &amp; keep it in the balance
                        </button>
                    </form>
                @else
                    <p class="text-[11px] text-slate-400">The whole advance is accounted for.</p>
                    <form method="post" action="{{ route('expense-requests.close', $req) }}">
                        @csrf
                        <button class="w-full rounded-xl bg-[#17211c] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-black">
                            Mark as Settled
                        </button>
                    </form>
                @endif
            </div>
            @endif

            {{-- Employee wallet snapshot --}}
            <section class="rounded-2xl border border-slate-200/60 bg-white p-5 shadow-sm">
                <h2 class="mb-3 text-[13px] font-bold text-[#17211c]">Balance</h2>
                <p class="text-[11px] text-slate-400">{{ $req->employee?->name ?? '—' }}</p>
                <p class="mt-1 text-2xl font-bold {{ (float) ($req->employee?->balance ?? 0) < 0 ? 'text-red-600' : 'text-[#17211c]' }}">
                    ৳ {{ number_format((float) ($req->employee?->balance ?? 0), 2) }}
                </p>
                <p class="mt-1 text-[11px] text-slate-400">Current wallet balance across all advances</p>
            </section>

        </aside>
    </div>
</x-app-layout>
