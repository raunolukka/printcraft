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
        @include('pdf.partials.style')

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
    @include('pdf.partials.chrome')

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
        @if ((float) $quote->shipping > 0)
            <tr>
                <td></td>
                <td class="k">{{ $t['shipping'] }}@if ($quote->delivery_method) ({{ mb_strtolower($quote->delivery_method->label($quote->language)) }})@endif</td>
                <td class="num" style="width: 34mm;">{{ $money($quote->shipping) }}</td>
            </tr>
        @endif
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
