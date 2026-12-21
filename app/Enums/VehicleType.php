<?php

namespace App\Enums;

enum VehicleType: string
{
    case Convertible = 'Convertible';
    case Coupe = 'Coupe';
    case Hatchback = 'Hatchback';
    case Pickup = 'Pickup';
    case Sedan = 'Sedan';
    case SUV = 'SUV';
    case Van = 'Van';
    case Wagon = 'Wagon';
    case Other = 'Other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $type): array => [
            'value' => $type->value,
            'label' => $type->value,
        ], self::cases());
    }
}
