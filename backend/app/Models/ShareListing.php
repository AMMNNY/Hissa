<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShareListing extends Model
{
    protected $guarded = ['*'];

    protected $hidden = ['request_key', 'seller_id', 'share_lot_id'];

    protected function casts(): array
    {
        return ['shares_count' => 'integer', 'remaining_shares' => 'integer', 'asking_price' => 'decimal:3'];
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(ShareLot::class, 'share_lot_id');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public static function tradableProperties(Builder $query): void
    {
        $query->where('verification_status', 'approved')->whereIn('status', ['open', 'funded'])
            ->whereDoesntHave('sale', fn (Builder $sale) => $sale->where('status', '!=', 'rejected'));
    }
}
