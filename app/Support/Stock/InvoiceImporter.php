<?php

namespace App\Support\Stock;

use App\Models\Material;
use App\Models\PurchaseInvoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Arve tekst → arve ja read andmebaasi, read seotakse laos olevate toodetega.
 * Hinnad ja vastuvõtt on eraldi sammud, et enne saaks seosed üle vaadata.
 */
final class InvoiceImporter
{
    /** @return array{invoice: PurchaseInvoice, created: bool} */
    public static function import(string $text, ?string $fileName, ?User $user): array
    {
        $data = SupplierInvoice::parse($text);

        if ($data['lines'] === []) {
            throw new RuntimeException("Arvel {$data['invoice_number']} pole filamenti.");
        }

        $existing = PurchaseInvoice::where('invoice_number', $data['invoice_number'])->first();
        if ($existing) {
            return ['invoice' => $existing, 'created' => false];
        }

        $invoice = DB::transaction(function () use ($data, $fileName, $user) {
            $invoice = PurchaseInvoice::create([
                'supplier' => $data['supplier'],
                'invoice_number' => $data['invoice_number'],
                'order_number' => $data['order_number'],
                'invoice_date' => $data['invoice_date'],
                'total' => $data['total'],
                'file_name' => $fileName ? mb_substr(basename($fileName), 0, 150) : null,
                'created_by' => $user?->id,
            ]);

            foreach ($data['lines'] as $line) {
                $invoice->lines()->create([
                    'material_id' => self::match($line['sku'], $line['product'], $line['color'], $line['grams'], $data['supplier'])?->id,
                    'product' => mb_substr($line['product'], 0, 60),
                    'sku' => $line['sku'],
                    'color' => mb_substr($line['color'], 0, 60),
                    'color_code' => $line['color_code'],
                    'packaging' => $line['packaging'],
                    'grams' => $line['grams'],
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'subtotal' => $line['subtotal'],
                    'gift' => $line['gift'],
                ]);
            }

            return $invoice;
        });

        return ['invoice' => $invoice, 'created' => true];
    }

    /**
     * Laotoode arverea jaoks: varem seotud SKU, siis sama toode tootja, materjali, värvi ja rulli kaalu järgi
     * kirjapildist sõltumata („PETG Basic“ = „PETG“, „Black“ = „must“, „Bambu“ = „Bambu Lab“).
     */
    public static function match(string $sku, string $product, string $color, ?int $grams = null, string $brand = 'Bambu Lab'): ?Material
    {
        $bySku = Material::where('supplier_sku', $sku)->orderBy('is_draft')->orderByDesc('is_active')->first();
        if ($bySku) {
            return $bySku;
        }

        $key = ProductKey::of($brand, $product, $color, $grams);
        if ($key === null) {
            return null;
        }
        $brandKey = strtok($key, '|');

        return Material::query()
            ->whereNotNull('brand')
            ->where('brand', 'like', '%'.$brandKey.'%')
            ->orderBy('is_draft')
            ->orderByDesc('is_active')
            ->orderByDesc('stock_rolls')
            ->get()
            ->first(fn (Material $m) => ProductKey::of($m->brand, $m->type, $m->color_name, $grams === null ? null : $m->roll_grams) === $key);
    }

    /**
     * Arvestab arve read toodete keskmisesse hinda ja soovi korral võtab kogused lattu.
     * Kilohind = kõigi ostetud rullide hindade keskmine (kogusega kaalutud, kingitused välja).
     * Sidumata read saavad uue laotoote mustandi (värvitoon tootja nimekirjast), mille sisestaja kinnitab.
     *
     * @return array{prices: int, rolls: int, created: int}
     */
    public static function apply(PurchaseInvoice $invoice, bool $receive, ?User $user): array
    {
        if ($receive && $invoice->received_at) {
            throw new RuntimeException("Arve {$invoice->invoice_number} on juba lattu võetud.");
        }

        return DB::transaction(function () use ($invoice, $receive, $user) {
            $rolls = 0;
            $created = 0;
            $touched = [];

            foreach ($invoice->lines()->get() as $line) {
                $material = $line->material;

                if ($material === null) {
                    $material = self::createMaterial($invoice->supplier, $line->product, $line->color, $line->grams);
                    $line->update(['material_id' => $material->id]);
                    $created++;
                }

                if ($material->supplier_sku === null && ! Material::where('supplier_sku', $line->sku)->exists()) {
                    $material->update(['supplier_sku' => $line->sku]);
                }

                $touched[$material->id] = $material;

                if ($receive && $line->quantity > 0) {
                    $material->adjustStock($line->quantity, $user, mb_substr("Arve {$invoice->invoice_number}", 0, 100));
                    $rolls += $line->quantity;
                }
            }

            $invoice->update(array_filter([
                'prices_applied_at' => now(),
                'received_at' => $receive ? now() : null,
                'received_by' => $receive ? $user?->id : null,
            ], fn ($value) => $value !== null));

            // Keskmine hind kõigi ostude põhjal (see arve on nüüd arvestatud)
            $prices = 0;
            foreach ($touched as $material) {
                $material->refresh()->recalculatePrice();
                $prices += $material->hasPurchasePrice() ? 1 : 0;
            }

            return ['prices' => $prices, 'rolls' => $rolls, 'created' => $created];
        });
    }

    /**
     * Mustand ühendatakse olemasoleva tootega: rullid, arveread, SKU ja uuem hind lähevad sinna, mustand kustub.
     */
    public static function merge(Material $draft, Material $target, ?User $user): Material
    {
        if (! $draft->is_draft || $draft->is($target)) {
            throw new RuntimeException('Ühendada saab ainult mustandit teise tootega.');
        }

        return $draft->mergeInto($target, $user);
    }

    private static function createMaterial(string $brand, string $product, string $color, int $grams): Material
    {
        $catalog = collect(FilamentCatalog::search($brand, $product, $color, 50))
            ->first(fn (array $option) => strcasecmp($option['color'], $color) === 0);

        return Material::create([
            'brand' => $brand,
            'type' => $product,
            'color_name' => $color ?: null,
            'color_hex' => $catalog['hex'] ?? null,
            'roll_grams' => $grams,
            // Sisestaja kontrollib ja kinnitab laolehel
            'is_draft' => true,
        ]);
    }
}
