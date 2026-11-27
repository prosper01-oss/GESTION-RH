<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

#[Fillable(['min_amount', 'max_amount', 'rate', 'effective_from', 'created_by'])]
class PayIrsaBracket extends Model
{
    protected function casts(): array
    {
        return [
            'min_amount' => 'integer',
            'max_amount' => 'integer',
            'rate' => 'decimal:4',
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
     * Barème IRSA en vigueur à une date donnée, trié par min_amount croissant.
     *
     * @return Collection<int, static>
     */
    public static function currentAt(?Carbon $date = null): Collection
    {
        $latestDate = static::query()
            ->where('effective_from', '<=', ($date ?? now())->toDateString())
            ->max('effective_from');

        if ($latestDate === null) {
            return collect();
        }

        return static::query()
            ->where('effective_from', $latestDate)
            ->orderBy('min_amount')
            ->get();
    }
}
