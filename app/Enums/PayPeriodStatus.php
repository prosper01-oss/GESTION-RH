<?php

namespace App\Enums;

enum PayPeriodStatus: string
{
    case Ouverte = 'ouverte';
    case Calculee = 'calculee';
    case Validee = 'validee';
    case Cloturee = 'cloturee';

    public function label(): string
    {
        return match ($this) {
            self::Ouverte => 'Ouverte',
            self::Calculee => 'Calculée',
            self::Validee => 'Validée',
            self::Cloturee => 'Clôturée',
        };
    }

    public function canAddVariables(): bool
    {
        return $this === self::Ouverte || $this === self::Calculee;
    }

    public function canCalculate(): bool
    {
        return $this === self::Ouverte || $this === self::Calculee;
    }

    public function canValidate(): bool
    {
        return $this === self::Calculee;
    }

    public function canClose(): bool
    {
        return $this === self::Validee;
    }
}
