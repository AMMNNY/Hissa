<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PropertyRevenue extends Model
{
    protected $fillable = [
        'amount',
        'expenses',
        'period_start',
        'period_end',
        'proof_path',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
            'expenses' => 'decimal:3',
            'period_start' => 'date',
            'period_end' => 'date',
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
        return $this->hasMany(ProfitDistribution::class, 'revenue_id');
    }
}
