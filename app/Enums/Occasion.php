<?php

namespace App\Enums;

enum Occasion: string
{
    case Everyday = 'everyday';
    case Work = 'work';
    case Evening = 'evening';
    case Weekend = 'weekend';
    case Travel = 'travel';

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
