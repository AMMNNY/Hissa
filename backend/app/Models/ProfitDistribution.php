<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfitDistribution extends Model
{
    // Payout records must be assigned explicitly.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'shares_count' => 'integer',
            'amount' => 'decimal:3',
            'distributed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function revenue(): BelongsTo
    {
        return $this->belongsTo(PropertyRevenue::class, 'revenue_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PropertySale::class, 'sale_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
