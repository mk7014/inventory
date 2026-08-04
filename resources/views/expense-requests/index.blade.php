<x-app-layout title="Expense Requests">
    @include('partials.page-header', [
        'title'    => 'Expense Requests',
        'subtitle' => 'Request expense money, get it approved into your balance, then settle it with real expenses',
        'actions'  => auth()->user()->can('expense_requests.create')
            ? '<a href="'.route('expense-requests.create').'"
                  class="inline-flex items-center gap-1.5 rounded-xl bg-[#287857] px-4 py-2.5 text-[12px]
                         font-semibold text-white shadow-sm transition hover:bg-[#1f6046]">
                   <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                       <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                   </svg>
                   New Request
               </a>'
            : null,
    ])

    {{-- ── Summary tiles ────────────────────────────────────────────── --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="stat-card rounded-2xl border border-amber-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-amber-600">Awaiting Approval</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">{{ number_format($stats['pending']) }}</p>
            <p class="mt-1 text-xs text-slate-400">Pending review</p>
        </div>
        <div class="stat-card rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-emerald-600">Open Advances</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">{{ number_format($stats['open']) }}</p>
            <p class="mt-1 text-xs text-slate-400">Approved, not yet settled</p>
        </div>
        <div class="stat-card rounded-2xl border border-sky-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-sky-600">Total Advanced</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">৳ {{ number_format($stats['advanced'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-400">Money released into wallets</p>
        </div>
        <div class="stat-card rounded-2xl border border-rose-100 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-widest text-rose-600">Unsettled</p>
            <p class="mt-2 text-2xl font-bold text-[#17211c]">৳ {{ number_format($stats['unsettled'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-400">Still to be spent or returned</p>
        </div>
    </div>

    {{-- ── Filters ──────────────────────────────────────────────────── --}}
    <form method="get" class="mb-4 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200/60 bg-white px-5 py-4 shadow-sm">
        @if($canApprove)
        <div class="min-w-40">
            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Employee</label>
            <select name="employee_id" class="ppp-field">
                <option value="">All employees</option>
                @foreach($employees as $emp)
                    <option value="{{ $emp->id }}" @selected(request('employee_id') == $emp->id)>{{ $emp->name }}</option>
                @endforeach
            </select>
        </div>
        @endif
        <div class="min-w-36">
            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Status</label>
            <select name="status" class="ppp-field">
                <option value="">All</option>
                @foreach(['pending','approved','settled','hold','rejected'] as $st)
                    <option value="{{ $st }}" @selected(request('status') === $st)>{{ ucfirst($st) }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-32">
            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-400">From</label>
            <input type="date" name="from" value="{{ request('from') }}" class="ppp-field">
        </div>
        <div class="min-w-32">
            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-slate-400">To</label>
            <input type="date" name="to" value="{{ request('to') }}" class="ppp-field">
        </div>
        <button class="rounded-xl bg-slate-800 px-5 py-2.5 text-[12px] font-semibold text-white transition hover:bg-slate-900">Filter</button>
        @if(request()->hasAny(['from','to','status','employee_id']))
            <a href="{{ route('expense-requests.index') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-[12px] font-semibold text-slate-500 transition hover:bg-slate-50">Clear</a>
        @endif
    </form>

    {{-- ── List ─────────────────────────────────────────────────────── --}}
    <div class="rounded-2xl border border-slate-200/60 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="text-[13px] font-bold text-[#17211c]">Requests</h2>
            <p class="mt-0.5 text-[11px] text-slate-400">{{ $requests->total() }} record(s)</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-240 text-left text-sm">
                <thead class="bg-slate-50/70">
                    <tr class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                        <th class="px-5 py-3">Request</th>
                        @if($canApprove)<th class="px-5 py-3">Employee</th>@endif
                        <th class="px-5 py-3">Purpose</th>
                        <th class="px-5 py-3 text-right">Requested</th>
                        <th class="px-5 py-3 text-right">Approved</th>
                        <th class="px-5 py-3 text-right">Settled</th>
                        <th class="px-5 py-3 text-right">Unsettled</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($requests as $req)
                        @php $unsettled = $req->unsettledAmount(); @endphp
                        <tr class="tbl-row">
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="font-semibold text-slate-800">{{ $req->request_number }}</span>
                                <span class="block text-[11px] text-slate-400">{{ $req->requested_at?->format('d M Y') }}</span>
                            </td>
                            @if($canApprove)<td class="px-5 py-3 text-slate-600">{{ $req->employee?->name ?? '—' }}</td>@endif
                            <td class="px-5 py-3 text-slate-700">
                                {{ $req->purpose }}
                                <span class="block text-[11px] text-slate-400">{{ $req->items_count }} line(s)</span>
                            </td>
                            <td class="px-5 py-3 text-right text-slate-600">৳ {{ number_format($req->total_amount, 2) }}</td>
                            <td class="px-5 py-3 text-right font-semibold text-emerald-700">
                                {{ $req->approved_amount === null ? '—' : '৳ '.number_format($req->approved_amount, 2) }}
                            </td>
                            <td class="px-5 py-3 text-right text-rose-600">৳ {{ number_format($req->settled_amount, 2) }}</td>
                            <td class="px-5 py-3 text-right {{ $unsettled > 0 ? 'font-semibold text-amber-600' : 'text-slate-400' }}">
                                ৳ {{ number_format($unsettled, 2) }}
                            </td>
                            <td class="px-5 py-3">@include('partials.status', ['status' => $req->status])</td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('expense-requests.show', $req) }}"
                                   class="rounded-lg border border-slate-200 px-3 py-1.5 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-50">
                                    View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canApprove ? 9 : 8 }}" class="px-5 py-10 text-center text-sm text-slate-400">
                                No expense requests yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
        <div class="border-t border-slate-100 px-5 py-3">{{ $requests->links() }}</div>
        @endif
    </div>
</x-app-layout>
