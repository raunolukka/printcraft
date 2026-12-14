<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Inquiry = 'paring';
    case Quoted = 'pakkumine';
    case Confirmed = 'kinnitatud';
    case Printing = 'printimisel';
    case Ready = 'valmis';
    case Delivered = 'uleantud';
    case Cancelled = 'tuhistatud';

    public function label(): string
    {
        return match ($this) {
            self::Inquiry => 'Päring',
            self::Quoted => 'Pakkumine saadetud',
            self::Confirmed => 'Kinnitatud',
            self::Printing => 'Printimisel',
            self::Ready => 'Valmis',
            self::Delivered => 'Üle antud',
            self::Cancelled => 'Tühistatud',
        };
    }

    /**
     * Tellimus on veel töös (ei ole üle antud ega tühistatud).
     */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Delivered, self::Cancelled], true);
    }

    /**
     * Tailwindi klass staatuse täpile. Värvid erinevad ka heleduse poolest.
     */
    public function dotClass(): string
    {
        return match ($this) {
            self::Inquiry => 'bg-amber-500',
            self::Quoted => 'bg-pc-lavender ring-1 ring-pc-600',
            self::Confirmed => 'bg-pc-600',
            self::Printing => 'bg-sky-600',
            self::Ready => 'bg-emerald-600',
            self::Delivered => 'bg-zinc-400',
            self::Cancelled => 'bg-zinc-200 ring-1 ring-zinc-400',
        };
    }
}
