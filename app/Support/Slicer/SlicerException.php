<?php

namespace App\Support\Slicer;

use RuntimeException;

class SlicerException extends RuntimeException
{
    /** Bambu Studio: objekt ei mahu plaadile või plaat jäi tühjaks */
    public const DOES_NOT_FIT = -50;

    public function __construct(string $message, public readonly int $slicerCode = 0)
    {
        parent::__construct($message);
    }

    public function doesNotFit(): bool
    {
        return $this->slicerCode === self::DOES_NOT_FIT;
    }
}
