{{--
    One receipt. $roll = 80 mm till roll (else A4/Letter). $r = [number, date, student, number_s, class, method, reference,
    lines: [[what, amount]], total, balance, received_by, branch, voided: null|[reason, at]], $school = [name, color, logo].
    Every value is escaped.
--}}
@php($color = $school['color'])
<style>
    body { font-family: dejavusans; color: #111827; font-size: {{ $roll ? '8.5pt' : '10pt' }}; }
    .school { font-weight: bold; color: {{ $roll ? '#111827' : $color }}; font-size: {{ $roll ? '11pt' : '16pt' }}; }
    .title { font-weight: bold; font-size: {{ $roll ? '10pt' : '13pt' }}; letter-spacing: 1pt; }
    .muted { color: #4b5563; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: {{ $roll ? '2mm' : '5mm' }}; }
    table.lines td { padding: {{ $roll ? '0.8mm 0' : '1.5mm 1mm' }}; border-bottom: 0.2mm {{ $roll ? 'dashed' : 'solid' }} #9ca3af; }
    td.num { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; border-bottom: none; }
    .void { color: #b91c1c; font-weight: bold; border: 0.6mm solid #b91c1c; padding: 1.5mm; text-align: center; margin: 2mm 0; }
</style>
@if ($roll)
    <div style="text-align: center;">
        <div class="school">{{ $school['name'] }}</div>
        <div class="muted">{{ $r['branch'] }}</div>
        <div class="title" style="margin-top: 2mm;">{{ __('RECEIPT') }}</div>
        <div>{{ $r['number'] }} · {{ $r['date'] }}</div>
    </div>
@else
    <table width="100%" style="border-bottom: 1mm solid {{ $color }}; padding-bottom: 3mm;"><tr>
        @if ($school['logo'])<td width="24mm"><img src="{{ $school['logo'] }}" style="max-height: 18mm; max-width: 22mm;"></td>@endif
        <td><div class="school">{{ $school['name'] }}</div><div class="muted">{{ $r['branch'] }}</div></td>
        <td style="text-align: right;"><div class="title">{{ __('RECEIPT') }}</div><div>{{ $r['number'] }}</div><div class="muted">{{ $r['date'] }}</div></td>
    </tr></table>
@endif
@if ($r['voided'])
    <div class="void">{{ __('VOID') }} — {{ $r['voided']['reason'] }}</div>
@endif
<div style="margin-top: {{ $roll ? '2mm' : '5mm' }};">
    <div><b>{{ $r['student'] }}</b> ({{ $r['student_number'] }})</div>
    @if ($r['class'] !== '')<div class="muted">{{ $r['class'] }}</div>@endif
</div>
<table class="lines">
    @foreach ($r['lines'] as [$what, $amount])
        <tr><td>{{ $what }}</td><td class="num">{{ $amount }}</td></tr>
    @endforeach
    <tr class="total"><td>{{ __('Total paid') }}</td><td class="num">{{ $r['total'] }}</td></tr>
</table>
<div style="margin-top: {{ $roll ? '2mm' : '4mm' }};">
    <div>{{ __('Paid by') }}: {{ $r['method'] }}@if ($r['reference']) · {{ $r['reference'] }}@endif</div>
    <div>{{ __('Still to pay after this') }}: <b>{{ $r['balance'] }}</b></div>
    <div class="muted">{{ __('Received by') }}: {{ $r['received_by'] }}</div>
</div>
<div class="muted" style="margin-top: {{ $roll ? '3mm' : '10mm' }}; text-align: {{ $roll ? 'center' : 'left' }}; font-size: 7.5pt;">
    {{ __('Keep this receipt. A receipt is never changed: a mistake is marked VOID.') }}
</div>
