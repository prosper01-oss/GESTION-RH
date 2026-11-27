<?php

namespace App\Models;

use App\Enums\PayPeriodStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['year', 'month', 'status', 'opened_by', 'calculated_at', 'validated_at', 'closed_at', 'validated_by', 'notes'])]
class PayPeriod extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => PayPeriodStatus::class,
            'calculated_at' => 'datetime',
            'validated_at' => 'datetime',
            'closed_at' => 'datetime',
            'year' => 'integer',
            'month' => 'integer',
        ];
    }

    public function label(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return HasMany<PayVariable, $this>
     */
    public function variables(): HasMany
    {
        return $this->hasMany(PayVariable::class);
    }
}
