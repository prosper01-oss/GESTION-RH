<?php

namespace App\Enums;

/**
 * Cycle de vie d'un badge du personnel (annexe Sécurité, section 4.5).
 */
enum BadgeStatus: string
{
    case Actif = 'actif';
    case Perdu = 'perdu';
    case Desactive = 'desactive';
    case Remplace = 'remplace';

    public function label(): string
    {
        return match ($this) {
            self::Actif => 'Actif',
            self::Perdu => 'Perdu ou volé',
            self::Desactive => 'Désactivé',
            self::Remplace => 'Remplacé',
        };
    }
}
