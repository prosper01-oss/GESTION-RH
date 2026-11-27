<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['key', 'label', 'value', 'effective_from', 'created_by'])]
class PayConfig extends Model
{
    protected function casts(): array
    {
        return [
            'value' => 'decimal:6',
            'effective_from' => 'date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Valeur en vigueur pour une clé donnée à une date donnée.
     */
    public static function valueAt(string $key, ?Carbon $date = null): ?string
    {
        return static::query()
            ->where('key', $key)
            ->where('effective_from', '<=', ($date ?? now())->toDateString())
            ->orderByDesc('effective_from')
            ->value('value');
    }

    /**
     * Toutes les clés connues avec leur valeur la plus récente à la date donnée.
     *
     * @return array<string, string>
     */
    public static function allCurrentAt(?Carbon $date = null): array
    {
        return static::query()
            ->where('effective_from', '<=', ($date ?? now())->toDateString())
            ->orderByDesc('effective_from')
            ->get()
            ->unique('key')
            ->pluck('value', 'key')
            ->all();
    }

    public function scopeForKey(Builder $query, string $key): void
    {
        $query->where('key', $key)->orderByDesc('effective_from');
    }
}
