{{-- One certificate (landscape). $issue, $student, $school = [name, color, logo], $date. Every value is escaped. --}}
@php($color = $school['color'])
<style>
    body { font-family: dejavusans; color: #1f2937; }
    .frame { border: 3mm solid {{ $color }}; padding: 3mm; height: 170mm; }
    .inner { border: 0.6mm solid {{ $color }}; height: 150mm; text-align: center; padding: 18mm 18mm 0 18mm; }
    .school { font-size: 15pt; font-weight: bold; color: {{ $color }}; letter-spacing: 1pt; }
    .title { font-size: 32pt; font-weight: bold; color: #111827; margin-top: 10mm; }
    .given { font-size: 12pt; color: #6b7280; margin-top: 10mm; }
    .name { font-size: 26pt; font-weight: bold; color: {{ $color }}; margin-top: 3mm; border-bottom: 0.4mm solid #d1d5db; padding-bottom: 2mm; }
    .body { font-size: 13pt; margin-top: 8mm; line-height: 1.5; }
    table.sign { width: 100%; margin-top: 28mm; border-collapse: collapse; }
    td.sig { text-align: center; border-top: 0.3mm solid #6b7280; padding-top: 2mm; font-size: 10pt; color: #4b5563; }
    .foot { font-size: 8pt; color: #9ca3af; margin-top: 10mm; }
</style>
<div class="frame"><div class="inner">
    @if ($school['logo'])
        <img src="{{ $school['logo'] }}" style="max-height: 22mm; max-width: 40mm;"><br>
    @endif
    <div class="school">{{ $school['name'] }}</div>
    @if ($issue->revoked_at)
        <div style="color: #b91c1c; font-weight: bold; font-size: 14pt; margin-top: 3mm;">{{ __('WITHDRAWN — not valid') }}</div>
    @endif
    <div class="title">{{ $issue->title }}</div>
    <div class="given">{{ __('This is presented to') }}</div>
    <div class="name">{{ $student }}</div>
    <div class="body">{!! nl2br(e($issue->body)) !!}</div>
    <table class="sign"><tr>
        <td class="sig">{{ $date }}<br>{{ __('Date') }}</td>
        @foreach ($issue->signers as $signer)
            <td width="8%"></td>
            <td class="sig"><br>{{ $signer }}</td>
        @endforeach
    </tr></table>
    <div class="foot">{{ __('No.') }} {{ $issue->number }}</div>
</div></div>
