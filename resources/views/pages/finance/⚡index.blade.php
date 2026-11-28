<?php

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Staff;
use App\Models\Team;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Finance module (Belivya): registered income and expenses of a month,
 * indicators, a six-month chart, breakdowns by payment method and
 * category, and CSV export. Owners and admins only
 * (FinancialTransactionPolicy). All figures come from aggregate queries on
 * tenant-scoped rows; only paid transactions count as realised.
 */
new #[Title('Finance')] class extends Component
{
    use WithPagination;

    private const int PER_PAGE = 20;

    private const int CHART_MONTHS = 6;

    #[Locked]
    public Team $team;

    #[Url]
    public string $month = '';

    #[Url]
    public string $typeFilter = '';

    #[Url]
    public string $statusFilter = '';

    #[Locked]
    public ?int $transactionId = null;

    #[Locked]
    public ?int $deleteTransactionId = null;

    public string $type = 'income';

    public string $status = 'paid';

    public string $description = '';

    public string $category = '';

    public string $amount = '';

    public string $occurredOn = '';

    public string $paymentMethod = 'pix';

    public ?int $customerId = null;

    public string $customerSearch = '';

    public ?int $staffId = null;

    public string $notes = '';

    public function mount(Team $current_team): void
    {
        $this->team = $current_team->refresh();

        Gate::authorize('viewAny', [FinancialTransaction::class, $this->team]);

        if ($this->parsedMonth() === null) {
            $this->month = CarbonImmutable::now($this->team->timezone)->format('Y-m');
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['month', 'typeFilter', 'statusFilter'], true)) {
            if ($property === 'month' && $this->parsedMonth() === null) {
                $this->month = CarbonImmutable::now($this->team->timezone)->format('Y-m');
            }

            $this->resetPage();
        }
    }

    public function previousMonth(): void
    {
        $this->month = $this->monthStart()->subMonth()->format('Y-m');
        $this->resetPage();
    }

    public function nextMonth(): void
    {
        $this->month = $this->monthStart()->addMonth()->format('Y-m');
        $this->resetPage();
    }

    public function openCreateForm(string $type = 'income'): void
    {
        Gate::authorize('create', [FinancialTransaction::class, $this->team]);

        $this->resetForm();
        $this->type = TransactionType::tryFrom($type)?->value ?? TransactionType::Income->value;
        $this->paymentMethod = PaymentMethod::Pix->value;
        $this->occurredOn = CarbonImmutable::now($this->team->timezone)->format('Y-m-d');

        Flux::modal('transaction-form')->show();
    }

    public function editTransaction(int $transactionId): void
    {
        $transaction = FinancialTransaction::query()->with('customer')->findOrFail($transactionId);

        Gate::authorize('update', $transaction);

        $this->transactionId = $transaction->id;
        $this->type = $transaction->type->value;
        $this->status = $transaction->status->value;
        $this->description = $transaction->description;
        $this->category = $transaction->category;
        $this->amount = Money::toInput($transaction->amount_minor);
        $this->occurredOn = $transaction->occurred_on->format('Y-m-d');
        $this->paymentMethod = $transaction->payment_method->value ?? '';
        $this->customerId = $transaction->customer_id;
        $this->customerSearch = $transaction->customer->name ?? '';
        $this->staffId = $transaction->staff_id;
        $this->notes = $transaction->notes ?? '';
        $this->resetErrorBag();

        Flux::modal('transaction-form')->show();
    }

    public function selectCustomer(int $customerId): void
    {
        $customer = Customer::query()->findOrFail($customerId);

        $this->customerId = $customer->id;
        $this->customerSearch = $customer->name;
        unset($this->customerMatches);
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;
        $this->customerSearch = '';
        unset($this->customerMatches);
    }

    public function updatedCustomerSearch(): void
    {
        // Typing again detaches the previously selected client.
        $this->customerId = null;
        unset($this->customerMatches);
    }

    public function saveTransaction(): void
    {
        $transaction = $this->transactionId !== null ? FinancialTransaction::query()->findOrFail($this->transactionId) : null;

        $transaction === null
            ? Gate::authorize('create', [FinancialTransaction::class, $this->team])
            : Gate::authorize('update', $transaction);

        $validated = $this->validate([
            'type' => ['required', Rule::enum(TransactionType::class)],
            'status' => ['required', Rule::enum(TransactionStatus::class)],
            'description' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'string', 'max:20'],
            'occurredOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'paymentMethod' => ['nullable', Rule::enum(PaymentMethod::class)],
            'customerId' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('team_id', $this->team->id)],
            'staffId' => ['nullable', 'integer', Rule::exists('staff', 'id')->where('team_id', $this->team->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $amountMinor = Money::parseToMinor($validated['amount']);

        if ($amountMinor === null || $amountMinor <= 0 || $amountMinor > 100_000_000_00) {
            throw ValidationException::withMessages([
                'amount' => __('Enter a valid amount greater than zero, for example 150,00.'),
            ]);
        }

        $attributes = [
            'type' => TransactionType::from($validated['type']),
            'status' => TransactionStatus::from($validated['status']),
            'description' => trim($validated['description']),
            'category' => trim($validated['category']),
            'amount_minor' => $amountMinor,
            'occurred_on' => $validated['occurredOn'],
            'payment_method' => filled($validated['paymentMethod']) ? PaymentMethod::from($validated['paymentMethod']) : null,
            'customer_id' => $validated['customerId'],
            'staff_id' => $validated['staffId'],
            'notes' => filled($validated['notes']) ? $validated['notes'] : null,
        ];

        if ($transaction === null) {
            FinancialTransaction::create($attributes + ['created_by' => Auth::id()]);
        } else {
            $transaction->update($attributes);
        }

        $this->resetForm();
        $this->forgetFigures();

        Flux::modal('transaction-form')->close();
        Flux::toast(variant: 'success', text: __('Transaction saved.'));
    }

    public function markAsPaid(int $transactionId): void
    {
        $transaction = FinancialTransaction::query()->findOrFail($transactionId);

        Gate::authorize('update', $transaction);

        $transaction->update(['status' => TransactionStatus::Paid]);

        $this->forgetFigures();

        Flux::toast(variant: 'success', text: __('Transaction marked as paid.'));
    }

    public function confirmDelete(int $transactionId): void
    {
        $transaction = FinancialTransaction::query()->findOrFail($transactionId);

        Gate::authorize('delete', $transaction);

        $this->deleteTransactionId = $transaction->id;

        Flux::modal('delete-transaction')->show();
    }

    public function deleteTransaction(): void
    {
        $transaction = FinancialTransaction::query()->findOrFail($this->deleteTransactionId);

        Gate::authorize('delete', $transaction);

        $transaction->delete();

        $this->deleteTransactionId = null;
        $this->forgetFigures();

        Flux::modal('delete-transaction')->close();
        Flux::toast(variant: 'success', text: __('Transaction deleted.'));
    }

    /**
     * @return LengthAwarePaginator<int, FinancialTransaction>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        return $this->monthQuery()
            ->with(['customer:id,name', 'staff:id,name'])
            ->when(TransactionType::tryFrom($this->typeFilter), fn (Builder $query, TransactionType $type) => $query->where('type', $type))
            ->when(TransactionStatus::tryFrom($this->statusFilter), fn (Builder $query, TransactionStatus $status) => $query->where('status', $status))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Indicators of the selected month, from one grouped aggregate.
     *
     * @return array{income: int, expense: int, balance: int, receivable: int, payable: int, averageTicket: int, incomeCount: int}
     */
    #[Computed]
    public function indicators(): array
    {
        $rows = $this->monthQuery()
            ->groupBy('type', 'status')
            ->selectRaw('type, status, sum(amount_minor) as total, count(*) as quantity')
            ->get()
            ->keyBy(fn ($row) => $row->type->value.'.'.$row->status->value);

        $sum = fn (string $key): int => (int) ($rows->get($key)?->getAttribute('total') ?? 0);

        $income = $sum('income.paid');
        $expense = $sum('expense.paid');
        $incomeCount = (int) ($rows->get('income.paid')?->getAttribute('quantity') ?? 0);

        return [
            'income' => $income,
            'expense' => $expense,
            'balance' => $income - $expense,
            'receivable' => $sum('income.pending'),
            'payable' => $sum('expense.pending'),
            'averageTicket' => $incomeCount > 0 ? intdiv($income, $incomeCount) : 0,
            'incomeCount' => $incomeCount,
        ];
    }

    /**
     * Paid income and expense per month for the chart, ending at the
     * selected month: one grouped query, filled in memory.
     *
     * @return list<array{label: string, income: int, expense: int, incomePercent: int, expensePercent: int}>
     */
    #[Computed]
    public function monthlyChart(): array
    {
        $end = $this->monthStart();
        $start = $end->subMonths(self::CHART_MONTHS - 1);

        $rows = FinancialTransaction::query()
            ->paid()
            ->whereBetween('occurred_on', [$start->toDateString(), $end->endOfMonth()->toDateString()])
            ->groupByRaw("to_char(occurred_on, 'YYYY-MM'), type")
            ->selectRaw("to_char(occurred_on, 'YYYY-MM') as period, type, sum(amount_minor) as total")
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $totals[$row->getAttribute('period')][$row->type->value] = (int) $row->getAttribute('total');
        }

        $max = max(1, ...array_values(array_map(fn (array $period): int => max($period['income'] ?? 0, $period['expense'] ?? 0), $totals ?: [[]])));

        $chart = [];

        for ($cursor = $start; $cursor->lessThanOrEqualTo($end); $cursor = $cursor->addMonth()) {
            $key = $cursor->format('Y-m');
            $income = $totals[$key]['income'] ?? 0;
            $expense = $totals[$key]['expense'] ?? 0;

            $chart[] = [
                'label' => $cursor->locale(app()->getLocale())->isoFormat('MMM/YY'),
                'income' => $income,
                'expense' => $expense,
                'incomePercent' => (int) round($income / $max * 100),
                'expensePercent' => (int) round($expense / $max * 100),
            ];
        }

        return $chart;
    }

    /**
     * Paid income of the month by payment method.
     *
     * @return list<array{label: string, total: int, percent: int}>
     */
    #[Computed]
    public function incomeByMethod(): array
    {
        $rows = $this->monthQuery()
            ->income()
            ->paid()
            ->groupBy('payment_method')
            ->selectRaw('payment_method, sum(amount_minor) as total')
            ->orderByDesc('total')
            ->get();

        return $this->breakdown($rows->map(fn ($row): array => [
            'label' => $row->payment_method?->label() ?? __('Not informed'),
            'total' => (int) $row->getAttribute('total'),
        ])->all());
    }

    /**
     * Paid expenses of the month by category.
     *
     * @return list<array{label: string, total: int, percent: int}>
     */
    #[Computed]
    public function expenseByCategory(): array
    {
        $rows = $this->monthQuery()
            ->expense()
            ->paid()
            ->groupBy('category')
            ->selectRaw('category, sum(amount_minor) as total')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        return $this->breakdown($rows->map(fn ($row): array => [
            'label' => $row->category,
            'total' => (int) $row->getAttribute('total'),
        ])->all());
    }

    /**
     * Up to eight clients matching the typed name or phone.
     *
     * @return EloquentCollection<int, Customer>
     */
    #[Computed]
    public function customerMatches(): EloquentCollection
    {
        $term = trim($this->customerSearch);

        if ($this->customerId !== null || mb_strlen($term) < 2) {
            return new EloquentCollection;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return Customer::query()
            ->where(fn ($query) => $query->where('name', 'ilike', $like)->orWhere('phone', 'ilike', $like))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'phone']);
    }

    /**
     * @return EloquentCollection<int, Staff>
     */
    #[Computed]
    public function staffOptions(): EloquentCollection
    {
        return Staff::query()->orderBy('name')->get(['id', 'name']);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function categorySuggestions(): array
    {
        $used = FinancialTransaction::query()
            ->where('type', TransactionType::tryFrom($this->type) ?? TransactionType::Income)
            ->distinct()
            ->orderBy('category')
            ->limit(30)
            ->pluck('category')
            ->all();

        return array_values(array_unique([
            ...(TransactionType::tryFrom($this->type) ?? TransactionType::Income)->suggestedCategories(),
            ...$used,
        ]));
    }

    #[Computed]
    public function monthLabel(): string
    {
        return ucfirst($this->monthStart()->locale(app()->getLocale())->isoFormat('MMMM [de] YYYY'));
    }

    public function money(int $minor): string
    {
        return FinancialTransaction::money($minor, $this->team->currency);
    }

    public function exportUrl(): string
    {
        return route('finance.export', [
            'current_team' => $this->team->slug,
            'from' => $this->monthStart()->toDateString(),
            'until' => $this->monthStart()->endOfMonth()->toDateString(),
        ]);
    }

    /**
     * @param  list<array{label: string, total: int}>  $items
     * @return list<array{label: string, total: int, percent: int}>
     */
    private function breakdown(array $items): array
    {
        $sum = max(1, array_sum(array_column($items, 'total')));

        return array_map(fn (array $item): array => $item + ['percent' => (int) round($item['total'] / $sum * 100)], $items);
    }

    /**
     * @return Builder<FinancialTransaction>
     */
    private function monthQuery(): Builder
    {
        $start = $this->monthStart();

        return FinancialTransaction::query()
            ->whereBetween('occurred_on', [$start->toDateString(), $start->endOfMonth()->toDateString()]);
    }

    private function monthStart(): CarbonImmutable
    {
        return $this->parsedMonth() ?? CarbonImmutable::now($this->team->timezone)->startOfMonth();
    }

    private function parsedMonth(): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $this->month) ?: null;
    }

    private function forgetFigures(): void
    {
        unset($this->transactions, $this->indicators, $this->monthlyChart, $this->incomeByMethod, $this->expenseByCategory, $this->categorySuggestions);
    }

    private function resetForm(): void
    {
        $this->reset('transactionId', 'type', 'status', 'description', 'category', 'amount', 'occurredOn', 'paymentMethod', 'customerId', 'customerSearch', 'staffId', 'notes');
        $this->resetErrorBag();
        unset($this->customerMatches, $this->categorySuggestions);
    }
}; ?>

