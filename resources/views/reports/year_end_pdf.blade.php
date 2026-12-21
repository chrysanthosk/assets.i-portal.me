{{-- Printed by dompdf (App\Support\YearEndPack): plain tables, no flexbox, no app CSS. --}}
@php
    $m = fn ($n) => number_format((float) $n, 2);
    $pct = fn ($v) => $v === null ? '—' : number_format($v, 2).'%';
    $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $t = $report['totals'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Year-end summary {{ $year }}</title>
<style>
    @page { margin: 16mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #1f2937; }
    h1 { font-size: 17px; margin: 0 0 2px; }
    h2 { font-size: 11px; margin: 16px 0 4px; page-break-after: avoid; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 5px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
    th { background: #f3f4f6; font-size: 8px; }
    tr { page-break-inside: avoid; }
    .n { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; border-top: 1px solid #6b7280; }
</style>
</head>
<body>
    <h1>Year-end summary {{ $year }}</h1>
    <div class="muted">
        {{ $property ? $property->name.'. ' : '' }}{{ $countries ? 'Properties in: '.implode(', ', $countries).'. ' : '' }}Amounts in {{ $base }}. Rent is counted {{ $basis === 'due' ? 'in the month it was due' : 'on the date it was received' }}.
        Prepared {{ now()->format('d/m/Y') }}.
    </div>
    @if($report['unknownCurrencies'])
        <div><strong>No exchange rate is set for {{ implode(', ', $report['unknownCurrencies']) }}: check those amounts.</strong></div>
    @endif

    <h2>Profit and loss per property</h2>
    <table>
        <tr><th>Property</th><th class="n">Rent received</th><th class="n">Expenses</th><th class="n">Net</th></tr>
        @foreach($report['rows'] as $r)
            <tr><td>{{ $r['asset'] }}</td><td class="n">{{ $m($r['income']) }}</td><td class="n">{{ $m($r['expenses']) }}</td><td class="n">{{ $m($r['net']) }}</td></tr>
        @endforeach
        <tr class="total"><td>Total</td><td class="n">{{ $m($t['income']) }}</td><td class="n">{{ $m($t['expenses']) }}</td><td class="n">{{ $m($t['net']) }}</td></tr>
    </table>

    <h2>By month</h2>
    <table>
        <tr><th>Month</th><th class="n">Rent received</th><th class="n">Expenses</th><th class="n">Net</th></tr>
        @foreach($report['months'] as $i => $mo)
            <tr><td>{{ $months[$i - 1] }}</td><td class="n">{{ $m($mo['income']) }}</td><td class="n">{{ $m($mo['expenses']) }}</td><td class="n">{{ $m($mo['income'] - $mo['expenses']) }}</td></tr>
        @endforeach
    </table>

    @if($expensesByCategory->isNotEmpty())
    <h2>Expenses by category</h2>
    <table>
        <tr><th>Category</th><th class="n">Amount</th></tr>
        @foreach($expensesByCategory as $category => $sum)
            <tr><td>{{ $category }}</td><td class="n">{{ $m($sum) }}</td></tr>
        @endforeach
    </table>
    @if($missingReceipts)<div class="muted">{{ $missingReceipts }} expense(s) have no receipt on file.</div>@endif
    @endif

    <h2>Deposits held on {{ \Carbon\Carbon::parse($depositsAsOf)->format('d/m/Y') }}</h2>
    @if($deposits->isEmpty())
        <div class="muted">None.</div>
    @else
    <table>
        <tr><th>Property</th><th>Tenant</th><th>Received</th><th class="n">Amount</th></tr>
        @foreach($deposits as $d)
            <tr><td>{{ $d->asset?->name }}</td><td>{{ $d->tenant_name ?: '—' }}</td><td>{{ $d->deposit_received_on?->format('d/m/Y') ?? '—' }}</td><td class="n">{{ $d->currency }} {{ $m($d->deposit_amount) }}</td></tr>
        @endforeach
    </table>
    @endif

    @if($yield['rows'])
    <h2>Yield</h2>
    <table>
        <tr><th>Property</th><th class="n">Purchase price</th><th class="n">Rent / year</th><th class="n">Gross on price</th><th class="n">Net {{ $year }}</th><th class="n">Net on price</th></tr>
        @foreach($yield['rows'] as $y)
            <tr><td>{{ $y['asset'] }}</td><td class="n">{{ $y['price'] === null ? '—' : $m($y['price']) }}</td><td class="n">{{ $m($y['contracted']) }}</td><td class="n">{{ $pct($y['gross_on_price']) }}</td><td class="n">{{ $m($y['net']) }}</td><td class="n">{{ $pct($y['net_on_price']) }}</td></tr>
        @endforeach
    </table>
    <div class="muted">Rent / year is what the agreements in force on {{ now()->format('d/m/Y') }} bring in over a full year.</div>
    @endif
</body>
</html>
