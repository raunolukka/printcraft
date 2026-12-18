<?php

namespace App\Support\Stock;

use InvalidArgumentException;

/**
 * Bambu Lab EU poe arve (PDF-i tekst) → filamendi read.
 * Hind = rea lõppsumma / kogus (hulgisoodustus sees). Arvel on käibemaks 0 % (ühendusesisene käive).
 * Muud tooted (otsikud, printerid) jäetakse vahele.
 */
final class BambuInvoice
{
    /** Bambu filamendi SKU: A00-K0-1.75-1000-SPLFREE (toode-värv-läbimõõt-grammid-pakend). */
    private const FILAMENT_SKU = '/^([A-Z]\d{2})-([A-Z0-9]{1,4})-(1\.75|2\.85)-(\d{3,4})-(SPLFREE|SPL)$/';

    /** Kogus, hind, [allahindlus], [käibemaks], maksusumma, rea summa */
    private const AMOUNTS = '/(?<!\S)(\d{1,4})\s+€\s?([\d.,]+)(?:\s+€\s?([\d.,]+))?(?:\s+(?:[A-Z]{2}\s+)?VAT\s*\([^)]*\))?\s+€\s?([\d.,]+)\s+€\s?([\d.,]+)/u';

    /**
     * @return array{
     *     invoice_number: string, order_number: string|null, invoice_date: string|null, total: float|null,
     *     lines: list<array{product: string, sku: string, color: string, color_code: string|null, packaging: string,
     *         diameter: string, grams: int, quantity: int, list_price: float, discount: float, subtotal: float,
     *         unit_cost: float, gift: bool}>,
     *     skipped: int
     * }
     */
    public static function parse(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);

        if (! preg_match('/Invoice Number:\s*([A-Z0-9-]+)/', $text, $number)) {
            throw new InvalidArgumentException('See ei paista olevat Bambu Lab poe arve (arve numbrit ei leitud).');
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
        $skuRows = array_keys(array_filter($lines, fn ($l) => str_starts_with($l, 'SKU:')));

        $items = [];
        $skipped = 0;

        foreach ($skuRows as $n => $row) {
            $next = $skuRows[$n + 1] ?? count($lines);

            // SKU on rea esimene sõna (samal real võivad olla summad) ja võib jätkuda järgmisel real
            $sku = (string) strtok(trim(substr($lines[$row], 4)), ' ');
            $i = $row + 1;
            while ((str_ends_with($sku, '-') || str_ends_with($sku, '+')) && $i < $next) {
                $sku .= (string) strtok($lines[$i++], ' ');
            }

            if (! preg_match(self::FILAMENT_SKU, $sku, $parts)) {
                $skipped++;

                continue;
            }

            $segment = implode("\n", array_slice($lines, $row, $next - $row));

            if (! preg_match(self::AMOUNTS, $segment, $amounts)) {
                $skipped++;

                continue;
            }

            [$color, $code] = self::variant($segment);

            $quantity = (int) $amounts[1];
            $subtotal = self::money($amounts[5]);

            $items[] = [
                'product' => self::product($lines[$row - 1] ?? '', $parts[1]),
                'sku' => "{$parts[1]}-{$parts[2]}",
                'color' => $color,
                'color_code' => $code,
                'packaging' => str_contains($segment, 'Refill') ? 'refill' : 'spool',
                'diameter' => $parts[3],
                'grams' => (int) $parts[4],
                'quantity' => $quantity,
                'list_price' => self::money($amounts[2]),
                'discount' => self::money($amounts[3] ?? '0'),
                'subtotal' => $subtotal,
                'unit_cost' => $quantity > 0 ? round($subtotal / $quantity, 4) : 0.0,
                'gift' => $subtotal <= 0.0,
            ];
        }

        preg_match('/Order Number:\s*([A-Z0-9-]+)/', $text, $order);
        preg_match('/Invoice Date:\s*(\d{4}-\d{2}-\d{2})/', $text, $date);
        preg_match('/Grand total\s*€\s?([\d.,]+)/', $text, $total);

        return [
            'invoice_number' => $number[1],
            'order_number' => $order[1] ?? null,
            'invoice_date' => $date[1] ?? null,
            'total' => isset($total[1]) ? self::money($total[1]) : null,
            'lines' => $items,
            'skipped' => $skipped,
        ];
    }

    /** @return array{0: string, 1: string|null} värvi nimi ja Bambu värvikood */
    private static function variant(string $segment): array
    {
        // Summad võivad olla värvinime keskel samal real
        $segment = (string) preg_replace(self::AMOUNTS, ' ', $segment);

        if (preg_match('/Variant:\s*(.+?)\s*\(\s*(\d{5})\s*\)/su', $segment, $m)) {
            return [trim((string) preg_replace('/\s+/', ' ', $m[1])), $m[2]];
        }
        if (preg_match('/Variant:\s*([^\/\n]+)/u', $segment, $m)) {
            return [trim($m[1]), null];
        }

        return ['', null];
    }

    /** Toote nimi SKU-le eelnevalt realt, ilma läbimõõduta: „TPU 75A (2.85mm)“ → „TPU 75A“. */
    private static function product(string $line, string $code): string
    {
        // Samal real võivad olla summad: „PLA Basic 5 €14.27 …“
        $line = (string) preg_replace('/\s+\d{1,4}\s+€.*$/u', '', $line);
        $line = trim((string) preg_replace('/\s*\(\s*\d\.\d+\s*mm\s*\)\s*/i', ' ', $line));

        $valid = $line !== '' && ! preg_match('/€|VAT|Variant:|SKU:|Items Qty|^Gift$/i', $line) && mb_strlen($line) <= 60;

        return $valid ? $line : "Bambu {$code}";
    }

    private static function money(string $value): float
    {
        return (float) str_replace(',', '', $value);
    }
}
