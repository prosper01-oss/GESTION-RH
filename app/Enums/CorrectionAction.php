<?php

namespace App\Enums;

enum CorrectionAction: string
{
    case Ajout = 'ajout';
    case Modification = 'modification';
    case Annulation = 'annulation';

    public function label(): string
    {
        return match ($this) {
            self::Ajout => 'Pointage ajouté',
            self::Modification => 'Pointage modifié',
            self::Annulation => 'Pointage annulé',
        };
    }
}
