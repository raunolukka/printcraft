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
        'contact' => 'Kontaktisik',
        'item' => 'Nimetus',
        'material' => 'Materjal',
        'qty' => 'Kogus',
        'unit_price' => 'Ühikuhind',
        'sum' => 'Summa',
        'pcs' => 'tk',
        'total' => 'Kokku',
        'vat_note' => 'Hinnad ei sisalda käibemaksu.',
        'lead_time' => 'Valmimisaeg',
        'delivery' => 'Tarneviis',
        'subject' => 'Teema',
        'thanks' => 'Pakkumise kinnitamiseks vasta sellele kirjale või helista. Küsimuste korral oleme abiks.',
    ];

    private const EN = [
        'title' => 'Quotation',
        'number' => 'Number',
        'date' => 'Date',
        'valid_until' => 'Valid until',
        'customer' => 'Customer',
        'reg_code' => 'Registry code',
        'contact' => 'Contact person',
        'item' => 'Item',
        'material' => 'Material',
        'qty' => 'Qty',
        'unit_price' => 'Unit price',
        'sum' => 'Amount',
        'pcs' => 'pcs',
        'total' => 'Total',
        'vat_note' => 'Prices exclude VAT.',
        'lead_time' => 'Lead time',
        'delivery' => 'Delivery',
        'subject' => 'Subject',
        'thanks' => 'To confirm the quotation, reply to this email or give us a call. We are happy to answer any questions.',
    ];
}
