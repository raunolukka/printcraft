<?php

namespace App\Support\Stock;

use InvalidArgumentException;

/**
 * Creality EU poe arve (PDF-i tekst) → filamendi read.
 * Read: kirjeldus | kogus | ühikuhind | km % | summa km-ta; järgmisel real allahindlus („-€ 7,04“).
 * Rulli hind = (summa − allahindlus) / kogus, ilma käibemaksuta.
 * Kirjeldus võib jätkuda järgmisel real: „… Filament 1kg -“ / „Brown“.
 * Printerid ja muud tooted (kirjelduses pole „Filament“ ja kaalu) jäetakse vahele.
 */
final class CrealityInvoice
{
    public const SUPPLIER = 'Creality';

    /** Kirjelduse algus, kogus (võib olla kirjelduse küljes: „Brown1“), ühikuhind, km %, summa */
    private const ITEM = '/^(.*?)(\d{1,4})\s*€\s?([\d.,]+)\s+\d{1,2}\s?%\s+€\s?([\d.,]+)\s*$/u';

    private const DISCOUNT = '/^-?\s*€\s?([\d.,]+)$/u';

    /** Rea lõpp, kus algab jalus või kokkuvõte */
    private const STOP = '/^(Subtotal|VAT\b|Shipping|Total\b|Provided by|Issued on|Page \d|Invoice number|INVOICE\b)/i';

    public static function matches(string $text): bool
    {
        return (bool) preg_match('/Creality 3D Technology/i', $text) && (bool) preg_match('/Invoice number/i', $text);
    }

    /**
     * @return array{supplier: string, invoice_number: string, order_number: null, invoice_date: string|null, total: float|null,
     *     lines: list<array<string, mixed>>, skipped: int}
     */
    public static function parse(string $text): array
    {
        $text = self::normalize($text);

        if (! self::matches($text) || ! preg_match('/\b(INV-?[A-Z]{2}-?\d{1,10})\b/', $text, $number)) {
            throw new InvalidArgumentException('See ei paista olevat Creality poe arve (arve numbrit ei leitud).');
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));

        /** @var list<array{text: string, quantity: int, unit: float, amount: float, discount: float}> $raw */
        $raw = [];
        $current = null;
        $inTable = false;

