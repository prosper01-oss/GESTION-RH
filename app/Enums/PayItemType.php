<?php

namespace App\Enums;

enum PayItemType: string
{
    case Gain = 'gain';
    case Retenue = 'retenue';

    public function label(): string
    {
        return match ($this) {
            self::Gain => 'Gain',
            self::Retenue => 'Retenue',
        };
    }
}
