<?php

namespace App\Enums;

enum OvertimeStatus: string
{
    case Validee = 'validee';
    case Refusee = 'refusee';

    public function label(): string
    {
        return match ($this) {
            self::Validee => 'Validées',
            self::Refusee => 'Refusées',
        };
    }
}
