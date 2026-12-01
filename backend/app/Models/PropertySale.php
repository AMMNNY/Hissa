<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertySale extends Model
{
    protected $fillable = [
        'selling_price',
        'expenses',
        'sold_at',
        'proof_path',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:3',
            'expenses' => 'decimal:3',
            'sold_at' => 'date',
            'distributed_at' => 'datetime',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function profitDistributions(): HasMany
    {
        return $this->hasMany(ProfitDistribution::class, 'sale_id');
    }
}
