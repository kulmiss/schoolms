{{--
    Our invoice or receipt to a school (D164). $d = [kind: invoice|receipt, title, number, issued, due, period, seller: [...],
    buyer: [...], lines: [[label, quantity, unit, amount]], subtotal, tax_label, tax, total, status, paid: null|[receipt, on, method,
    reference], void: null|reason]. Every value is escaped.
--}}
<style>
    body { font-family: dejavusans; color: #111827; font-size: 10pt; }
    .brand { font-weight: bold; color: #1e40af; font-size: 16pt; }
    .title { font-weight: bold; font-size: 15pt; letter-spacing: 1pt; }
    .muted { color: #4b5563; }
    .box td { vertical-align: top; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 6mm; }
    table.lines th { text-align: left; border-bottom: 0.4mm solid #111827; padding: 1.5mm 1mm; font-size: 9pt; }
    table.lines td { padding: 1.5mm 1mm; border-bottom: 0.2mm solid #9ca3af; }
    .num { text-align: right; white-space: nowrap; }
    .sum td { border-bottom: none; }
    .total td { font-weight: bold; font-size: 11pt; border-top: 0.4mm solid #111827; border-bottom: none; }
    .stamp { font-weight: bold; border: 0.6mm solid; padding: 1.5mm; text-align: center; margin: 4mm 0; }
</style>
<table width="100%" style="border-bottom: 1mm solid #1e40af; padding-bottom: 3mm;"><tr>
    <td>
        <div class="brand">{{ $d['seller']['name'] }}</div>
        @foreach (['address', 'email', 'phone'] as $field)
            @if (($d['seller'][$field] ?? '') !== '')<div class="muted">{{ $d['seller'][$field] }}</div>@endif
        @endforeach
        @if (($d['seller']['tax_id'] ?? '') !== '')<div class="muted">{{ __('Tax number') }}: {{ $d['seller']['tax_id'] }}</div>@endif
    </td>
    <td style="text-align: right;">
        <div class="title">{{ $d['title'] }}</div>
        <div>{{ $d['number'] }}</div>
        <div class="muted">{{ __('Date') }}: {{ $d['issued'] }}</div>
        @if ($d['kind'] === 'invoice')<div class="muted">{{ __('Due') }}: {{ $d['due'] }}</div>@endif
    </td>
</tr></table>
@if ($d['void'] !== null)
    <div class="stamp" style="color: #b91c1c; border-color: #b91c1c;">{{ __('VOID') }} — {{ $d['void'] }}</div>
@elseif ($d['paid'] !== null)
    <div class="stamp" style="color: #15803d; border-color: #15803d;">{{ __('PAID') }} — {{ $d['paid']['on'] }} · {{ $d['paid']['receipt'] }}</div>
@endif
<table width="100%" class="box" style="margin-top: 5mm;"><tr>
    <td width="55%">
        <div class="muted">{{ __('Bill to') }}</div>
        <div><b>{{ $d['buyer']['name'] }}</b> ({{ $d['buyer']['code'] }})</div>
        @if ($d['buyer']['contact'] !== '')<div>{{ $d['buyer']['contact'] }}</div>@endif
        @if ($d['buyer']['email'] !== '')<div class="muted">{{ $d['buyer']['email'] }}</div>@endif
        @if ($d['buyer']['country'] !== '')<div class="muted">{{ $d['buyer']['country'] }}</div>@endif
    </td>
    <td style="text-align: right;">
        <div class="muted">{{ __('Period') }}</div>
        <div>{{ $d['period'] }}</div>
        @if ($d['kind'] === 'receipt')
            <div class="muted" style="margin-top: 2mm;">{{ __('For invoice') }}</div>
            <div>{{ $d['invoice_number'] }}</div>
        @endif
    </td>
</tr></table>
<table class="lines">
    <tr><th>{{ __('Item') }}</th><th class="num">{{ __('Quantity') }}</th><th class="num">{{ __('Price') }}</th><th class="num">{{ __('Amount') }}</th></tr>
    @foreach ($d['lines'] as [$label, $quantity, $unit, $amount])
        <tr><td>{{ $label }}</td><td class="num">{{ $quantity }}</td><td class="num">{{ $unit }}</td><td class="num">{{ $amount }}</td></tr>
    @endforeach
    @if ($d['tax_label'] !== null)
        <tr class="sum"><td colspan="3" class="num">{{ __('Subtotal') }}</td><td class="num">{{ $d['subtotal'] }}</td></tr>
        <tr class="sum"><td colspan="3" class="num">{{ $d['tax_label'] }}</td><td class="num">{{ $d['tax'] }}</td></tr>
    @endif
    <tr class="total"><td colspan="3" class="num">{{ $d['kind'] === 'receipt' ? __('Total paid') : __('Total due') }}</td><td class="num">{{ $d['total'] }}</td></tr>
</table>
@if ($d['paid'] !== null && $d['kind'] === 'receipt')
    <div style="margin-top: 6mm;">
        <div>{{ __('Paid on') }}: {{ $d['paid']['on'] }}</div>
        <div>{{ __('Method') }}: {{ $d['paid']['method'] }}</div>
        @if ($d['paid']['reference'] !== null)<div>{{ __('Reference') }}: {{ $d['paid']['reference'] }}</div>@endif
    </div>
@endif
@if ($d['kind'] === 'invoice' && $d['paid'] === null && $d['void'] === null)
    <div class="muted" style="margin-top: 8mm;">{{ __('Please pay by the due date. Reply to this email or use the upgrade form in SchoolMS if you have a question.') }}</div>
@endif
