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
        $data = BambuInvoice::parse($text);

        if ($data['lines'] === []) {
            throw new RuntimeException("Arvel {$data['invoice_number']} pole filamenti.");
        }

        $existing = PurchaseInvoice::where('invoice_number', $data['invoice_number'])->first();
        if ($existing) {
            return ['invoice' => $existing, 'created' => false];
        }

        $invoice = DB::transaction(function () use ($data, $fileName, $user) {
            $invoice = PurchaseInvoice::create([
                'supplier' => 'Bambu Lab',
                'invoice_number' => $data['invoice_number'],
                'order_number' => $data['order_number'],
                'invoice_date' => $data['invoice_date'],
                'total' => $data['total'],
                'file_name' => $fileName ? mb_substr(basename($fileName), 0, 150) : null,
                'created_by' => $user?->id,
            ]);

            foreach ($data['lines'] as $line) {
                $invoice->lines()->create([
                    'material_id' => self::match($line['sku'], $line['product'], $line['color'])?->id,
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
     * Laotoode arverea jaoks: varem seotud SKU, siis tootja + materjal + värv.
     * „PETG Basic“ arvel sobib ka laos olevaga, kelle materjal on lihtsalt „PETG“.
     */
    public static function match(string $sku, string $product, string $color): ?Material
    {
        $bySku = Material::where('supplier_sku', $sku)->orderByDesc('is_active')->first();
        if ($bySku) {
            return $bySku;
        }

        $types = [mb_strtolower($product)];
        if (preg_match('/^(.+)\s+basic$/i', $product, $m)) {
            $types[] = mb_strtolower($m[1]);
        }
        $color = mb_strtolower(trim($color));

        return Material::query()
            ->where('brand', 'like', '%bambu%')
            ->whereNull('supplier_sku')
            ->get()
            ->filter(fn (Material $m) => in_array(mb_strtolower(trim((string) $m->type)), $types, true)
                && mb_strtolower(trim((string) $m->color_name)) === $color)
            ->sortByDesc('is_active')
            ->first();
    }

    /**
     * Uuendab seotud toodete kilohinnad (uuem arve võidab) ja soovi korral võtab kogused lattu.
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
            $prices = 0;
            $rolls = 0;
            $created = 0;

            foreach ($invoice->lines()->get() as $line) {
                $material = $line->material;

                if ($material === null) {
                    $material = self::createMaterial($line->product, $line->color, $line->grams);
                    $line->update(['material_id' => $material->id]);
                    $created++;
                }

                if ($material->supplier_sku === null && ! Material::where('supplier_sku', $line->sku)->exists()) {
                    $material->update(['supplier_sku' => $line->sku]);
                }

                $isNewer = $material->price_date === null || $invoice->invoice_date === null
                    || $invoice->invoice_date->gte($material->price_date);

                if (! $line->gift && (float) $line->unit_cost > 0 && $isNewer) {
                    $material->update([
                        'price_per_kg' => $line->pricePerKg(),
                        'price_date' => $invoice->invoice_date,
                        'price_source' => $invoice->invoice_number,
                    ]);
                    $prices++;
                }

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

        return DB::transaction(function () use ($draft, $target, $user) {
            if ($draft->stock_rolls > 0) {
                $target->adjustStock($draft->stock_rolls, $user, mb_substr("Ühendatud: {$draft->name}", 0, 100));
            }

            \App\Models\PurchaseInvoiceLine::where('material_id', $draft->id)->update(['material_id' => $target->id]);

            $updates = [];
            if ($target->supplier_sku === null && $draft->supplier_sku !== null) {
                $updates['supplier_sku'] = $draft->supplier_sku;
            }
            $draftIsNewer = $draft->price_per_kg !== null && ($target->price_date === null
                || ($draft->price_date !== null && $draft->price_date->gte($target->price_date)));
            if ($draftIsNewer) {
                $updates += [
                    'price_per_kg' => $draft->price_per_kg,
                    'price_date' => $draft->price_date,
                    'price_source' => $draft->price_source,
                ];
            }
            if ($target->color_hex === null && $draft->color_hex !== null) {
                $updates['color_hex'] = $draft->color_hex;
            }

            $draft->delete();
            if ($updates !== []) {
                $target->update($updates);
            }

            return $target->refresh();
        });
    }

    private static function createMaterial(string $product, string $color, int $grams): Material
    {
        $catalog = collect(FilamentCatalog::search('Bambu Lab', $product, $color, 50))
            ->first(fn (array $option) => strcasecmp($option['color'], $color) === 0);

        return Material::create([
            'brand' => 'Bambu Lab',
            'type' => $product,
            'color_name' => $color ?: null,
            'color_hex' => $catalog['hex'] ?? null,
            'roll_grams' => $grams,
            // Sisestaja kontrollib ja kinnitab laolehel
            'is_draft' => true,
        ]);
    }
}
