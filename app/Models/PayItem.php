<?php

namespace App\Models;

use App\Enums\PayItemType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'type', 'is_cnaps_base', 'is_irsa_base', 'is_capped', 'is_system', 'is_active', 'display_order'])]
class PayItem extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => PayItemType::class,
            'is_cnaps_base' => 'boolean',
            'is_irsa_base' => 'boolean',
            'is_capped' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeGains(Builder $query): void
    {
        $query->where('type', PayItemType::Gain->value);
    }

    public function scopeRetenues(Builder $query): void
    {
        $query->where('type', PayItemType::Retenue->value);
    }
}
