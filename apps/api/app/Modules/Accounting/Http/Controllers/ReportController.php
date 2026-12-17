<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Http\Requests\PeriodRequest;
use App\Modules\Accounting\Services\Overview;
use App\Modules\Accounting\Services\Statement;
use App\Modules\Accounting\Support\Money;
use App\Shared\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ReportController extends Controller
{
    public function __construct(private Statement $statement) {}

    public function incomeStatement(PeriodRequest $request): JsonResponse
    {
        return $this->respond($request, $this->statement->incomeStatement(...));
    }

    public function cashFlow(PeriodRequest $request): JsonResponse
    {
        return $this->respond($request, $this->statement->cashFlow(...));
    }

    /**
     * Month by month across the range, at most `Statement::TREND_MONTHS` months ending at `to`.
     */
    public function trend(PeriodRequest $request): JsonResponse
    {
        $from = $request->from()->copy()->startOfMonth()->max($request->to()->copy()->startOfMonth()->subMonthsNoOverflow(Statement::TREND_MONTHS - 1));

        return $this->respond($request, fn ($user, $_, $to, $currency) => ['months' => $this->statement->trend($user, $from, $to, $currency)]);
    }

    /**
     * The income statement, cash flow and the twelve months to `to`, as an A4 PDF made on the server.
     */
    public function pdf(PeriodRequest $request): Response
    {
        $user = $request->user();
        [$from, $to] = [$request->from(), $request->to()];
        $currency = Overview::currencyFor($user, $request->input('currency'));
        $wholeMonth = $from->isSameDay($from->copy()->startOfMonth()) && $to->isSameDay($from->copy()->endOfMonth());
        $decimals = Money::decimals($currency);

        $pdf = Pdf::loadView('accounting::statement', [
            'owner' => $user->name,
            'currency' => $currency,
            'period' => $wholeMonth ? $from->format('F Y') : $from->format('j M Y').' – '.$to->format('j M Y'),
            'generated' => now()->format('j F Y, g:i a'),
            'statement' => $this->statement->incomeStatement($user, $from, $to, $currency),
            'cash' => $this->statement->cashFlow($user, $from, $to, $currency),
            'months' => array_reverse($this->statement->trend($user, $to->copy()->startOfMonth()->subMonthsNoOverflow(11), $to, $currency)),
            'money' => fn (int $minor, bool $signed = false, bool $code = false): string => ($minor < 0 ? '−' : ($signed && $minor > 0 ? '+' : ''))
                .($code ? $currency.' ' : '').number_format(abs($minor) / 10 ** $decimals, $decimals),
            'rate' => fn (int $income, int $net): string => $income > 0 ? str_replace('-', '−', (string) round($net / $income * 100)).'%' : '—',
        ])->setPaper('a4');

        return $pdf->download('statement-'.($wholeMonth ? $from->format('Y-m') : $from->toDateString().'-to-'.$to->toDateString()).'.pdf');
    }

    private function respond(PeriodRequest $request, callable $report): JsonResponse
    {
        $user = $request->user();
        $currency = Overview::currencyFor($user, $request->input('currency'));

        return response()->json(['data' => [
            'currency' => $currency,
            'from' => $request->from()->toDateString(),
            'to' => $request->to()->toDateString(),
            ...$report($user, $request->from(), $request->to(), $currency),
        ]]);
    }
}
