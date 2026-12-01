<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShareLot extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['shares_count' => 'integer', 'cost_per_share' => 'decimal:3', 'acquired_at' => 'datetime'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function investment(): BelongsTo
    {
        return $this->belongsTo(Investment::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ShareListing::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(ShareTrade::class, 'seller_lot_id');
    }

    public function ownedShares(): int
    {
        $sold = array_key_exists('sold_shares', $this->attributes) ? $this->sold_shares : $this->sales()->sum('shares_count');

        return $this->shares_count - (int) $sold;
    }

    public function reservedShares(): int
    {
        $reserved = array_key_exists('reserved_shares', $this->attributes)
            ? $this->reserved_shares
            : $this->listings()->where('status', 'open')->sum('remaining_shares');

        return (int) $reserved;
    }
}
