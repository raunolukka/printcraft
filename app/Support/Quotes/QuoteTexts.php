<?php

namespace App\Support\Quotes;

/**
 * Pakkumise PDF-i tekstid eesti ja inglise keeles.
 */
class QuoteTexts
{
    /**
     * @return array<string, string>
     */
    public static function for(string $language): array
    {
        return $language === 'en' ? self::EN : self::ET;
    }

    private const ET = [
        'title' => 'Hinnapakkumine',
        'number' => 'Number',
        'date' => 'Kuupäev',
        'valid_until' => 'Kehtib kuni',
        'customer' => 'Klient',
        'reg_code' => 'Registrikood',
        'nr' => 'Nr',
        'item' => 'Nimetus',
        'material' => 'Materjal',
        'qty' => 'Kogus',
        'unit_price' => 'Ühikuhind',
        'sum' => 'Summa',
        'pcs' => 'tk',
        'terms' => 'Tingimused',
        'validity' => 'Kehtivus',
        'days' => 'päeva',
        'until' => 'kuni',
        'lead_time' => 'Valmimisaeg',
        'working_days' => 'tööpäeva',
        'delivery' => 'Tarneviis',
        'prices' => 'Hinnad',
        'vat_excluded' => 'Ei sisalda käibemaksu',
        'total_ex_vat' => 'Kokku km-ta',
        'shipping' => 'Transport',
        'thanks' => 'Pakkumise kinnitamiseks vasta sellele kirjale või helista. Kui midagi on vaja muuta, teeme uue pakkumise.',
        'regards' => 'Lugupidamisega',
        'page' => 'Lk',
    ];

    private const EN = [
        'title' => 'Quotation',
        'number' => 'Number',
        'date' => 'Date',
        'valid_until' => 'Valid until',
        'customer' => 'Customer',
        'reg_code' => 'Registry code',
        'nr' => 'No.',
        'item' => 'Item',
        'material' => 'Material',
        'qty' => 'Qty',
        'unit_price' => 'Unit price',
        'sum' => 'Amount',
        'pcs' => 'pcs',
        'terms' => 'Terms',
        'validity' => 'Validity',
        'days' => 'days',
        'until' => 'until',
        'lead_time' => 'Lead time',
        'working_days' => 'working days',
        'delivery' => 'Delivery',
        'prices' => 'Prices',
        'vat_excluded' => 'Excluding VAT',
        'total_ex_vat' => 'Total excl. VAT',
        'shipping' => 'Delivery',
        'thanks' => 'To confirm, reply to this email or give us a call. If anything needs changing, we will send an updated quotation.',
        'regards' => 'Kind regards',
        'page' => 'Page',
    ];
}
