<?php

namespace App\Enums;

enum ClothingStyle: string
{
    case Casual = 'casual';
    case Formal = 'formal';
    case Minimalist = 'minimalist';
    case Streetwear = 'streetwear';
    case SmartCasual = 'smart_casual';
    case Athletic = 'athletic';
    case Other = 'other';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->title()->toString();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
