<?php

namespace App\Enums;

/**
 * Résultat d'une présentation de badge au poste d'accueil, conservé dans le journal des accès.
 */
enum ScanOutcome: string
{
    case Accepte = 'accepte';
    case DejaPointe = 'deja_pointe';
    case Inconnu = 'inconnu';
    case BadgeInactif = 'badge_inactif';
    case BadgeExpire = 'badge_expire';
    case AgentInactif = 'agent_inactif';
    case QrPerime = 'qr_perime';
    case SansFiche = 'sans_fiche';

    public function label(): string
    {
        return match ($this) {
            self::Accepte => 'Pointage enregistré',
            self::DejaPointe => 'Déjà pointé',
            self::Inconnu => 'Badge non reconnu',
            self::BadgeInactif => 'Badge désactivé',
            self::BadgeExpire => 'Badge expiré',
            self::AgentInactif => 'Agent inactif',
            self::QrPerime => 'QR code périmé : scannez à nouveau le QR du mur',
            self::SansFiche => "Votre compte n'est relié à aucune fiche agent",
        };
    }

    /**
     * Tentative refusée : signalée à l'Admin de sécurité.
     */
    public function isRefused(): bool
    {
        return ! in_array($this, [self::Accepte, self::DejaPointe], true);
    }
}
