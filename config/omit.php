<?php

use App\Services\Sms\LogSmsGateway;

return [

    /*
    |--------------------------------------------------------------------------
    | Jours non ouvrés
    |--------------------------------------------------------------------------
    |
    | Jours de la semaine exclus du décompte en jours ouvrés (0 = dimanche,
    | 6 = samedi). À confirmer avec le règlement intérieur de l'OMIT.
    |
    */

    'non_working_days' => array_map('intval', explode(',', env('OMIT_NON_WORKING_DAYS', '0,6'))),

    /*
    |--------------------------------------------------------------------------
    | Rappels et SMS
    |--------------------------------------------------------------------------
    |
    | reminder_days : une demande en attente depuis plus de ce nombre de jours
    | déclenche un rappel quotidien aux RH ou au Médecin-Chef (section 3.5).
    | sms_gateway : classe implémentant App\Contracts\SmsGateway.
    |
    */

    'reminder_days' => (int) env('OMIT_REMINDER_DAYS', 3),

    /*
    |--------------------------------------------------------------------------
    | Plafond de solde cumulé
    |--------------------------------------------------------------------------
    |
    | max_balance_days : total de jours disponibles (toutes années confondues)
    | au-delà duquel aucune nouvelle acquisition n'est créditée. 0 = illimité.
    |
    */

    'max_balance_days' => (int) env('OMIT_MAX_BALANCE_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Billets de sortie
    |--------------------------------------------------------------------------
    |
    | exit_pass_max_hours : durée maximale d'une sortie (règle R7 : 2 h).
    |
    */

    'exit_pass_max_hours' => (float) env('OMIT_EXIT_PASS_MAX_HOURS', 2),

    /*
    |--------------------------------------------------------------------------
    | Permissions : quota annuel
    |--------------------------------------------------------------------------
    |
    | permission_annual_days : jours de permission par agent et par année
    | civile, toutes catégories confondues. Le quota repart à zéro chaque
    | 1er janvier, sans report du reliquat. 0 = illimité.
    | permission_half_day_hours : en dessous de ce nombre d'heures sur une
    | date, la permission compte une demi-journée ce jour-là, sinon une journée.
    | workday : horaires de service, seules les heures comprises dans cette
    | plage sont comptées sur chaque date (repli sur la durée réelle pour une
    | permission entièrement hors de ces horaires).
    |
    */

    'permission_annual_days' => (float) env('OMIT_PERMISSION_ANNUAL_DAYS', 10),

    'permission_half_day_hours' => (float) env('OMIT_PERMISSION_HALF_DAY_HOURS', 4),

    'workday' => [
        'start' => env('OMIT_WORKDAY_START', '08:00'),
        'end' => env('OMIT_WORKDAY_END', '17:00'),
    ],

    'sms_gateway' => env('OMIT_SMS_GATEWAY', LogSmsGateway::class),

    /*
    |--------------------------------------------------------------------------
    | Sauvegardes
    |--------------------------------------------------------------------------
    |
    | path : dossier des archives sur le serveur.
    | copy_path : second support (disque externe, partage réseau) où chaque
    | archive est copiée ; vide pour désactiver. retention_days : durée de
    | conservation, au moins 30 jours (section 5 du cahier des charges).
    |
    */

    'backup' => [
        'path' => env('OMIT_BACKUP_PATH') ?: storage_path('app/backups'),
        'copy_path' => env('OMIT_BACKUP_COPY_PATH') ?: null,
        'retention_days' => max(30, (int) env('OMIT_BACKUP_RETENTION_DAYS', 30)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pointage par badge QR (module Admin de sécurité)
    |--------------------------------------------------------------------------
    |
    | duplicate_window_minutes : un second scan dans ce délai est ignoré
    | (« Déjà pointé »). badge_validity_years : durée de validité d'un badge.
    | badge_renewal_alert_days : alerte de renouvellement avant expiration.
    | lost_badge_contact : numéro imprimé au dos du badge.
    | overtime_threshold_minutes : dépassement minimal de l'heure de sortie
    | compté en heures supplémentaires (évite de compter quelques minutes).
    |
    */

    'pointage' => [
        'duplicate_window_minutes' => (int) env('OMIT_POINTAGE_DUPLICATE_MINUTES', 2),
        'badge_validity_years' => (int) env('OMIT_BADGE_VALIDITY_YEARS', 2),
        'badge_renewal_alert_days' => (int) env('OMIT_BADGE_RENEWAL_ALERT_DAYS', 30),
        'lost_badge_contact' => env('OMIT_LOST_BADGE_CONTACT', ''),
        'overtime_threshold_minutes' => (int) env('OMIT_OVERTIME_THRESHOLD_MINUTES', 15),
        // QR mural : renouvelé toutes les 30 secondes ; après le scan, l'agent a 5 minutes pour se connecter.
        'kiosk_rotation_seconds' => (int) env('OMIT_KIOSK_ROTATION_SECONDS', 30),
        'kiosk_claim_minutes' => (int) env('OMIT_KIOSK_CLAIM_MINUTES', 5),
        // Adresse ouverte par les téléphones (ex. http://192.168.0.132). Vide : l'adresse de l'écran mural.
        'kiosk_url' => env('OMIT_KIOSK_URL'),
        // Début du lien imprimé dans le QR des badges (ex. http://192.168.0.132). Vide : APP_URL.
        'badge_url' => env('OMIT_BADGE_URL'),
    ],

];
