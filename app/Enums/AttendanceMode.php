<?php

namespace App\Enums;

enum AttendanceMode: string
{
    case Scan = 'scan';
    case Manuel = 'manuel';
    case Borne = 'borne';

    public function label(): string
    {
        return match ($this) {
            self::Scan => 'Scan du badge',
            self::Manuel => 'Saisie manuelle',
            self::Borne => 'QR mural (téléphone)',
        };
    }
}
