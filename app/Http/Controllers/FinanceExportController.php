<?php

namespace App\Http\Controllers;

use App\Models\FinancialTransaction;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance report export (Belivya finance module): the transactions of a
 * date range as CSV (semicolon separated, UTF-8 with BOM, so it opens
 * correctly in Excel configured for pt-BR). Runs behind
 * EnsureTeamMembership, so the tenant scope is active; owners and admins
 * only (FinancialTransactionPolicy).
 */
class FinanceExportController extends Controller
{
    public function __invoke(Request $request, Team $current_team): StreamedResponse
    {
        Gate::authorize('viewAny', [FinancialTransaction::class, $current_team]);

        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Both dates passed date_format:Y-m-d validation above.
        $from = CarbonImmutable::parse($validated['from'])->startOfDay();
        $until = CarbonImmutable::parse($validated['until'])->startOfDay();

        abort_if($from->diffInDays($until) > 366, 422, __('Choose a period of up to one year.'));

        $filename = sprintf('belivya-financeiro-%s-a-%s.csv', $from->format('Y-m-d'), $until->format('Y-m-d'));

        return response()->streamDownload(function () use ($from, $until): void {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                __('Date'), __('Type'), __('Status'), __('Category'), __('Description'),
                __('Client'), __('Professional'), __('Method'), __('Amount'),
            ], ';');

            FinancialTransaction::query()
                ->with(['customer:id,name', 'staff:id,name'])
                ->whereBetween('occurred_on', [$from->toDateString(), $until->toDateString()])
                ->orderBy('occurred_on')
                ->orderBy('id')
                ->chunk(500, function ($transactions) use ($out): void {
                    foreach ($transactions as $transaction) {
                        fputcsv($out, [
                            $transaction->occurred_on->format('d/m/Y'),
                            $transaction->type->label(),
                            $transaction->status->label(),
                            $this->safeCell($transaction->category),
                            $this->safeCell($transaction->description),
                            $this->safeCell($transaction->customer->name ?? ''),
                            $this->safeCell($transaction->staff->name ?? ''),
                            $transaction->payment_method?->label() ?? '',
                            number_format($transaction->amount_minor / 100, 2, ',', ''),
                        ], ';');
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Neutralise spreadsheet formula injection: cells starting with a
     * formula trigger are prefixed with an apostrophe (OWASP CSV injection).
     */
    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
