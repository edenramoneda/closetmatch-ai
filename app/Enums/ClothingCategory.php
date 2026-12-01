<?php

namespace App\Enums;

enum ClothingCategory: string
{
    case Top = 'top';
    case Bottom = 'bottom';
    case Dress = 'dress';
    case Outerwear = 'outerwear';
    case Shoes = 'shoes';
    case Accessory = 'accessory';
    case Other = 'other';

    public function label(): string
    {
        return str($this->value)->title()->toString();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
