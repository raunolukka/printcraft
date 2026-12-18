<?php

namespace App\Support\Slicer;

/**
 * Prindiaeg ja filamendi kaal G-koodi kommentaaridest (OrcaSlicer, Bambu Studio).
 * G-kood võib olla kümneid megabaite, seega loetakse ainult algus ja lõpp.
 */
class GcodeStats
{
    private const HEAD = 256 * 1024;

    private const TAIL = 2 * 1024 * 1024;

    /**
     * @return array{seconds: float, grams: float}|null
     */
    public static function fromFile(string $path): ?array
    {
        $size = @filesize($path);
        if (! $size) {
            return null;
        }

        $handle = fopen($path, 'rb');
        $head = (string) fread($handle, min($size, self::HEAD));
        $tail = '';
        if ($size > self::HEAD) {
            fseek($handle, max(self::HEAD, $size - self::TAIL));
            $tail = (string) stream_get_contents($handle);
        }
        fclose($handle);

        return self::fromText($head."\n".$tail);
    }

    /**
     * @return array{seconds: float, grams: float}|null
     */
    public static function fromText(string $text): ?array
    {
        $seconds = null;
        if (preg_match('/;\s*total estimated time:\s*([0-9dhms ]+)/i', $text, $m)
            || preg_match('/;\s*estimated printing time \(normal mode\)\s*=\s*([0-9dhms ]+)/i', $text, $m)) {
            $seconds = self::duration($m[1]);
        }

        $grams = null;
        if (preg_match('/;\s*total filament used \[g\]\s*=\s*([0-9.]+)/i', $text, $m)
            || preg_match('/;\s*total filament weight \[g\]\s*:\s*([0-9.]+)/i', $text, $m)) {
            $grams = (float) $m[1];
        } elseif (preg_match('/;\s*filament used \[g\]\s*=\s*([0-9., ]+)/i', $text, $m)) {
            $grams = array_sum(array_map('floatval', explode(',', $m[1])));
        }

        if ($seconds === null || $grams === null) {
            return null;
        }

        return ['seconds' => $seconds, 'grams' => $grams];
    }

    /**
     * "1d 2h 3m 4s" → sekundid
     */
    public static function duration(string $text): float
    {
        $seconds = 0;
        foreach (['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1] as $unit => $factor) {
            if (preg_match('/(\d+)\s*'.$unit.'\b/', $text, $m)) {
                $seconds += (int) $m[1] * $factor;
            }
        }

        return (float) $seconds;
    }
}
