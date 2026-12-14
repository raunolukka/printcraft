<?php

namespace App\Enums;

enum DeliveryMethod: string
{
    case ParcelLocker = 'pakiautomaat';
    case Courier = 'kuller';
    case Pickup = 'kohapeal';

    public function label(string $locale = 'et'): string
    {
        return match ([$this, $locale === 'en']) {
            [self::ParcelLocker, false] => 'Pakiautomaat',
            [self::Courier, false] => 'Kuller',
            [self::Pickup, false] => 'Kohapeal',
            [self::ParcelLocker, true] => 'Parcel locker',
            [self::Courier, true] => 'Courier',
            [self::Pickup, true] => 'Pickup',
        };
    }
}
