<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('omit:security-check')]
#[Description('Contrôle la configuration de sécurité de l\'installation (à lancer avant la mise en production)')]
class ControlerSecurite extends Command
{
    public function handle(): int
    {
        $production = app()->environment('production');
        $env = base_path('.env');

        /** @var array<string, array{0: bool, 1: string, 2: bool}> libellé => [conforme, aide, bloquant en production] */
        $controles = [
            'Environnement de production (APP_ENV=production)' => [$production, 'Définir APP_ENV=production.', true],
            'Mode débogage désactivé (APP_DEBUG=false)' => [! config('app.debug'), 'Le mode débogage affiche le code, les chemins et les requêtes dans les erreurs.', true],
            'Site servi en HTTPS (APP_URL)' => [str_starts_with((string) config('app.url'), 'https://'), 'APP_URL doit commencer par https://.', true],
            'Cookie de session réservé à HTTPS' => [(bool) config('session.secure'), 'Définir SESSION_SECURE_COOKIE=true.', true],
            'Cookie de session inaccessible au JavaScript' => [(bool) config('session.http_only'), 'Définir SESSION_HTTP_ONLY=true.', true],
            'Sessions chiffrées (SESSION_ENCRYPT=true)' => [(bool) config('session.encrypt'), 'Recommandé : les sessions sont stockées en base.', false],
            'Durée de session courte (≤ 60 min)' => [(int) config('session.lifetime') <= 60, 'Réduire SESSION_LIFETIME.', false],
            'Journaux sans détail de débogage (LOG_LEVEL ≠ debug)' => [config('logging.channels.single.level') !== 'debug', 'Définir LOG_LEVEL=warning ou error : le niveau debug consigne des données personnelles.', false],
            'Fichier .env lisible par son propriétaire seul (chmod 600)' => [is_file($env) && (fileperms($env) & 0o077) === 0, 'Exécuter chmod 600 .env : il contient les mots de passe de la base.', true],
            'Serveur de développement Vite arrêté (public/hot absent)' => [! is_file(public_path('hot')), 'Supprimer public/hot, sinon les pages chargent leurs scripts depuis le poste de développement.', true],
            'Clé d\'application définie' => [(string) config('app.key') !== '', 'Exécuter php artisan key:generate.', true],
            'Sauvegarde sur un second support (OMIT_BACKUP_COPY_PATH)' => [config('omit.backup.copy_path') !== null, 'Sans copie externe, une panne du disque emporte aussi les sauvegardes.', false],
            'Mot de passe de la base défini' => [(string) config('database.connections.'.config('database.default').'.password') !== '', 'Un compte de base sans mot de passe est accessible à tout le serveur.', true],
            'Compte de base d\'un autre nom que root' => [config('database.connections.'.config('database.default').'.username') !== 'root', 'Utiliser un compte limité à cette base.', true],
        ];

        $erreurs = 0;
        $rows = [];

        foreach ($controles as $libelle => [$conforme, $aide, $bloquant]) {
            $statut = $conforme ? 'OK' : ($bloquant ? 'ÉCHEC' : 'conseil');
            $rows[] = [$statut, $libelle, $conforme ? '' : $aide];

            if (! $conforme && $bloquant && $production) {
                $erreurs++;
            }
        }

        $this->table(['État', 'Contrôle', 'Action'], $rows);

        if (! $production) {
            $this->warn('Environnement « '.app()->environment().' » : les ÉCHEC ci-dessus bloqueront la mise en production.');

            return self::SUCCESS;
        }

        $erreurs === 0 ? $this->info('Configuration conforme.') : $this->error("{$erreurs} contrôle(s) bloquant(s) en échec.");

        return $erreurs === 0 ? self::SUCCESS : self::FAILURE;
    }
}
