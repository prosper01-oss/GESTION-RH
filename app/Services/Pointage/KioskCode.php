<?php

namespace App\Services\Pointage;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * QR code mural du poste d'accueil : l'agent le scanne avec son téléphone pour pointer.
 *
 * Le code change à chaque période (30 secondes par défaut) et se déduit de la clé de l'application :
 * rien n'est stocké. Une photo du QR devient inutilisable dès la période suivante.
 * Le scan donne un « ticket » chiffré, valable quelques minutes, le temps de se connecter si besoin.
 */
class KioskCode
{
    /**
     * @return array{code: string, expires_in: int, rotation: int}
     */
    public function current(): array
    {
        $rotation = $this->rotation();
        $now = now()->getTimestamp();

        return [
            'code' => $this->codeFor(intdiv($now, $rotation)),
            'expires_in' => $rotation - ($now % $rotation),
            'rotation' => $rotation,
        ];
    }

    /**
     * Code de la période en cours ou de la précédente : un scan juste au changement de QR reste accepté.
     */
    public function isValid(string $code): bool
    {
        $window = intdiv(now()->getTimestamp(), $this->rotation());

        return hash_equals($this->codeFor($window), $code) || hash_equals($this->codeFor($window - 1), $code);
    }

    public function issueClaim(): string
    {
        return Crypt::encryptString('omit-borne:'.now()->getTimestamp());
    }

    public function isClaimValid(string $claim): bool
    {
        try {
            $value = Crypt::decryptString($claim);
        } catch (DecryptException) {
            return false;
        }

        if (! preg_match('/^omit-borne:(\d+)$/', $value, $matches)) {
            return false;
        }

        $issuedAt = (int) $matches[1];

        return $issuedAt <= now()->getTimestamp()
            && $issuedAt > now()->subMinutes((int) config('omit.pointage.kiosk_claim_minutes'))->getTimestamp();
    }

    private function codeFor(int $window): string
    {
        return substr(hash_hmac('sha256', 'omit-borne:'.$window, (string) config('app.key')), 0, 32);
    }

    private function rotation(): int
    {
        return max(10, (int) config('omit.pointage.kiosk_rotation_seconds'));
    }
}
