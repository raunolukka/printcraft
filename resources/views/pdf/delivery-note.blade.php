@php
    /** @var \App\Models\Order $order */
    $fonts = resource_path('fonts');
    $date = fn ($d) => $d?->format('d.m.Y');
    $totalQty = array_sum(array_column($lines, 'quantity'));
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <title>{{ $t['title'] }} {{ $order->number }}</title>
    <style>
        @include('pdf.partials.style')

        .items td.qty { width: 26mm; font-weight: 500; color: #000; }
        .items tfoot td { border-bottom: none; padding-top: 3.6mm; font-weight: 500; color: #000; }
        .check { margin-top: 8mm; color: #3d3d3d; page-break-inside: avoid; }
        .signatures { margin-top: 16mm; page-break-inside: avoid; }
        .signatures td.col { width: 50%; }
        .signatures td.gap { width: 10mm; }
        .signatures .line { border-bottom: 0.6pt solid #1a1a1a; height: 14mm; }
        .signatures .caption { margin-top: 1.6mm; font-size: 7.5pt; color: #6b6b6b; }
        .signatures .who { margin-top: 1mm; font-size: 9pt; color: #000; font-weight: 500; }
    </style>
</head>
<body>
    @include('pdf.partials.chrome')

    {{-- Pealkiri --}}
    <p class="head title">{{ $t['title'] }}</p>
    <p class="subject">{{ $order->title }}</p>

    {{-- Saaja ja tellimuse andmed --}}
    <table class="parties">
        <tr>
            <td class="col">
                <p class="label">{{ $t['recipient'] }}</p>
                <p class="party-name">{{ $customer->name }}</p>
                @if ($customer->reg_code)<p>{{ $t['reg_code'] }} {{ $customer->reg_code }}</p>@endif
                @if ($customer->contact_person)<p>{{ $customer->contact_person }}</p>@endif
                @if ($customer->address)<p>{{ $customer->address }}</p>@endif
                @if ($customer->phone)<p>{{ $customer->phone }}</p>@endif
                @if ($customer->email)<p>{{ $customer->email }}</p>@endif
            </td>
            <td class="gap"></td>
            <td class="col">
                <table class="meta">
                    <tr><td class="label">{{ $t['number'] }}</td><td class="value number">{{ $order->number }}</td></tr>
                    <tr><td class="label">{{ $t['date'] }}</td><td class="value">{{ $date($issued) }}</td></tr>
                    @if ($order->delivery_method)
                        <tr><td class="label">{{ $t['delivery'] }}</td><td class="value">{{ $order->delivery_method->label($language) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    {{-- Read (ilma hindadeta) --}}
    <table class="items">
        <thead>
            <tr>
                <th>{{ $t['nr'] }}</th>
                <th>{{ $t['item'] }}</th>
                <th class="num">{{ $t['qty'] }}</th>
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
                    <td class="num qty">{{ $line['quantity'] }} {{ $t['pcs'] }}</td>
                </tr>
            @endforeach
        </tbody>
        @if (count($lines) > 1)
            <tfoot>
                <tr>
                    <td></td>
                    <td class="r">{{ $t['total_qty'] }}</td>
                    <td class="num">{{ $totalQty }} {{ $t['pcs'] }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <p class="check">{{ $t['check'] }}</p>

    {{-- Allkirjad --}}
    <table class="signatures">
        <tr>
            <td class="col">
                <div class="line"></div>
                <p class="caption">{{ $t['handed_over'] }}: {{ $t['name_signature'] }}</p>
                <p class="who">{{ $company->company_name ?: 'Printcraft' }}</p>
            </td>
            <td class="gap"></td>
            <td class="col">
                <div class="line"></div>
                <p class="caption">{{ $t['received'] }}: {{ $t['name_signature'] }}</p>
                <p class="who">{{ $customer->name }}</p>
            </td>
        </tr>
    </table>
</body>
</html>