        foreach ($lines as $line) {
            if (preg_match('/^Description\s+Quantity/i', $line)) {
                $inTable = true;
                $current = self::flush($raw, $current);

                continue;
            }
            if (! $inTable) {
                continue;
            }
            if (preg_match(self::STOP, $line)) {
                $current = self::flush($raw, $current);
                $inTable = ! preg_match('/^(Subtotal|Total\b)/i', $line) && $inTable;

                continue;
            }

            if (preg_match(self::ITEM, $line, $m)) {
                $current = self::flush($raw, $current);
                $current = [
                    'text' => trim($m[1]),
                    'quantity' => (int) $m[2],
                    'unit' => self::money($m[3]),
                    'amount' => self::money($m[4]),
                    'discount' => 0.0,
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            // Allahindlus; kirjelduse jätk võib tulla ka pärast seda
            if (preg_match(self::DISCOUNT, $line, $m)) {
                $current['discount'] += self::money($m[1]);

                continue;
            }

            // Kirjelduse jätk
            $current['text'] = trim($current['text'].' '.$line);
        }
        self::flush($raw, $current);

        $items = [];
        $skipped = 0;
        foreach ($raw as $row) {
            $item = self::item($row);
            if ($item === null) {
                $skipped++;

                continue;
            }
            $items[] = $item;
        }

        preg_match('/Issued on\s+(\d{1,2}\s+[A-Za-z]+\s+\d{4})/', $text, $date);
        preg_match('/^Total\s+€\s?([\d.,]+)/m', $text, $total);
        $parsedDate = isset($date[1]) ? date_create_immutable($date[1]) : false;

        return [
            'supplier' => self::SUPPLIER,
            // Sidekriipsud võivad tekstist kaduda: „INVEE270“ → „INV-EE-270“
            'invoice_number' => (string) preg_replace('/^INV-?([A-Z]{2})-?(\d+)$/', 'INV-$1-$2', $number[1]),
            'order_number' => null,
            'invoice_date' => $parsedDate ? $parsedDate->format('Y-m-d') : null,
            'total' => isset($total[1]) ? self::money($total[1]) : null,
            'lines' => $items,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $raw
     * @param  array<string, mixed>|null  $current
     */
    private static function flush(array &$raw, ?array $current): null
    {
        if ($current !== null) {
            $raw[] = $current;
        }

        return null;
    }

    /**
     * Kirjeldus → materjal, värv ja kaal: „Hyper PLA RFID 3D Printing Filament 1kg - Viva Magenta“.
     *
     * @param  array{text: string, quantity: int, unit: float, amount: float, discount: float}  $row
     * @return array<string, mixed>|null
     */
    private static function item(array $row): ?array
    {
        $text = (string) preg_replace('/\s+/u', ' ', $row['text']);

        if (! preg_match('/filament/i', $text)
            || ! preg_match('/^(.*?)\b(\d+(?:[.,]\d+)?)\s?(kg|g)\b\s*-?\s*(.*)$/iu', $text, $m)) {
            return null;
        }

        $grams = (int) round((float) str_replace(',', '.', $m[2]) * (strtolower($m[3]) === 'kg' ? 1000 : 1));
        $color = self::color(trim($m[4], " -\t"));

        $product = (string) preg_replace(
            '/\b(Creality|3D|Printing|Filament|Carbon\s+Fiber|\d\.\d+\s?mm)\b/iu',
            ' ',
            $m[1],
        );
        $product = trim((string) preg_replace('/\s+/', ' ', $product), " -");
        // „Hyper PLA CF“ → „Hyper PLA-CF“, „HP ASA“ → „HP-ASA“ nagu karbil
        $product = (string) preg_replace(['/\bPLA CF\b/i', '/^HP ASA\b/i', '/^CR ?(PETG|TPU|PLA|ABS)\b/i'], ['PLA-CF', 'HP-ASA', 'CR-$1'], $product);

        if ($product === '' || $grams < 100 || $row['quantity'] < 1) {
            return null;
        }

        $subtotal = round(max(0.0, $row['amount'] - $row['discount']), 2);

        return [
            'product' => mb_substr($product, 0, 60),
            'sku' => 'CR-'.strtoupper(substr(md5(mb_strtolower("{$product}|{$color}|{$grams}")), 0, 12)),
            'color' => mb_substr($color, 0, 60),
            'color_code' => null,
            'packaging' => 'spool',
            'diameter' => '1.75',
            'grams' => $grams,
            'quantity' => $row['quantity'],
            'list_price' => $row['unit'],
            'discount' => $row['discount'],
            'subtotal' => $subtotal,
            'unit_cost' => round($subtotal / $row['quantity'], 4),
            'gift' => $subtotal <= 0.0,
        ];
    }

    /**
     * Creality arve fondis on osa märke eraalas (U+E000…): sidekriips, sulud, pluss, koolon.
     * PDF-i lugeja võib need anda nii, siis teisendatakse tagasi.
     */
    private static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
        // pdf.js annab sidekriipsu eraldi tükina: „INV  EE  270“, „CR  TPU“
        $text = (string) preg_replace('/[ \t]*\x{E088}[ \t]*/u', '-', $text);
        $text = strtr($text, [
            "\u{E088}" => '-', "\u{E081}" => '(', "\u{E082}" => ')', "\u{E09D}" => '+', "\u{E092}" => ':',
        ]);

        return (string) preg_replace('/[\x{E000}-\x{F8FF}]/u', '', $text);
    }

    /** „black“, „BLACK“ → „Black“; „Viva Magenta“ jääb. */
    private static function color(string $color): string
    {
        $color = trim((string) preg_replace('/\s+/', ' ', $color));

        return $color === mb_strtolower($color) || $color === mb_strtoupper($color)
            ? mb_convert_case(mb_strtolower($color), MB_CASE_TITLE)
            : $color;
    }

    /** „1.087,90“ → 1087.9 */
    private static function money(string $value): float
    {
        return (float) str_replace(['.', ','], ['', '.'], $value);
    }
}
