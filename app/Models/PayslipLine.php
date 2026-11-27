<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['payslip_id', 'pay_item_id', 'label', 'type', 'base', 'rate', 'amount', 'display_order'])]
class PayslipLine extends Model
{
    protected function casts(): array
    {
        return [
            'base' => 'decimal:2',
            'rate' => 'decimal:6',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Payslip, $this>
     */
    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    /**
     * @return BelongsTo<PayItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PayItem::class, 'pay_item_id');
    }
}
