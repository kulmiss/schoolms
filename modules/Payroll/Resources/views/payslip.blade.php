{{--
    One payslip. $s = Payslip; $money = fn(int) => text; $school = [name, color, logo]; $month, $period, $workingDays, $draft.
    Every value is escaped.
--}}
<style>
    body { font-family: dejavusans; color: #111827; font-size: 10pt; }
    .school { font-weight: bold; color: {{ $school['color'] }}; font-size: 16pt; }
    .title { font-weight: bold; font-size: 13pt; letter-spacing: 1pt; }
    .muted { color: #4b5563; }
    table.lines { width: 100%; border-collapse: collapse; margin-top: 5mm; }
    table.lines td, table.lines th { padding: 1.5mm 1mm; border-bottom: 0.2mm solid #9ca3af; text-align: left; }
    td.num, th.num { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; border-bottom: none; }
    .draft { color: #b45309; font-weight: bold; border: 0.6mm solid #b45309; padding: 1.5mm; text-align: center; margin: 3mm 0; }
</style>
<table width="100%" style="border-bottom: 1mm solid {{ $school['color'] }}; padding-bottom: 3mm;"><tr>
    @if ($school['logo'])<td width="24mm"><img src="{{ $school['logo'] }}" style="max-height: 18mm; max-width: 22mm;"></td>@endif
    <td><div class="school">{{ $school['name'] }}</div></td>
    <td style="text-align: right;"><div class="title">{{ __('PAYSLIP') }}</div><div>{{ $month }}</div><div class="muted">{{ $period }}</div></td>
</tr></table>
@if ($draft)
    <div class="draft">{{ __('DRAFT — not approved yet') }}</div>
@endif
<div style="margin-top: 5mm;">
    <div><b>{{ $s->name }}</b></div>
    @if ($s->job_title)<div class="muted">{{ $s->job_title }}</div>@endif
    <div class="muted">{{ __('Working days: :days', ['days' => $workingDays]) }} · {{ __('Unpaid days: :days', ['days' => $s->leave_days + $s->extra_days]) }}</div>
</div>
<table class="lines">
    <tr><td>{{ __('Basic pay') }}</td><td class="num">{{ $money($s->basic) }}</td></tr>
    @if ($s->absence_cut > 0)
        <tr><td>{{ __('Unpaid days') }}</td><td class="num">− {{ $money($s->absence_cut) }}</td></tr>
    @endif
    @foreach ($s->lines as $line)
        @if ($line['kind'] === 'allowance')
            <tr><td>{{ $line['name'] }}</td><td class="num">{{ $money($line['amount']) }}</td></tr>
        @endif
    @endforeach
    <tr class="total"><td>{{ __('Gross pay') }}</td><td class="num">{{ $money($s->gross) }}</td></tr>
    @foreach ($s->lines as $line)
        @if ($line['kind'] === 'deduction')
            <tr><td>{{ $line['name'] }}</td><td class="num">− {{ $money($line['amount']) }}</td></tr>
        @endif
    @endforeach
    <tr class="total"><td>{{ __('Total deductions') }}</td><td class="num">− {{ $money($s->deductions) }}</td></tr>
    <tr class="total"><td style="font-size: 12pt;">{{ __('Net pay') }}</td><td class="num" style="font-size: 12pt;">{{ $s->net < 0 ? '− '.$money(abs($s->net)) : $money($s->net) }}</td></tr>
</table>
<div class="muted" style="margin-top: 10mm; font-size: 7.5pt;">{{ __('This payslip is private. Keep it safe.') }}</div>
