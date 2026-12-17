<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement — {{ $period }}</title>
    {{-- Colours follow the app's tokens: charcoal neutral 850, neon green 400 as the brand mark, green 700 and red 700 for ink on paper. --}}
    <style>
        @page { margin: 16mm 16mm 22mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #171717; line-height: 1.45; }
        p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .muted { color: #767676; }
        .faint { color: #bdbdbd; }
        .num { text-align: right; white-space: nowrap; }
        .up { color: #008a2b; }
        .down { color: #b91c1c; }

        .band { margin: -16mm -16mm 0; width: 210mm; background: #242424; color: #ffffff; }
        .band td { padding: 11mm 16mm 8mm; vertical-align: bottom; }
        .brand { font-size: 10pt; font-weight: bold; letter-spacing: 0.4pt; }
        .dot { display: inline-block; width: 7pt; height: 7pt; background: #00ff4e; margin-right: 5pt; }
        .doc { font-size: 8pt; color: #9a9a9a; text-transform: uppercase; letter-spacing: 1.2pt; }
        .period { font-size: 20pt; font-weight: bold; margin-top: 2pt; }
        .strip { margin: 0 -16mm; height: 3pt; background: #00ff4e; }
        .meta { margin-top: 9pt; font-size: 8pt; color: #767676; }

        .figures { margin-top: 14pt; }
        .figures td { width: 23.5%; padding: 9pt 10pt 10pt; background: #f6f6f6; border-top: 2.5pt solid #242424; vertical-align: top; }
        .figures td.gap { width: 2%; padding: 0; background: none; border: none; }
        .figures .income { border-top-color: #00a834; }
        .figures .loss { border-top-color: #dc2626; }
        .label { font-size: 7.5pt; color: #5c5c5c; text-transform: uppercase; letter-spacing: 0.8pt; }
        .value { font-size: 13pt; font-weight: bold; margin-top: 4pt; white-space: nowrap; }
        .note { font-size: 7.5pt; margin-top: 2pt; }

        section { margin-top: 16pt; }
        tr { page-break-inside: avoid; }
        h2 { font-size: 11pt; margin: 0 0 8pt; page-break-after: avoid; }
        h2 .mark { display: inline-block; width: 3pt; height: 11pt; background: #00d641; margin-right: 6pt; }
        h3 { font-size: 7.5pt; margin: 10pt 0 2pt; text-transform: uppercase; letter-spacing: 0.8pt; color: #5c5c5c; }

        th { text-align: left; font-size: 7pt; font-weight: bold; color: #5c5c5c; text-transform: uppercase; letter-spacing: 0.5pt; padding: 4pt 6pt; background: #f6f6f6; }
        td { padding: 3.5pt 6pt; border-bottom: 0.5pt solid #ececec; vertical-align: middle; }
        tr.total td { font-weight: bold; border-top: 1pt solid #242424; border-bottom: none; padding-top: 6pt; }
        tr.empty td { color: #bdbdbd; }

        .bar { height: 5pt; background: #ececec; }
        .fill { height: 5pt; background: #3d3d3d; }
        .fill.income { background: #00d641; }

        .net { margin-top: 10pt; background: #242424; color: #ffffff; }
        .net td { padding: 8pt 10pt; border: none; font-weight: bold; }
        .net .positive { color: #00ff4e; }
        .net .negative { color: #fca5a5; }

        .compact td, .compact th { padding-left: 4pt; padding-right: 4pt; }

        footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7pt; color: #9a9a9a; border-top: 0.5pt solid #dcdcdc; padding-top: 5pt; }
        footer td { padding: 0; border: none; }
        .page:after { content: "Page " counter(page); }
    </style>
</head>
<body>
    @php
        $cell = fn (int $minor, bool $signed = false): string => $minor === 0 ? '—' : $money($minor, $signed);
        $share = fn (int $amount, int $total): int => $total > 0 ? max(0, (int) round($amount / $total * 100)) : 0;
    @endphp

    <footer>
        <table>
            <tr>
                <td>LovinceTracker · {{ $owner }} · Generated {{ $generated }} · Transfers between your own accounts are left out of the totals.</td>
                <td class="num page"></td>
            </tr>
        </table>
    </footer>

    <table class="band">
        <tr>
            <td>
                <p class="brand"><span class="dot"></span>LovinceTracker</p>
            </td>
            <td class="num">
                <p class="doc">Monthly statement</p>
                <p class="period">{{ $period }}</p>
            </td>
        </tr>
    </table>
    <div class="strip"></div>
    <p class="meta">Prepared for <strong style="color: #171717">{{ $owner }}</strong> · All amounts in {{ $currency }}</p>

    <table class="figures">
        <tr>
            <td class="income">
                <p class="label">Income</p>
                <p class="value">{{ $money($statement['income']['total'], code: true) }}</p>
            </td>
            <td class="gap"></td>
            <td>
                <p class="label">Spending</p>
                <p class="value">{{ $money($statement['expenses']['total'], code: true) }}</p>
            </td>
            <td class="gap"></td>
            <td class="{{ $statement['net'] < 0 ? 'loss' : 'income' }}">
                <p class="label">Net income</p>
                <p class="value {{ $statement['net'] < 0 ? 'down' : 'up' }}">{{ $money($statement['net'], true, true) }}</p>
            </td>
            <td class="gap"></td>
            <td>
                <p class="label">Savings rate</p>
                <p class="value">{{ $rate($statement['income']['total'], $statement['net']) }}</p>
                <p class="note muted">of income kept</p>
            </td>
        </tr>
    </table>

    <section>
        <h2><span class="mark"></span>Income statement</h2>
        @foreach (['income' => 'Income', 'expenses' => 'Spending'] as $side => $label)
            <h3>{{ $label }}</h3>
            <table>
                @forelse ($statement[$side]['categories'] as $row)
                    @php($percent = $share($row['amount'], $statement[$side]['total']))
                    <tr>
                        <td style="width: 38%">{{ $row['name'] }}</td>
                        <td style="width: 32%"><div class="bar"><div class="fill {{ $side === 'income' ? 'income' : '' }}" style="width: {{ $percent }}%"></div></div></td>
                        <td class="num muted" style="width: 10%">{{ $percent }}%</td>
                        <td class="num" style="width: 20%">{{ $money($row['amount']) }}</td>
                    </tr>
                @empty
                    <tr class="empty"><td colspan="4">Nothing recorded this period.</td></tr>
                @endforelse
                <tr class="total"><td colspan="3">Total {{ strtolower($label) }}</td><td class="num">{{ $money($statement[$side]['total']) }}</td></tr>
            </table>
        @endforeach
        <table class="net">
            <tr>
                <td>Net income</td>
                <td class="num {{ $statement['net'] < 0 ? 'negative' : 'positive' }}">{{ $money($statement['net'], true, true) }}</td>
            </tr>
        </table>
    </section>

    <section>
        <h2><span class="mark"></span>Cash flow by account</h2>
        <table class="compact">
            <thead>
                <tr>
                    <th style="width: 25%">Account</th>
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
                    @php($transfers = $row['transfers_in'] - $row['transfers_out'])
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="num {{ $row['opening'] === 0 ? 'faint' : '' }}">{{ $cell($row['opening']) }}</td>
                        <td class="num {{ $row['inflows'] ? 'up' : 'faint' }}">{{ $cell($row['inflows']) }}</td>
                        <td class="num {{ $row['outflows'] ? '' : 'faint' }}">{{ $cell($row['outflows']) }}</td>
                        <td class="num {{ $transfers ? 'muted' : 'faint' }}">{{ $cell($transfers, true) }}</td>
                        @if ($cash['adjustments'])<td class="num {{ $row['adjustments'] ? 'muted' : 'faint' }}">{{ $cell($row['adjustments'], true) }}</td>@endif
                        <td class="num {{ $row['closing'] < 0 ? 'down' : '' }}" style="font-weight: bold">{{ $money($row['closing']) }}</td>
                    </tr>
                @empty
                    <tr class="empty"><td colspan="7">No accounts in {{ $currency }}.</td></tr>
                @endforelse
                <tr class="total">
                    <td>All accounts</td>
                    <td class="num">{{ $money($cash['opening']) }}</td>
                    <td class="num up">{{ $money($cash['inflows']) }}</td>
                    <td class="num">{{ $money($cash['outflows']) }}</td>
                    <td class="num"></td>
                    @if ($cash['adjustments'])<td class="num">{{ $money($cash['adjustments'], true) }}</td>@endif
                    <td class="num">{{ $money($cash['closing']) }}</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section>
        <h2><span class="mark"></span>Twelve months</h2>
        <table>
            <thead>
                <tr><th style="width: 30%">Month</th><th class="num">Income</th><th class="num">Spending</th><th class="num">Net</th><th class="num">Saved</th></tr>
            </thead>
            <tbody>
                @foreach ($months as $row)
                    @if ($row['income'] === 0 && $row['expenses'] === 0)
                        <tr class="empty">
                            <td>{{ \Illuminate\Support\Carbon::parse($row['from'])->format('F Y') }}</td>
                            <td class="num" colspan="4">No activity</td>
                        </tr>
                    @else
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($row['from'])->format('F Y') }}</td>
                            <td class="num">{{ $cell($row['income']) }}</td>
                            <td class="num">{{ $cell($row['expenses']) }}</td>
                            <td class="num {{ $row['net'] < 0 ? 'down' : 'up' }}" style="font-weight: bold">{{ $money($row['net'], true) }}</td>
                            <td class="num muted">{{ $rate($row['income'], $row['net']) }}</td>
                        </tr>
                    @endif
                @endforeach
                @php($income = array_sum(array_column($months, 'income')))
                @php($expenses = array_sum(array_column($months, 'expenses')))
                <tr class="total">
                    <td>Twelve-month total</td>
                    <td class="num">{{ $money($income) }}</td>
                    <td class="num">{{ $money($expenses) }}</td>
                    <td class="num {{ $income - $expenses < 0 ? 'down' : 'up' }}">{{ $money($income - $expenses, true) }}</td>
                    <td class="num">{{ $rate($income, $income - $expenses) }}</td>
                </tr>
            </tbody>
        </table>
    </section>
</body>
</html>
