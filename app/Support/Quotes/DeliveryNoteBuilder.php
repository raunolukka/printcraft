<?php

namespace App\Support\Quotes;

use App\Models\Order;
use App\Models\PricingSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/**
 * Saatelehe PDF tellimuse praeguste ridade järgi. Ei salvestata: tehakse iga kord uuesti.
 */
class DeliveryNoteBuilder
{
    /** @return list<array{name: string, materials: string|null, quantity: int}> */
    public static function lines(Order $order): array
    {
        return $order->items->map(fn ($item) => [
            'name' => $item->name,
            // Käsitsi rea märkus on sisemine, saatelehele ei lähe
            'materials' => $item->isManual() ? null : $item->materials,
            'quantity' => $item->quantity,
        ])->values()->all();
    }

    public static function render(Order $order): string
    {
        $order->loadMissing(['items', 'customer']);
        $language = $order->customer->language === 'en' ? 'en' : 'et';

        File::ensureDirectoryExists(storage_path('fonts'));

        return (string) Pdf::loadView('pdf.delivery-note', [
            'order' => $order,
            'customer' => $order->customer,
            'company' => PricingSetting::current(),
            'lines' => self::lines($order),
            'issued' => now(),
            'language' => $language,
            't' => DeliveryNoteTexts::for($language),
            'logo' => public_path('images/printcraft-logo-pdf.png'),
        ])->setPaper('a4')->output();
    }

    public static function fileName(Order $order): string
    {
        $prefix = $order->customer?->language === 'en' ? 'Delivery note' : 'Saateleht';

        return "{$prefix} {$order->number}.pdf";
    }
}
