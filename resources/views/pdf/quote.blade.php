@php
    /** @var \App\Models\Quote $quote */
    $money = fn ($v) => number_format((float) $v, 2, ',', ' ').' €';
    $date = fn ($d) => $d?->format('d.m.Y');
    $fonts = resource_path('fonts');
    $lines = $quote->lines;
    $lead = trim((string) $quote->lead_time);
    if ($lead !== '' && ctype_digit($lead)) {
        $lead = $lead.' '.$t['working_days'];
    }
    $creator = $quote->creator;
@endphp
<!DOCTYPE html>
<html lang="{{ $quote->language }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t['title'] }} {{ $quote->number }}</title>
    <style>
        @font-face { font-family: "PC Sans"; font-weight: 400; font-style: normal; src: url("{{ $fonts }}/Roboto-400.ttf") format("truetype"); }
        @font-face { font-family: "PC Sans"; font-weight: 500; font-style: normal; src: url("{{ $fonts }}/Roboto-500.ttf") format("truetype"); }
        @font-face { font-family: "PC Sans"; font-weight: 700; font-style: normal; src: url("{{ $fonts }}/Roboto-700.ttf") format("truetype"); }
        @font-face { font-family: "PC Head"; font-weight: 500; font-style: normal; src: url("{{ $fonts }}/Montserrat-500.ttf") format("truetype"); }
        @font-face { font-family: "PC Head"; font-weight: 600; font-style: normal; src: url("{{ $fonts }}/Montserrat-600.ttf") format("truetype"); }
        @font-face { font-family: "PC Head"; font-weight: 700; font-style: normal; src: url("{{ $fonts }}/Montserrat-700.ttf") format("truetype"); }

        @page { margin: 41mm 18mm 25mm 18mm; }

        * { font-family: "PC Sans", "DejaVu Sans", sans-serif; }
        body { font-size: 9pt; color: #1a1a1a; line-height: 1.4; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 0; text-align: left; }
        p { margin: 0; }
        .head { font-family: "PC Head", "DejaVu Sans", sans-serif; }
        .muted { color: #6b6b6b; }
        .r { text-align: right; }
        .num { text-align: right; white-space: nowrap; }

        /* Pealmine riba igal lehel */
        .band { position: fixed; top: -41mm; left: -18mm; right: -18mm; height: 28mm; background: #000; }
        .band-accent { position: fixed; top: -13mm; left: -18mm; width: 52mm; height: 1.1mm; background: #cbb5f8; }
        .band table { width: 100%; }
        .band td { vertical-align: middle; height: 28mm; }
        .band .logo { padding-left: 18mm; }
        .band .contact { padding-right: 18mm; text-align: right; color: #c2c2c2; font-size: 8pt; line-height: 1.6; }
        .band .contact strong { color: #fff; font-weight: 500; }

        /* Jalus igal lehel */
        .footer { position: fixed; bottom: -16mm; left: 0; right: 0; font-size: 7.5pt; color: #6b6b6b; line-height: 1.55; }
        .footer table { border-top: 0.5pt solid #d6d6d6; }
        .footer td { padding-top: 2.5mm; }
        .footer .name { color: #1a1a1a; font-weight: 500; }

        /* Pealkiri */
        .title { font-size: 25pt; font-weight: 700; letter-spacing: -0.4pt; line-height: 1.1; color: #000; }
        .subject { margin-top: 2mm; font-size: 11pt; color: #3d3d3d; }

        /* Klient ja pakkumise andmed */
        .parties { margin-top: 9mm; }
        .parties td.col { width: 50%; padding-top: 3mm; border-top: 0.8pt solid #000; }
        .parties td.gap { width: 8mm; border-top: none; }
        .label { font-size: 7.5pt; color: #6b6b6b; margin-bottom: 1.6mm; }
        .party-name { font-size: 10.5pt; font-weight: 500; color: #000; margin-bottom: 0.8mm; }
        .meta td { padding: 0.9mm 0; font-size: 9pt; border-top: none; }
        .meta td.label { color: #6b6b6b; font-size: 9pt; }
        .meta td.value { text-align: right; font-weight: 500; color: #000; }
        .meta .number { color: #391f60; }

        /* Read */
        .items { margin-top: 9mm; }
        .items th { background: #f4f0fb; color: #391f60; font-size: 7.5pt; font-weight: 500; padding: 2.4mm 3mm; }
        .items th.num { text-align: right; }
        .items td { padding: 3.4mm 3mm; border-bottom: 0.5pt solid #dedede; font-size: 9.5pt; }
        .items td.idx { color: #9a9a9a; width: 6mm; }
        .items .item { font-weight: 500; color: #000; font-size: 9.5pt; }
        .items td .sub { font-size: 8pt; color: #6b6b6b; margin-top: 0.6mm; }
        .items .sum { font-weight: 500; color: #000; }

        /* Summa */
        .totals { margin-top: 0; }
        .totals td { padding: 3.6mm 3mm 0 3mm; vertical-align: baseline; }
        .totals td.k { padding-top: 5mm; width: 40mm; text-align: right; color: #3d3d3d; font-size: 9.5pt; }
        .totals .amount { width: 34mm; font-size: 14pt; font-weight: 700; color: #000; }

        /* Tingimused */
        .closing { margin-top: 9mm; page-break-inside: avoid; }
        .section { font-size: 10pt; font-weight: 600; color: #000; margin-bottom: 2mm; }
        .terms td { padding: 1.1mm 0; }
        .terms td.k { color: #6b6b6b; width: 32mm; }

        .note { margin-top: 7mm; padding: 3.5mm 4.5mm; background: #f4f0fb; border-left: 1mm solid #391f60; color: #1a1a1a; page-break-inside: avoid; }
        .thanks { margin-top: 7mm; color: #3d3d3d; }
        .sign { margin-top: 4mm; }
        .sign .who { font-weight: 500; color: #000; }
    </style>
</head>
<body>
    <div class="band">
        <table>
            <tr>
                <td class="logo">
                    @if (is_file($logo))
                        <img src="{{ $logo }}" style="height: 9.5mm;" alt="Printcraft">
                    @else
                        <span class="head" style="color: #fff; font-size: 16pt; font-weight: 700;">PRINTCRAFT</span>
                    @endif
                </td>
                <td class="contact">
                    <strong>printcraft.ee</strong><br>
                    {{ $company->company_email }}<br>
                    {{ $company->company_phone }}
                </td>
            </tr>
        </table>
    </div>
    <div class="band-accent"></div>

    <div class="footer">
        <table>
            <tr>
                <td style="width: 32%;">
                    <span class="name">{{ $company->company_name ?: 'Printcraft' }}</span><br>
                    @if ($company->company_reg_code){{ $t['reg_code'] }} {{ $company->company_reg_code }}@endif
                </td>
                <td style="width: 38%;">{{ $company->company_address }}</td>
                <td style="width: 20%;">{{ $company->company_email }}<br>{{ $company->company_phone }}</td>
                <td style="width: 10%;"></td>
            </tr>
        </table>
    </div>

    {{-- Pealkiri --}}
    <p class="head title">{{ $t['title'] }}</p>
    <p class="subject">{{ $order->title }}</p>

    {{-- Klient ja pakkumise andmed --}}
    <table class="parties">
        <tr>
            <td class="col">
                <p class="label">{{ $t['customer'] }}</p>
                <p class="party-name">{{ $customer->name }}</p>
                @if ($customer->reg_code)<p>{{ $t['reg_code'] }} {{ $customer->reg_code }}</p>@endif
                @if ($customer->contact_person)<p>{{ $customer->contact_person }}</p>@endif
                @if ($customer->address)<p>{{ $customer->address }}</p>@endif
                @if ($customer->email)<p>{{ $customer->email }}</p>@endif
                @if ($customer->phone)<p>{{ $customer->phone }}</p>@endif
            </td>
            <td class="gap"></td>
            <td class="col">
                <table class="meta">
                    <tr><td class="label">{{ $t['number'] }}</td><td class="value number">{{ $quote->number }}</td></tr>
                    <tr><td class="label">{{ $t['date'] }}</td><td class="value">{{ $date($quote->issued_at) }}</td></tr>
                    <tr><td class="label">{{ $t['valid_until'] }}</td><td class="value">{{ $date($quote->valid_until) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Read --}}
    <table class="items">
        <thead>
            <tr>
                <th>{{ $t['nr'] }}</th>
                <th>{{ $t['item'] }}</th>
                <th class="num">{{ $t['qty'] }}</th>
                <th class="num">{{ $t['unit_price'] }}</th>
                <th class="num">{{ $t['sum'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($lines as $i => $line)
                <tr>
                    <td class="idx">{{ $i + 1 }}</td>
                    <td>
                        <p class="item">{{ $line['name'] }}</p>
                        @if (! empty($line['materials']))
                            <p class="sub">{{ $t['material'] }}: {{ $line['materials'] }}</p>
                        @endif
                    </td>
                    <td class="num" style="width: 22mm;">{{ $line['quantity'] }} {{ $t['pcs'] }}</td>
                    <td class="num" style="width: 26mm;">{{ $money($line['unit_price']) }}</td>
                    <td class="num sum" style="width: 28mm;">{{ $money($line['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- Summa --}}
    <table class="totals">
        <tr>
            <td></td>
            <td class="k">{{ $t['total_ex_vat'] }}</td>
            <td class="num head amount">{{ $money($quote->total) }}</td>
        </tr>
    </table>

    {{-- Tingimused --}}
    <div class="closing">
        <p class="head section">{{ $t['terms'] }}</p>
        <table class="terms">
            <tr>
                <td class="k">{{ $t['validity'] }}</td>
                <td>{{ $quote->valid_days }} {{ $t['days'] }}, {{ $t['until'] }} {{ $date($quote->valid_until) }}</td>
            </tr>
            @if ($lead !== '')
                <tr><td class="k">{{ $t['lead_time'] }}</td><td>{{ $lead }}</td></tr>
            @endif
            @if ($quote->delivery_method)
                <tr><td class="k">{{ $t['delivery'] }}</td><td>{{ $quote->delivery_method->label($quote->language) }}</td></tr>
            @endif
            <tr><td class="k">{{ $t['prices'] }}</td><td>{{ $t['vat_excluded'] }}</td></tr>
        </table>
    </div>

    @if ($quote->note)
        <div class="note">{!! nl2br(e($quote->note)) !!}</div>
    @endif

    <div class="thanks">
        <p>{{ $t['thanks'] }}</p>
        <div class="sign">
            <p class="muted">{{ $t['regards'] }}</p>
            <p class="who">{{ $creator?->name ?? 'Printcraft' }}</p>
            <p class="muted">{{ $company->company_name ?: 'Printcraft' }}</p>
        </div>
    </div>
</body>
</html>