<section class="w-full">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Finance') }}</flux:heading>
            <flux:subheading>{{ __('Registered income and expenses, in :currency', ['currency' => $team->currency]) }}</flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            <flux:button icon="arrow-down-tray" :href="$this->exportUrl()" data-test="finance-export">{{ __('Export CSV') }}</flux:button>
            <flux:button icon="minus" wire:click="openCreateForm('expense')" data-test="add-expense-button">{{ __('New expense') }}</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="openCreateForm('income')" data-test="add-income-button">{{ __('New income') }}</flux:button>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap items-center gap-2" data-test="finance-month-nav">
        <flux:button variant="ghost" size="sm" icon="chevron-left" wire:click="previousMonth" :aria-label="__('Previous month')" />
        <flux:input wire:model.live="month" type="month" :aria-label="__('Pick a month')" class="max-w-44" data-test="finance-month-input" />
        <flux:button variant="ghost" size="sm" icon="chevron-right" wire:click="nextMonth" :aria-label="__('Next month')" />
        <flux:heading size="lg" level="2" class="ms-2">{{ $this->monthLabel }}</flux:heading>
        <flux:icon.arrow-path wire:loading wire:target="month, previousMonth, nextMonth" class="size-5 animate-spin text-zinc-500" />
    </div>

    <div wire:loading.class="opacity-60" wire:target="month, previousMonth, nextMonth">
        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3" data-test="finance-indicators">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Income received') }}</flux:text>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400" data-test="indicator-income">{{ $this->money($this->indicators['income']) }}</p>
                <flux:text size="sm" class="mt-1">{{ trans_choice(':count payment|:count payments', $this->indicators['incomeCount'], ['count' => $this->indicators['incomeCount']]) }}</flux:text>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Expenses paid') }}</flux:text>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-red-700 dark:text-red-400" data-test="indicator-expense">{{ $this->money($this->indicators['expense']) }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-champagne/50 p-5 dark:border-zinc-700 dark:bg-zinc-800">
                <flux:text>{{ __('Balance') }}</flux:text>
                <p @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-zinc-900 dark:text-white' => $this->indicators['balance'] >= 0, 'text-red-700 dark:text-red-400' => $this->indicators['balance'] < 0]) data-test="indicator-balance">{{ $this->money($this->indicators['balance']) }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('To receive (pending)') }}</flux:text>
                <p class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="indicator-receivable">{{ $this->money($this->indicators['receivable']) }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('To pay (pending)') }}</flux:text>
                <p class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="indicator-payable">{{ $this->money($this->indicators['payable']) }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Average ticket') }}</flux:text>
                <p class="mt-1 text-xl font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="indicator-ticket">{{ $this->money($this->indicators['averageTicket']) }}</p>
            </div>
        </div>

        <div class="mt-6 grid gap-4 lg:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700 lg:col-span-2" data-test="finance-chart">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg">{{ __('Last :count months', ['count' => count($this->monthlyChart)]) }}</flux:heading>
                    <div class="flex items-center gap-4 text-xs text-zinc-600 dark:text-zinc-400">
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-brand-600" aria-hidden="true"></span>{{ __('Income') }}</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-zinc-400" aria-hidden="true"></span>{{ __('Expenses') }}</span>
                    </div>
                </div>

                <div class="mt-6 flex h-48 items-end gap-3" role="img" aria-label="{{ __('Income and expenses per month') }}">
                    @foreach ($this->monthlyChart as $bar)
                        <div class="flex h-full flex-1 flex-col items-center justify-end gap-2" wire:key="chart-{{ $loop->index }}">
                            <div class="flex h-full w-full items-end justify-center gap-1">
                                <div class="w-1/2 max-w-6 rounded-t bg-brand-600" style="height: {{ max($bar['incomePercent'], $bar['income'] > 0 ? 2 : 0) }}%" title="{{ __('Income') }}: {{ $this->money($bar['income']) }}"></div>
                                <div class="w-1/2 max-w-6 rounded-t bg-zinc-400 dark:bg-zinc-500" style="height: {{ max($bar['expensePercent'], $bar['expense'] > 0 ? 2 : 0) }}%" title="{{ __('Expenses') }}: {{ $this->money($bar['expense']) }}"></div>
                            </div>
                            <span class="text-xs text-zinc-600 dark:text-zinc-400">{{ $bar['label'] }}</span>
                        </div>
                    @endforeach
                </div>

                <table class="sr-only">
                    <caption>{{ __('Income and expenses per month') }}</caption>
                    <thead><tr><th>{{ __('Month') }}</th><th>{{ __('Income') }}</th><th>{{ __('Expenses') }}</th></tr></thead>
                    <tbody>
                        @foreach ($this->monthlyChart as $bar)
                            <tr><td>{{ $bar['label'] }}</td><td>{{ $this->money($bar['income']) }}</td><td>{{ $this->money($bar['expense']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="space-y-6 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div data-test="income-by-method">
                    <flux:heading size="sm">{{ __('Income by payment method') }}</flux:heading>
                    @forelse ($this->incomeByMethod as $item)
                        <div class="mt-3">
                            <div class="flex justify-between text-sm"><span class="text-zinc-700 dark:text-zinc-300">{{ $item['label'] }}</span><span class="tabular-nums text-zinc-900 dark:text-white">{{ $this->money($item['total']) }}</span></div>
                            <div class="mt-1 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-1.5 rounded-full bg-brand-500" style="width: {{ $item['percent'] }}%"></div></div>
                        </div>
                    @empty
                        <flux:text class="mt-2" size="sm">{{ __('No income received this month.') }}</flux:text>
                    @endforelse
                </div>

                <div data-test="expense-by-category">
                    <flux:heading size="sm">{{ __('Expenses by category') }}</flux:heading>
                    @forelse ($this->expenseByCategory as $item)
                        <div class="mt-3">
                            <div class="flex justify-between text-sm"><span class="text-zinc-700 dark:text-zinc-300">{{ $item['label'] }}</span><span class="tabular-nums text-zinc-900 dark:text-white">{{ $this->money($item['total']) }}</span></div>
                            <div class="mt-1 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-1.5 rounded-full bg-zinc-400" style="width: {{ $item['percent'] }}%"></div></div>
                        </div>
                    @empty
                        <flux:text class="mt-2" size="sm">{{ __('No expenses paid this month.') }}</flux:text>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="mt-8 flex flex-wrap items-end justify-between gap-4">
            <flux:heading size="lg">{{ __('Transactions') }}</flux:heading>
            <div class="grid w-full grid-cols-2 gap-3 sm:w-auto sm:min-w-96">
                <flux:select wire:model.live="typeFilter" :aria-label="__('Filter by type')" data-test="finance-type-filter">
                    <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                    @foreach (TransactionType::cases() as $case)
                        <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="statusFilter" :aria-label="__('Filter by status')" data-test="finance-status-filter">
                    <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                    @foreach (TransactionStatus::cases() as $case)
                        <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        </div>

        <div class="mt-4">
            @if ($this->transactions->isEmpty())
                <div class="rounded-xl border border-zinc-200 px-6 py-12 text-center dark:border-zinc-700" data-test="finance-empty-state">
                    <flux:heading>{{ __('No transactions in this period') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Register payments received and expenses paid to follow your results.') }}</flux:text>
                </div>
            @else
                <flux:table :paginate="$this->transactions">
                    <flux:table.columns>
                        <flux:table.column>{{ __('Date') }}</flux:table.column>
                        <flux:table.column>{{ __('Description') }}</flux:table.column>
                        <flux:table.column>{{ __('Category') }}</flux:table.column>
                        <flux:table.column>{{ __('Method') }}</flux:table.column>
                        <flux:table.column>{{ __('Status') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Amount') }}</flux:table.column>
                        <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->transactions as $transaction)
                            <flux:table.row :key="$transaction->id" data-test="transaction-row">
                                <flux:table.cell class="whitespace-nowrap">{{ $transaction->occurred_on->isoFormat('L') }}</flux:table.cell>
                                <flux:table.cell>
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $transaction->description }}</span>
                                    @if ($transaction->customer)
                                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $transaction->customer->name }}</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>{{ $transaction->category }}</flux:table.cell>
                                <flux:table.cell>{{ $transaction->payment_method?->label() ?? '-' }}</flux:table.cell>
                                <flux:table.cell>
                                    <flux:badge size="sm" :color="$transaction->status === TransactionStatus::Paid ? 'lime' : 'amber'">{{ $transaction->status->label() }}</flux:badge>
                                </flux:table.cell>
                                <flux:table.cell align="end" @class(['whitespace-nowrap font-medium tabular-nums', 'text-emerald-700 dark:text-emerald-400' => $transaction->type === TransactionType::Income, 'text-red-700 dark:text-red-400' => $transaction->type === TransactionType::Expense])>
                                    {{ $transaction->type === TransactionType::Expense ? '-' : '+' }} {{ $transaction->formattedAmount($team->currency) }}
                                </flux:table.cell>
                                <flux:table.cell align="end" class="whitespace-nowrap">
                                    @if ($transaction->status === TransactionStatus::Pending)
                                        <flux:tooltip :content="__('Mark as paid')">
                                            <flux:button variant="ghost" size="sm" icon="check" wire:click="markAsPaid({{ $transaction->id }})" :aria-label="__('Mark as paid')" data-test="transaction-mark-paid" />
                                        </flux:tooltip>
                                    @endif
                                    <flux:tooltip :content="__('Edit')">
                                        <flux:button variant="ghost" size="sm" icon="pencil" wire:click="editTransaction({{ $transaction->id }})" :aria-label="__('Edit')" data-test="transaction-edit" />
                                    </flux:tooltip>
                                    <flux:tooltip :content="__('Delete')">
                                        <flux:button variant="ghost" size="sm" icon="trash" wire:click="confirmDelete({{ $transaction->id }})" :aria-label="__('Delete')" data-test="transaction-delete" />
                                    </flux:tooltip>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </div>
    </div>

    <flux:modal name="transaction-form" :show="$errors->isNotEmpty()" focusable class="w-full max-w-xl">
        <form wire:submit="saveTransaction" class="space-y-6">
            <div>
                <flux:heading size="lg">
                    @if ($transactionId !== null)
                        {{ __('Edit transaction') }}
                    @else
                        {{ $type === 'expense' ? __('New expense') : __('New income') }}
                    @endif
                </flux:heading>
                <flux:subheading>{{ __('Only paid transactions count in the indicators.') }}</flux:subheading>
            </div>

            <div class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model.live="type" :label="__('Type')" data-test="transaction-type">
                        @foreach (TransactionType::cases() as $case)
                            <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="status" :label="__('Status')" data-test="transaction-status">
                        @foreach (TransactionStatus::cases() as $case)
                            <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:input wire:model="description" :label="__('Description')" required :placeholder="$type === 'expense' ? __('e.g. Supplier invoice') : __('e.g. Facial cleansing')" data-test="transaction-description" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <flux:input wire:model="category" :label="__('Category')" required list="category-suggestions" autocomplete="off" data-test="transaction-category" />
                        <datalist id="category-suggestions">
                            @foreach ($this->categorySuggestions as $suggestion)
                                <option value="{{ $suggestion }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <flux:input wire:model="amount" :label="__('Amount')" required inputmode="decimal" placeholder="150,00" data-test="transaction-amount" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="occurredOn" type="date" :label="__('Date')" required data-test="transaction-date" />
                    <flux:select wire:model="paymentMethod" :label="__('Payment method')" data-test="transaction-method">
                        <flux:select.option value="">{{ __('Not informed') }}</flux:select.option>
                        @foreach (PaymentMethod::cases() as $case)
                            <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                @if ($type === 'income')
                    <div class="relative">
                        <flux:input wire:model.live.debounce.300ms="customerSearch" :label="__('Client (optional)')" :placeholder="__('Type the name or phone')" autocomplete="off" data-test="transaction-customer-search" />
                        @if ($customerId !== null)
                            <div class="mt-2 flex items-center gap-2 text-sm text-emerald-700 dark:text-emerald-400">
                                <flux:icon.check-circle class="size-4" /> {{ __('Client linked') }}
                                <flux:button size="xs" variant="ghost" wire:click="clearCustomer">{{ __('Remove') }}</flux:button>
                            </div>
                        @elseif ($this->customerMatches->isNotEmpty())
                            <ul class="absolute z-30 mt-1 w-full overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900" role="listbox">
                                @foreach ($this->customerMatches as $match)
                                    <li>
                                        <button type="button" wire:click="selectCustomer({{ $match->id }})" class="w-full px-3 py-2 text-left text-sm hover:bg-zinc-50 focus:bg-zinc-50 focus:outline-none dark:hover:bg-zinc-800" data-test="transaction-customer-option">
                                            <span class="font-medium text-zinc-900 dark:text-white">{{ $match->name }}</span>
                                            @if ($match->phone)
                                                <span class="text-zinc-500 dark:text-zinc-400">{{ $match->phone }}</span>
                                            @endif
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <flux:error name="customerId" />
                    </div>
                @endif

                <flux:select wire:model="staffId" :label="__('Professional (optional)')" data-test="transaction-staff">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($this->staffOptions as $staffOption)
                        <flux:select.option value="{{ $staffOption->id }}">{{ $staffOption->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:textarea wire:model="notes" :label="__('Notes')" rows="2" />
            </div>

            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="transaction-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delete-transaction" focusable class="max-w-lg">
        <form wire:submit="deleteTransaction" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete transaction') }}</flux:heading>
                <flux:subheading>{{ __('This removes the transaction from the reports. This cannot be undone.') }}</flux:subheading>
            </div>
            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" type="submit" data-test="transaction-delete-confirm">{{ __('Delete') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
