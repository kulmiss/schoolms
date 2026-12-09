{{-- One letter (portrait). $issue, $student, $school = [name, color, logo], $date. Every value is escaped. --}}
@php($color = $school['color'])
<style>
    body { font-family: dejavusans; font-size: 11pt; color: #1f2937; line-height: 1.5; }
    .head { border-bottom: 1mm solid {{ $color }}; padding-bottom: 3mm; margin-bottom: 8mm; }
    .school { font-size: 18pt; font-weight: bold; color: {{ $color }}; }
    .meta td { font-size: 10pt; color: #4b5563; }
    .title { font-size: 13pt; font-weight: bold; margin: 8mm 0 5mm 0; }
    table.sign { margin-top: 24mm; border-collapse: collapse; }
    td.sig { width: 55mm; border-top: 0.3mm solid #6b7280; padding-top: 2mm; font-size: 10pt; color: #4b5563; }
    .revoked { color: #b91c1c; font-weight: bold; font-size: 14pt; border: 0.6mm solid #b91c1c; padding: 2mm; text-align: center; }
</style>
<table width="100%" class="head"><tr>
    @if ($school['logo'])
        <td width="26mm"><img src="{{ $school['logo'] }}" style="max-height: 20mm; max-width: 24mm;"></td>
    @endif
    <td><div class="school">{{ $school['name'] }}</div></td>
</tr></table>
<table width="100%" class="meta"><tr>
    <td>{{ __('Ref.') }} {{ $issue->number }}</td>
    <td style="text-align: right;">{{ $date }}</td>
</tr></table>
@if ($issue->revoked_at)
    <div class="revoked">{{ __('WITHDRAWN — not valid') }}</div>
@endif
<div class="title">{{ $issue->title }}</div>
<div>{!! nl2br(e($issue->body)) !!}</div>
<table class="sign"><tr>
    @foreach ($issue->signers as $signer)
        @if (! $loop->first)<td width="14mm"></td>@endif
        <td class="sig">{{ $signer }}</td>
    @endforeach
</tr></table>
