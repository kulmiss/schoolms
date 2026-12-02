{{--
    One side of one ID card, printed edge to edge on a CR80 card (85.6 × 54 mm; upright for "vertical").
    $card = [kind, name, number, line, photo, initials, qr], $side = front|back, $template = classic|vertical|minimal,
    $school = [name, color, logo], $year, $validUntil, $backText, $contact. Every value is escaped.
--}}
@php
    $color = $school['color'];
    $upright = $template === 'vertical';
    $minimal = $template === 'minimal';
    $label = $card['kind'] === 'student' ? __('STUDENT') : __('STAFF');
@endphp
<style>
    body { font-family: dejavusans; color: #111827; }
    .band { background: {{ $color }}; color: #ffffff; }
    .school { font-weight: bold; }
    .label { font-size: 5pt; letter-spacing: 0.6pt; }
    .name { font-weight: bold; color: #111827; }
    .muted { color: #4b5563; }
    .initials { background: {{ $color }}; color: #ffffff; font-weight: bold; text-align: center; }
    .small { font-size: 5.5pt; color: #374151; }
    .sign { border-top: 0.2mm solid #6b7280; font-size: 5pt; color: #4b5563; padding-top: 0.6mm; }
</style>

@if ($side === 'front')
    @if ($upright)
        <div class="band" style="height: {{ $school['logo'] ? '17mm' : '12.5mm' }}; text-align: center; padding-top: {{ $school['logo'] ? '2mm' : '6.5mm' }};">
            @if ($school['logo'])<img src="{{ $school['logo'] }}" style="height: 7mm; max-width: 20mm;"><br>@endif
            <span class="school" style="font-size: 6.5pt;">{{ $school['name'] }}</span><br>
            <span class="label">{{ $label }}</span>
        </div>
        <div style="text-align: center; padding-top: 3mm;">
            @if ($card['photo'])
                <img src="{{ $card['photo'] }}" style="width: 24mm; height: 29mm;">
            @else
                <table align="center" style="border-collapse: collapse;"><tr><td class="initials" style="width: 24mm; height: 29mm; font-size: 20pt;">{{ $card['initials'] }}</td></tr></table>
            @endif
        </div>
        <div style="text-align: center; padding: 2.5mm 2mm 0 2mm;">
            <div class="name" style="font-size: 8.5pt;">{{ $card['name'] }}</div>
            <div class="muted" style="font-size: 6.5pt;">{{ $card['number'] }}</div>
            <div class="muted" style="font-size: 6.5pt;">{{ $card['line'] }}</div>
            @if ($card['kind'] === 'student' && $year !== '')<div class="muted" style="font-size: 6pt;">{{ $year }}</div>@endif
        </div>
        <div class="band" style="position: absolute; bottom: 0; left: 0; width: 54mm; height: 3mm;"></div>
    @else
        @if ($minimal)
            <div style="position: absolute; top: 0; left: 0; width: 3.5mm; height: 54mm; background: {{ $color }};"></div>
            <table width="100%" style="margin: 3mm 3mm 0 6mm; border-collapse: collapse;"><tr>
                @if ($school['logo'])<td width="9mm"><img src="{{ $school['logo'] }}" style="height: 7mm; max-width: 9mm;"></td>@endif
                <td><span class="school" style="font-size: 7pt; color: {{ $color }};">{{ $school['name'] }}</span><br>
                    <span class="label muted">{{ $label }}</span></td>
            </tr></table>
        @else
            <div class="band" style="height: 12mm;">
                <table width="100%" style="border-collapse: collapse;"><tr>
                    @if ($school['logo'])<td width="11mm" style="padding: 1.5mm 0 0 2mm;"><img src="{{ $school['logo'] }}" style="height: 8.5mm; max-width: 9mm;"></td>@endif
                    <td style="padding: 2mm 2mm 0 2mm; color: #ffffff;"><span class="school" style="font-size: 7.5pt;">{{ $school['name'] }}</span><br>
                        <span class="label">{{ $label }}</span></td>
                </tr></table>
            </div>
        @endif
        <table width="100%" style="border-collapse: collapse; margin-top: {{ $minimal ? '2mm' : '3mm' }};"><tr>
            <td width="27mm" style="padding-left: {{ $minimal ? '6mm' : '3mm' }}; vertical-align: top;">
                @if ($card['photo'])
                    <img src="{{ $card['photo'] }}" style="width: 21mm; height: 26mm;">
                @else
                    <table style="border-collapse: collapse;"><tr><td class="initials" style="width: 21mm; height: 26mm; font-size: 17pt;">{{ $card['initials'] }}</td></tr></table>
                @endif
            </td>
            <td style="vertical-align: top; padding: 1mm 3mm 0 1mm;">
                <div class="name" style="font-size: 8.5pt;">{{ $card['name'] }}</div>
                <div class="muted" style="font-size: 6.5pt; padding-top: 1mm;">{{ $card['number'] }}</div>
                <div class="muted" style="font-size: 6.5pt;">{{ $card['line'] }}</div>
                @if ($card['kind'] === 'student' && $year !== '')<div class="muted" style="font-size: 6pt;">{{ $year }}</div>@endif
            </td>
        </tr></table>
        @unless ($minimal)
            <div class="band" style="position: absolute; bottom: 0; left: 0; width: 85.6mm; height: 2.5mm;"></div>
        @endunless
    @endif
@else
    @if ($upright)
        <div style="text-align: center; padding-top: 4mm;">
            <img src="{{ $card['qr'] }}" style="width: 30mm; height: 30mm;">
        </div>
        <div style="text-align: center; padding: 1mm 3mm 0 3mm;">
            <div class="name" style="font-size: 7pt;">{{ $card['name'] }}</div>
            @if ($validUntil)<div class="small">{{ __('Valid until :date', ['date' => $validUntil]) }}</div>@endif
            <div class="small" style="padding-top: 1.5mm;">{{ $backText }}</div>
            @if ($contact)<div class="small" style="padding-top: 1mm;">{{ $contact }}</div>@endif
        </div>
        <div style="position: absolute; bottom: 7mm; left: 12mm; width: 30mm;" class="sign">{{ __('Principal') }}</div>
        <div class="band" style="position: absolute; bottom: 0; left: 0; width: 54mm; height: 3mm;"></div>
    @else
        <table width="100%" style="border-collapse: collapse; margin-top: 4mm;"><tr>
            <td width="31mm" style="padding-left: 3mm; vertical-align: top;"><img src="{{ $card['qr'] }}" style="width: 27mm; height: 27mm;"></td>
            <td style="vertical-align: top; padding: 1mm 3mm 0 1mm;">
                <div class="name" style="font-size: 7pt;">{{ $card['name'] }}</div>
                @if ($validUntil)<div class="small">{{ __('Valid until :date', ['date' => $validUntil]) }}</div>@endif
                <div class="small" style="padding-top: 1.5mm;">{{ $backText }}</div>
                @if ($contact)<div class="small" style="padding-top: 1mm;">{{ $contact }}</div>@endif
            </td>
        </tr></table>
        <div style="position: absolute; bottom: 6mm; left: 50mm; width: 30mm;" class="sign">{{ __('Principal') }}</div>
        @unless ($minimal)
            <div class="band" style="position: absolute; bottom: 0; left: 0; width: 85.6mm; height: 2.5mm;"></div>
        @else
            <div style="position: absolute; top: 0; left: 0; width: 3.5mm; height: 54mm; background: {{ $color }};"></div>
        @endunless
    @endif
@endif
