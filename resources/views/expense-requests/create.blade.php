<x-app-layout title="New Expense Request">
    @include('partials.page-header', [
        'title'    => 'New Expense Request',
        'subtitle' => 'Ask for expense money — once approved the amount lands in your balance, and you settle it with real expenses afterwards',
    ])

    <form method="post" action="{{ route('expense-requests.store') }}" id="expenseRequestForm"
          class="space-y-6 rounded-2xl border border-slate-200/60 bg-white p-5 shadow-sm">
        @csrf

        {{-- ── Header fields ────────────────────────────────────── --}}
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                    Purpose <span class="text-red-400">*</span>
                </label>
                <input name="purpose" required value="{{ old('purpose') }}"
                       placeholder="e.g. Delivery &amp; packaging costs for this week"
                       class="ppp-field">
                @error('purpose')<p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wider text-slate-400">Needed By</label>
                <input name="needed_by" type="date" value="{{ old('needed_by') }}" class="ppp-field">
            </div>
        </div>

        {{-- ── Estimated expense lines ──────────────────────────── --}}
        <div>
            <div class="mb-3 flex items-center justify-between">
                <div>
                    <h2 class="text-[13px] font-bold text-[#17211c]">Expense Lines</h2>
                    <p class="mt-0.5 text-[11px] text-slate-400">What the money is for — estimates are fine, you settle the real amounts later</p>
                </div>
                <button type="button" id="addLine"
                        class="rounded-lg border border-[#287857] px-3 py-1.5 text-[12px] font-semibold
                               text-[#287857] transition-all duration-200 hover:bg-[#287857] hover:text-white">
                    + Add Line
                </button>
            </div>
            <div class="overflow-x-auto rounded-xl border border-slate-200/60">
                <table class="w-full min-w-150 text-left text-sm">
                    <thead class="bg-slate-50/80">
                        <tr class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Description</th>
                            <th class="px-4 py-3">Estimated Amount</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody id="lineBody" class="divide-y divide-slate-100"></tbody>
                </table>
                <div id="emptyMsg" class="px-5 py-4 text-[12px] text-slate-400">
                    No lines added. Click "+ Add Line" to add one.
                </div>
            </div>
            @error('items')<p class="mt-1 text-[11px] text-red-500">{{ $message }}</p>@enderror
        </div>

        {{-- ── Total + submit ───────────────────────────────────── --}}
        <div class="flex flex-col gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Total Requested</p>
                <p id="grandTotal" class="text-2xl font-bold text-[#17211c]">৳ 0.00</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('expense-requests.index') }}"
                   class="rounded-xl border border-slate-200 px-5 py-2.5 text-[12px] font-semibold text-slate-500 transition hover:bg-slate-50">
                    Cancel
                </a>
                <button class="rounded-xl bg-[#287857] px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-[#1f6046]">
                    Submit Request
                </button>
            </div>
        </div>
    </form>

    @push('scripts')
    <script>
        let rowIndex = 0;
        const money = v => '৳ ' + Number(v || 0).toFixed(2);
        const categories = @json($categories);

        function categoryOptions() {
            return categories.map(c => `<option value="${c}">${c}</option>`).join('');
        }

        function recalc() {
            let total = 0;
            $('#lineBody .line-row').each(function () {
                total += Number($(this).find('.line-amount').val() || 0);
            });
            $('#grandTotal').text(money(total));
        }

        function updateEmptyMsg() {
            $('#emptyMsg').toggle($('#lineBody .line-row').length === 0);
        }

        function addLine() {
            const idx = rowIndex++;
            $('#lineBody').append(`
                <tr class="line-row">
                    <td class="px-3 py-2.5">
                        <select name="items[${idx}][category]" class="ppp-field" required>
                            ${categoryOptions()}
                        </select>
                    </td>
                    <td class="px-3 py-2.5">
                        <input name="items[${idx}][description]" type="text" class="ppp-field"
                               placeholder="e.g. CNG fare to warehouse" required>
                    </td>
                    <td class="px-3 py-2.5">
                        <input name="items[${idx}][amount]" type="number" min="0.01" step="0.01"
                               class="ppp-field line-amount" placeholder="0.00" required>
                    </td>
                    <td class="px-3 py-2.5">
                        <button type="button"
                                class="remove-line rounded-lg border border-red-200 px-2.5 py-1.5
                                       text-xs font-medium text-red-600 transition-colors hover:bg-red-50">
                            Remove
                        </button>
                    </td>
                </tr>
            `);
            updateEmptyMsg();
            recalc();
        }

        $('#addLine').on('click', addLine);
        $('#lineBody').on('input', '.line-amount', recalc);
        $('#lineBody').on('click', '.remove-line', function () {
            $(this).closest('.line-row').remove();
            updateEmptyMsg();
            recalc();
        });

        $('#expenseRequestForm').on('submit', function (e) {
            if ($('#lineBody .line-row').length === 0) {
                e.preventDefault();
                alert('Please add at least one expense line before submitting.');
            }
        });

        // Start with one row ready to fill in.
        addLine();
    </script>
    @endpush
</x-app-layout>
