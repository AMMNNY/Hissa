<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Transaction extends Model
{
    // Ledger entries must be assigned explicitly.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function profitDistribution(): HasOne
    {
        return $this->hasOne(ProfitDistribution::class);
    }
}
