<?php

namespace App\Support\Stock;

use InvalidArgumentException;

/**
 * Ostuarve tekst → tarnija järgi õige lugeja. Uue tarnija lisamiseks tee samasugune klass
 * (matches + parse) ja lisa see siia.
 */
final class SupplierInvoice
{
    /**
     * @return array{supplier: string, invoice_number: string, order_number: string|null, invoice_date: string|null,
     *     total: float|null, lines: list<array<string, mixed>>, skipped: int}
     */
    public static function parse(string $text): array
    {
        if (CrealityInvoice::matches($text)) {
            return CrealityInvoice::parse($text);
        }

        if (preg_match('/Invoice Number:/', $text)) {
            return ['supplier' => 'Bambu Lab'] + BambuInvoice::parse($text);
        }

        throw new InvalidArgumentException('Arvet ei tuntud ära. Praegu oskab rakendus lugeda Bambu Labi ja Creality poe arveid.');
    }
}
