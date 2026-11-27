<?php

namespace App\Enums;

enum PaymentMode: string
{
    case Virement = 'virement';
    case MobileMoney = 'mobile_money';
    case Especes = 'especes';

    public function label(): string
    {
        return match ($this) {
            self::Virement => 'Virement bancaire',
            self::MobileMoney => 'Mobile Money',
            self::Especes => 'Espèces',
        };
    }
}
