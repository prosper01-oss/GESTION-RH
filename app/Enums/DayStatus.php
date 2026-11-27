<?php

namespace App\Enums;

/**
 * Situation d'un agent pour une journée (annexe Sécurité, section 5.2).
 */
enum DayStatus: string
{
    case Present = 'present';
    case Retard = 'retard';
    case Incomplet = 'incomplet';
    case Absent = 'absent';
    case Conge = 'conge';
    case Permission = 'permission';
    case Repos = 'repos';
    case AVenir = 'a_venir';

    public function label(): string
    {
        return match ($this) {
            self::Present => 'Présent',
            self::Retard => 'En retard',
            self::Incomplet => 'Incomplet',
            self::Absent => 'Absent',
            self::Conge => 'En congé',
            self::Permission => 'En permission',
            self::Repos => 'Jour non travaillé',
            self::AVenir => 'Pas encore arrivé',
        };
    }
}
