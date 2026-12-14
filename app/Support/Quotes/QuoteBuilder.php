<?php

namespace App\Support\Quotes;

use App\Enums\DeliveryMethod;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PricingSetting;
use App\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Koostab tellimusest hinnapakkumise: salvestab read koostamise hetke seisuga ja teeb PDF-i.
 */
class QuoteBuilder
{
    public static function create(
        Order $order,
        int $validDays,
        string $language,
        ?string $leadTime,
        ?DeliveryMethod $delivery,
        ?string $note,
        ?int $userId,
    ): Quote {
        if (! in_array($validDays, Quote::VALIDITY_DAYS, true)) {
            throw new InvalidArgumentException('Kehtivus peab olema 3, 7 või 14 päeva.');
        }

        $order->loadMissing(['items', 'customer']);

        if ($order->items->isEmpty()) {
            throw new InvalidArgumentException('Tellimusel pole ühtegi detaili.');
        }

        $quote = DB::transaction(function () use ($order, $validDays, $language, $leadTime, $delivery, $note, $userId) {
            $version = (int) Quote::where('order_id', $order->id)->lockForUpdate()->max('version') + 1;
            $issued = now()->startOfDay();

            $lines = $order->items->map(fn ($item) => [
                'name' => $item->name,
                'materials' => $item->materials,
                'quantity' => $item->quantity,
                'unit_price' => round($item->unitPrice(), 4),
                'total' => round((float) $item->total_price, 2),
            ])->values()->all();

            $quote = $order->quotes()->create([
                'number' => $version === 1 ? $order->number : "{$order->number}-{$version}",
                'version' => $version,
                'issued_at' => $issued,
                'valid_days' => $validDays,
                'valid_until' => $issued->copy()->addDays($validDays),
                'language' => $language === 'en' ? 'en' : 'et',
                'lead_time' => $leadTime ?: null,
                'delivery_method' => $delivery,
                'note' => $note ?: null,
                'total' => round(array_sum(array_column($lines, 'total')), 2),
                'lines' => $lines,
                'created_by' => $userId,
            ]);

            $order->update([
                'status' => $order->status === OrderStatus::Inquiry ? OrderStatus::Quoted : $order->status,
                'answered_at' => $order->answered_at ?? now(),
            ]);

            return $quote;
        });

        $path = "quotes/{$quote->number}.pdf";
        Storage::disk('local')->put($path, static::render($quote));
        $quote->update(['pdf_path' => $path]);

        return $quote;
    }

    public static function render(Quote $quote): string
    {
        $quote->loadMissing('order.customer');

        return Pdf::loadView('pdf.quote', [
            'quote' => $quote,
            'order' => $quote->order,
            'customer' => $quote->order->customer,
            'company' => PricingSetting::current(),
            't' => QuoteTexts::for($quote->language),
            'logo' => public_path('images/printcraft-logo-pdf.png'),
        ])->setPaper('a4')->output();
    }
}
