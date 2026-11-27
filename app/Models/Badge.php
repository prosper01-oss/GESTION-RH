<?php

namespace App\Models;

use App\Enums\BadgeStatus;
use Database\Factories\BadgeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Badge QR d'un agent. Le QR code ne contient que le jeton aléatoire, jamais de donnée personnelle.
 */
#[Fillable(['employee_id', 'token', 'issued_on', 'expires_on', 'status', 'issued_by', 'deactivated_at', 'deactivation_reason', 'deactivated_by'])]
#[Hidden(['token'])]
class Badge extends Model
{
    /** @use HasFactory<BadgeFactory> */
    use HasFactory;

    /**
     * Préfixe du contenu du QR code, pour distinguer un badge de l'OMIT de tout autre code.
     */
    /** Premiers badges imprimés : texte « OMIT-B1:jeton », toujours acceptés. */
    public const QR_PREFIX = 'OMIT-B1:';

    public const LINK_PATH = '/badge#';

    protected $attributes = [
        'status' => 'actif',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'expires_on' => 'date',
            'deactivated_at' => 'datetime',
            'status' => BadgeStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deactivator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', BadgeStatus::Actif);
    }

    /**
     * Contenu encodé dans le QR code.
     */
    /**
     * Contenu du QR code : un lien, pour que l'appli de scan d'un téléphone l'ouvre dans le navigateur
     * de l'agent de sécurité connecté. Le jeton est après « # » : il n'est jamais envoyé au serveur dans l'adresse.
     */
    public function qrPayload(): string
    {
        $baseUrl = rtrim(config('omit.pointage.badge_url') ?: config('app.url'), '/');

        return $baseUrl.self::LINK_PATH.$this->token;
    }

    /**
     * Jeton extrait d'une lecture de QR code, ou null si le code n'est pas un badge de l'OMIT.
     */
    public static function tokenFromPayload(string $payload): ?string
    {
        $payload = trim($payload);

        if (str_starts_with($payload, self::QR_PREFIX)) {
            $token = substr($payload, strlen(self::QR_PREFIX));
        } elseif (preg_match('~^https?://[^/\s]+/badge#([A-Za-z0-9]+)$~', $payload, $matches) === 1) {
            $token = $matches[1];
        } else {
            return null;
        }

        return preg_match('/^[A-Za-z0-9]{32,64}$/', $token) === 1 ? $token : null;
    }

    public function isExpired(): bool
    {
        return $this->expires_on->lt(today());
    }

    /**
     * Badge actif expirant dans le délai d'alerte de renouvellement.
     */
    public function expiresSoon(): bool
    {
        return $this->status === BadgeStatus::Actif
            && ! $this->isExpired()
            && $this->expires_on->lte(today()->addDays((int) config('omit.pointage.badge_renewal_alert_days')));
    }
}
