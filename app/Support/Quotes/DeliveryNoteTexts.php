<?php

namespace App\Support\Quotes;

/**
 * Saatelehe tekstid eesti ja inglise keeles (keel tuleb kliendi juurest).
 */
class DeliveryNoteTexts
{
    /**
     * @return array<string, string>
     */
    public static function for(string $language): array
    {
        return $language === 'en' ? self::EN : self::ET;
    }

    private const ET = [
        'title' => 'Saateleht',
        'recipient' => 'Saaja',
        'number' => 'Tellimus',
        'date' => 'Kuupäev',
        'delivery' => 'Tarneviis',
        'reg_code' => 'Registrikood',
        'nr' => 'Nr',
        'item' => 'Nimetus',
        'material' => 'Materjal',
        'qty' => 'Kogus',
        'pcs' => 'tk',
        'total_qty' => 'Kokku',
        'packages' => 'Pakke',
        'check' => 'Palun kontrolli kauba kogust ja seisukorda vastuvõtmisel. Puuduse või vigastuse korral anna meile teada 3 tööpäeva jooksul.',
        'handed_over' => 'Üle andnud',
        'received' => 'Vastu võtnud',
        'name_signature' => 'Nimi ja allkiri',
        'page' => 'Lk',
    ];

    private const EN = [
        'title' => 'Delivery note',
        'recipient' => 'Recipient',
        'number' => 'Order',
        'date' => 'Date',
        'delivery' => 'Delivery',
        'reg_code' => 'Registry code',
        'nr' => 'No.',
        'item' => 'Item',
        'material' => 'Material',
        'qty' => 'Qty',
        'pcs' => 'pcs',
        'total_qty' => 'Total',
        'packages' => 'Packages',
        'check' => 'Please check the quantity and condition of the goods on receipt. Report any shortage or damage within 3 working days.',
        'handed_over' => 'Delivered by',
        'received' => 'Received by',
        'name_signature' => 'Name and signature',
        'page' => 'Page',
    ];
}
