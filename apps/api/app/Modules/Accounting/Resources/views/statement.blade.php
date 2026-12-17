<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement — {{ $period }}</title>
    <style>
        @page { margin: 18mm 16mm 20mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1c1917; line-height: 1.4; }
        h1 { font-size: 18pt; margin: 0; }
        h2 { font-size: 11.5pt; margin: 0 0 6pt; padding-bottom: 4pt; border-bottom: 1pt solid #1c1917; }
        h3 { font-size: 9.5pt; margin: 8pt 0 3pt; text-transform: uppercase; letter-spacing: 0.5pt; color: #57534e; }
        p { margin: 0; }
        .muted { color: #78716c; }
        .meta { margin-top: 3pt; }
        section { margin-top: 16pt; page-break-inside: avoid; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-weight: bold; font-size: 8pt; color: #57534e; padding: 4pt 6pt; border-bottom: 0.75pt solid #a8a29e; }
        td { padding: 3.5pt 6pt; border-bottom: 0.5pt solid #e7e5e4; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .total td { font-weight: bold; border-top: 0.75pt solid #1c1917; border-bottom: none; }
        .negative { color: #b91c1c; }
        .figures td { width: 25%; padding: 8pt; border: 0.75pt solid #e7e5e4; }
        .figures .label { font-size: 8pt; color: #57534e; }
        .figures .value { font-size: 12pt; font-weight: bold; margin-top: 2pt; white-space: nowrap; }
        .wide td, .wide th { padding-left: 4pt; padding-right: 4pt; font-size: 8.5pt; }
        footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #a8a29e; }
    </style>
</head>
<body>
    <footer>{{ $owner }} · Statement for {{ $period }} · Generated {{ $generated }}. Transfers between your own accounts are left out of the totals.</footer>

    <header>
        <h1>Statement</h1>
        <p class="meta"><strong>{{ $period }}</strong> <span class="muted">· {{ $owner }} · Amounts in {{ $currency }}</span></p>
    </header>

    <section>
        <table class="figures">
            <tr>
                <td><p class="label">Income</p><p class="value">{{ $money($statement['income']['total'], code: true) }}</p></td>
                <td><p class="label">Spending</p><p class="value">{{ $money($statement['expenses']['total'], code: true) }}</p></td>
                <td><p class="label">Net income</p><p class="value @if ($statement['net'] < 0) negative @endif">{{ $money($statement['net'], true, true) }}</p></td>
                <td><p class="label">Savings rate</p><p class="value">{{ $rate($statement['income']['total'], $statement['net']) }}</p></td>
            </tr>
        </table>
    </section>

    <section>
        <h2>Income statement</h2>
        @foreach (['income' => 'Income', 'expenses' => 'Spending'] as $side => $label)
            <h3>{{ $label }}</h3>
            <table>
                @forelse ($statement[$side]['categories'] as $row)
                    <tr>
                        <td style="width: 60%">{{ $row['name'] }}</td>
                        <td class="num muted" style="width: 15%">{{ $statement[$side]['total'] > 0 ? round($row['amount'] / $statement[$side]['total'] * 100) : 0 }}%</td>
                        <td class="num">{{ $money($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td class="muted" colspan="3">Nothing recorded this period.</td></tr>
                @endforelse
                <tr class="total"><td colspan="2">Total {{ strtolower($label) }}</td><td class="num">{{ $money($statement[$side]['total']) }}</td></tr>
            </table>
        @endforeach
        <table style="margin-top: 8pt">
            <tr class="total"><td>Net income</td><td class="num">{{ $money($statement['net'], true) }}</td></tr>
        </table>
    </section>

    <section>
        <h2>Cash flow</h2>
        <table class="wide">
            <thead>
                <tr>
                    <th style="width: 24%">Account</th>
                    <th class="num">Opening</th>
                    <th class="num">In</th>
                    <th class="num">Out</th>
                    <th class="num">Transfers</th>
                    @if ($cash['adjustments'])<th class="num">Adjusted</th>@endif
                    <th class="num">Closing</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($cash['accounts'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="num">{{ $money($row['opening']) }}</td>
                        <td class="num">{{ $money($row['inflows']) }}</td>
                        <td class="num">{{ $money($row['outflows']) }}</td>
                        <td class="num muted">{{ $money($row['transfers_in'] - $row['transfers_out'], true) }}</td>
                        @if ($cash['adjustments'])<td class="num muted">{{ $money($row['adjustments'], true) }}</td>@endif
                        <td class="num">{{ $money($row['closing']) }}</td>
                    </tr>
                @empty
                    <tr><td class="muted" colspan="7">No accounts in {{ $currency }}.</td></tr>
                @endforelse
                <tr class="total">
                    <td>All accounts</td>
                    <td class="num">{{ $money($cash['opening']) }}</td>
                    <td class="num">{{ $money($cash['inflows']) }}</td>
                    <td class="num">{{ $money($cash['outflows']) }}</td>
                    <td class="num"></td>
                    @if ($cash['adjustments'])<td class="num">{{ $money($cash['adjustments'], true) }}</td>@endif
                    <td class="num">{{ $money($cash['closing']) }}</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section>
        <h2>Twelve months</h2>
        <table>
            <thead>
                <tr><th>Month</th><th class="num">Income</th><th class="num">Spending</th><th class="num">Net</th><th class="num">Saved</th></tr>
            </thead>
            <tbody>
                @foreach ($months as $row)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($row['from'])->format('F Y') }}</td>
                        <td class="num">{{ $money($row['income']) }}</td>
                        <td class="num">{{ $money($row['expenses']) }}</td>
                        <td class="num @if ($row['net'] < 0) negative @endif">{{ $money($row['net'], true) }}</td>
                        <td class="num muted">{{ $rate($row['income'], $row['net']) }}</td>
                    </tr>
                @endforeach
                @php($income = array_sum(array_column($months, 'income')))
                @php($expenses = array_sum(array_column($months, 'expenses')))
                <tr class="total">
                    <td>Total</td>
                    <td class="num">{{ $money($income) }}</td>
                    <td class="num">{{ $money($expenses) }}</td>
                    <td class="num">{{ $money($income - $expenses, true) }}</td>
                    <td class="num">{{ $rate($income, $income - $expenses) }}</td>
                </tr>
            </tbody>
        </table>
    </section>
</body>
</html>
