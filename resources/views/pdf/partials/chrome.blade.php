{{-- Must päis logo ja kontaktidega ning jalus ettevõtte andmetega (igal lehel) --}}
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
