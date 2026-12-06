{{-- One report card page. $c = the card's content, $template = classic|modern|compact, $dates = fn (iso) => school date. --}}
@php
    $color = $c['school']['color'];
    $compact = $template === 'compact';
    $modern = $template === 'modern';
    $fmt = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp
<style>
    body { font-family: dejavusans; font-size: {{ $compact ? '8.5pt' : '9.5pt' }}; color: #1f2937; }
    .head { border-bottom: 3px solid {{ $color }}; padding-bottom: 6px; margin-bottom: 8px; }
    .head-modern { background: {{ $color }}; color: #fff; padding: 10px; margin-bottom: 8px; }
    .school { font-size: {{ $compact ? '13pt' : '16pt' }}; font-weight: bold; color: {{ $modern ? '#fff' : $color }}; }
    .title { font-size: 11pt; font-weight: bold; }
    .muted { color: #6b7280; }
    table.marks { width: 100%; border-collapse: collapse; margin-top: 6px; }
    table.marks th { background: {{ $modern ? $color : '#f3f4f6' }}; color: {{ $modern ? '#fff' : '#111827' }}; text-align: left; padding: {{ $compact ? '2px 4px' : '4px 5px' }}; font-size: 8.5pt; }
    table.marks td { border-bottom: 1px solid #e5e7eb; padding: {{ $compact ? '2px 4px' : '4px 5px' }}; }
    td.num, th.num { text-align: right; }
    .fail { color: #b91c1c; font-weight: bold; }
    .box { border: 1px solid #e5e7eb; padding: 6px 8px; margin-top: 8px; }
    .label { font-weight: bold; color: {{ $color }}; }
    .summary td { padding: 2px 10px 2px 0; }
    .sign td { padding-top: 26px; width: 50%; }
    .line { border-top: 1px solid #9ca3af; padding-top: 2px; font-size: 8pt; color: #6b7280; }
</style>

<table width="100%" class="{{ $modern ? 'head-modern' : 'head' }}"><tr>
    @if ($c['school']['logo'])
        <td width="70"><img src="{{ $c['school']['logo'] }}" style="max-height: 55px; max-width: 65px;"></td>
    @endif
    <td>
        <div class="school">{{ $c['school']['name'] }}</div>
        <div class="title">{{ __('Report card') }} · {{ $c['period'] }}</div>
    </td>
    <td style="text-align: right;">
        <div><b>{{ $c['student']['name'] }}</b></div>
        <div style="color: {{ $modern ? '#e5e7eb' : '#6b7280' }};">{{ $c['student']['number'] }} · {{ $c['section'] }}</div>
    </td>
</tr></table>

<table class="marks">
    <tr>
        <th>{{ __('Subject') }}</th>
        @unless ($c['words'])
            @foreach ($c['columns'] as $column)
                <th class="num">{{ $column }}</th>
            @endforeach
            <th class="num">{{ $c['is_year'] ? __('Year %') : __('Term %') }}</th>
        @endunless
        <th>{{ __('Grade') }}</th>
        @unless ($compact)<th>{{ __('Remark') }}</th>@endunless
    </tr>
    @foreach ($c['subjects'] as $subject)
        <tr>
            <td>{{ $subject['name'] }}</td>
            @unless ($c['words'])
                @foreach ($subject['parts'] as $part)
                    <td class="num">{{ $fmt($part) }}</td>
                @endforeach
                <td class="num"><b>{{ $fmt($subject['percent']) }}</b></td>
            @endunless
            <td class="{{ $subject['pass'] === false ? 'fail' : '' }}">{{ $subject['grade'] ?? '–' }}</td>
            @unless ($compact)<td>{{ $subject['remark'] }}</td>@endunless
        </tr>
    @endforeach
</table>

<table class="summary" style="margin-top: 8px;"><tr>
    @unless ($c['words'])
        <td><span class="label">{{ __('Average') }}:</span> {{ $fmt($c['average']) }}%</td>
        <td><span class="label">{{ __('Grade') }}:</span> {{ $c['grade'] ?? '–' }}{{ $c['remark'] ? ' ('.$c['remark'].')' : '' }}</td>
        @if ($c['rank'] !== null)
            <td><span class="label">{{ __('Position') }}:</span> {{ __(':rank of :of', ['rank' => $c['rank'], 'of' => $c['ranked']]) }}</td>
        @endif
    @endunless
    @if ($c['attendance'])
        <td><span class="label">{{ __('Attendance') }}:</span>
            {{ $c['attendance']['rate'] === null ? '–' : $fmt($c['attendance']['rate']).'%' }}
            ({{ __(':absent absent, :late late', ['absent' => $c['attendance']['absent'], 'late' => $c['attendance']['late']]) }})</td>
    @endif
</tr></table>

<div class="box"><span class="label">{{ __('Class teacher') }}{{ $c['class_teacher'] ? ' ('.$c['class_teacher'].')' : '' }}:</span> {{ $c['teacher_comment'] ?? '–' }}</div>
<div class="box"><span class="label">{{ __('Principal') }}:</span> {{ $c['principal_comment'] ?? '–' }}</div>

<table width="100%" class="sign"><tr>
    <td><div class="line">{{ __('Class teacher') }}</div></td>
    <td><div class="line">{{ __('Principal') }}</div></td>
</tr></table>

<p class="muted" style="font-size: 8pt; margin-top: 8px;">
    {{ __('Issued :date', ['date' => $dates($c['issued'])]) }}
    @if ($c['next_term']) · {{ __('Next term starts :date', ['date' => $dates($c['next_term'])]) }} @endif
</p>
