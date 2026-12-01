<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Property extends Model
{
    protected $fillable = [
        'title',
        'description',
        'property_type',
        'investment_type',
        'city',
        'address',
        'latitude',
        'longitude',
        'area',
        'bedrooms',
        'bathrooms',
        'total_value',
        'total_shares',
        'offered_shares',
        'share_price',
        'expected_monthly_rent',
        'occupancy_status',
        'target_selling_price',
        'expected_exit_date',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'area' => 'decimal:2',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'total_value' => 'decimal:3',
            'total_shares' => 'integer',
            'offered_shares' => 'integer',
            'share_price' => 'decimal:3',
            'expected_monthly_rent' => 'decimal:3',
            'target_selling_price' => 'decimal:3',
            'expected_exit_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(PropertyImage::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PropertyDocument::class);
    }

    public function investments(): HasMany
    {
        return $this->hasMany(Investment::class);
    }

    public function revenues(): HasMany
    {
        return $this->hasMany(PropertyRevenue::class);
    }

    public function sale(): HasOne
    {
        return $this->hasOne(PropertySale::class);
    }

    public function profitDistributions(): HasMany
    {
        return $this->hasMany(ProfitDistribution::class);
    }
}
