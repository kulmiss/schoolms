{{--
    A ready-made report as a PDF. $school = [name, color, logo]; $title; $subtitle; $printed; $columns (label, type);
    $rows / $totals: cells already written as text. Every value is escaped.
--}}
<style>
    body { font-family: dejavusans; color: #111827; font-size: 8.5pt; }
    .school { font-weight: bold; color: {{ $school['color'] }}; font-size: 14pt; }
    .title { font-weight: bold; font-size: 12pt; }
    .muted { color: #4b5563; }
    table.rows { width: 100%; border-collapse: collapse; margin-top: 4mm; }
    table.rows th { background: #f3f4f6; font-weight: bold; text-align: left; padding: 1.4mm 1mm; border-bottom: 0.3mm solid #6b7280; }
    table.rows td { padding: 1.2mm 1mm; border-bottom: 0.2mm solid #d1d5db; }
    .num { text-align: right; white-space: nowrap; }
    tr.total td { font-weight: bold; border-top: 0.4mm solid #6b7280; border-bottom: none; }
</style>
<table width="100%" style="border-bottom: 1mm solid {{ $school['color'] }}; padding-bottom: 2mm;"><tr>
    @if ($school['logo'])<td width="20mm"><img src="{{ $school['logo'] }}" style="max-height: 14mm; max-width: 18mm;"></td>@endif
    <td><div class="school">{{ $school['name'] }}</div></td>
    <td style="text-align: right;"><div class="title">{{ $title }}</div>
        @if ($subtitle)<div>{{ $subtitle }}</div>@endif
        <div class="muted">{{ __('Printed :date', ['date' => $printed]) }}</div></td>
</tr></table>
@if (count($rows) === 0)
    <p class="muted" style="margin-top: 5mm;">{{ __('Nothing to show for these choices.') }}</p>
@else
<table class="rows">
    <thead><tr>
        @foreach ($columns as $column)
            <th class="{{ $column->type === 'text' || $column->type === 'date' ? '' : 'num' }}">{{ $column->label }}</th>
        @endforeach
    </tr></thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>@foreach ($row as $i => $cell)<td class="{{ $columns[$i]->type === 'text' || $columns[$i]->type === 'date' ? '' : 'num' }}">{{ $cell }}</td>@endforeach</tr>
        @endforeach
        @if ($totals !== null)
            <tr class="total">@foreach ($totals as $i => $cell)<td class="{{ $columns[$i]->type === 'text' || $columns[$i]->type === 'date' ? '' : 'num' }}">{{ $cell }}</td>@endforeach</tr>
        @endif
    </tbody>
</table>
@endif
