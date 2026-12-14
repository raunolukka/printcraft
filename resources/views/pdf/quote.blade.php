@php
    /** @var \App\Models\Quote $quote */
    $money = fn ($v) => number_format((float) $v, 2, ',', ' ').' €';
    $date = fn ($d) => $d?->format('d.m.Y');
@endphp
<!DOCTYPE html>
<html lang="{{ $quote->language }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t['title'] }} {{ $quote->number }}</title>
    <style>
        @page { margin: 22mm 18mm 24mm 18mm; }
        * { font-family: "DejaVu Sans", sans-serif; }
        body { font-size: 9.5pt; color: #111; line-height: 1.45; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 0; }
        .muted { color: #666; }
        .right { text-align: right; }
        .head td { padding-bottom: 14mm; }
        .title { font-size: 20pt; font-weight: bold; letter-spacing: -0.3pt; margin: 0 0 3mm 0; }
        .meta td { padding: 0.6mm 0; }
        .meta td.label { color: #666; padding-right: 6mm; }
        .parties td { padding-bottom: 10mm; width: 50%; }
        .small-caps { font-size: 8pt; color: #666; margin-bottom: 1.5mm; }
        .items th { font-size: 8pt; font-weight: normal; color: #666; text-align: left; border-bottom: 0.8pt solid #111; padding: 0 2mm 2mm 0; }
        .items td { border-bottom: 0.4pt solid #c2c2c2; padding: 2.4mm 2mm 2.4mm 0; }
        .items .num { text-align: right; white-space: nowrap; }
        .items th.num { text-align: right; }
        .total td { padding-top: 3mm; font-size: 11pt; font-weight: bold; }
        .terms { margin-top: 10mm; }
        .terms td { padding: 0.8mm 0; }
        .terms td.label { color: #666; width: 32mm; }
        .note { margin-top: 6mm; }
        .footer { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 7.5pt; color: #666; border-top: 0.4pt solid #c2c2c2; padding-top: 2mm; }
    </style>
</head>
<body>
    <div class="footer">
        <table>
            <tr>
                <td>{{ $company->company_name ?: 'Printcraft' }}@if ($company->company_reg_code), {{ $t['reg_code'] }} {{ $company->company_reg_code }}@endif</td>
                <td class="right">{{ $company->company_address }}</td>
            </tr>
            <tr>
                <td>{{ $company->company_email }}@if ($company->company_phone), {{ $company->company_phone }}@endif</td>
                <td class="right">printcraft.ee</td>
            </tr>
        </table>
    </div>

    <table class="head">
        <tr>
            <td>
                @if (is_file($logo))
                    <img src="{{ $logo }}" style="height: 11mm;" alt="Printcraft">
                @else
                    <strong style="font-size: 16pt;">PRINTCRAFT</strong>
                @endif
            </td>
            <td class="right" style="width: 75mm;">
                <p class="title">{{ $t['title'] }}</p>
                <table class="meta" style="width: auto; margin-left: auto;">
                    <tr><td class="label">{{ $t['number'] }}</td><td class="right">{{ $quote->number }}</td></tr>
                    <tr><td class="label">{{ $t['date'] }}</td><td class="right">{{ $date($quote->issued_at) }}</td></tr>
                    <tr><td class="label">{{ $t['valid_until'] }}</td><td class="right">{{ $date($quote->valid_until) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td>
                <div class="small-caps">{{ $t['customer'] }}</div>
                <strong>{{ $customer->name }}</strong><br>
                @if ($customer->reg_code){{ $t['reg_code'] }} {{ $customer->reg_code }}<br>@endif
                @if ($customer->contact_person){{ $t['contact'] }}: {{ $customer->contact_person }}<br>@endif
                @if ($customer->address){{ $customer->address }}<br>@endif
                @if ($customer->email){{ $customer->email }}<br>@endif
                @if ($customer->phone){{ $customer->phone }}@endif
            </td>
            <td>
                <div class="small-caps">{{ $t['subject'] }}</div>
                {{ $order->title }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>{{ $t['item'] }}</th>
                <th>{{ $t['material'] }}</th>
                <th class="num">{{ $t['qty'] }}</th>
                <th class="num">{{ $t['unit_price'] }}</th>
                <th class="num" style="padding-right: 0;">{{ $t['sum'] }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quote->lines as $line)
                <tr>
                    <td>{{ $line['name'] }}</td>
                    <td class="muted">{{ $line['materials'] ?? '' }}</td>
                    <td class="num">{{ $line['quantity'] }} {{ $t['pcs'] }}</td>
                    <td class="num">{{ $money($line['unit_price']) }}</td>
                    <td class="num" style="padding-right: 0;">{{ $money($line['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td>{{ $t['total'] }}</td>
            <td class="right">{{ $money($quote->total) }}</td>
        </tr>
        <tr>
            <td colspan="2" class="muted" style="font-size: 8.5pt; font-weight: normal; padding-top: 1mm;">{{ $t['vat_note'] }}</td>
        </tr>
    </table>

    @if ($quote->lead_time || $quote->delivery_method)
        <table class="terms">
            @if ($quote->lead_time)
                <tr><td class="label">{{ $t['lead_time'] }}</td><td>{{ $quote->lead_time }}</td></tr>
            @endif
            @if ($quote->delivery_method)
                <tr><td class="label">{{ $t['delivery'] }}</td><td>{{ $quote->delivery_method->label($quote->language) }}</td></tr>
            @endif
        </table>
    @endif

    @if ($quote->note)
        <div class="note">{!! nl2br(e($quote->note)) !!}</div>
    @endif

    <p class="note muted">{{ $t['thanks'] }}</p>
</body>
</html>
