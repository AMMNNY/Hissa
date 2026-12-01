<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

class ShareTrade extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = ['request_key', 'seller_id', 'buyer_id', 'seller_lot_id', 'seller_cost_basis'];

    protected function casts(): array
    {
        return [
            'shares_count' => 'integer', 'price_per_share' => 'decimal:3', 'proceeds' => 'decimal:3',
            'seller_cost_basis' => 'decimal:3', 'settled_at' => 'datetime',
        ];
    }

    public static function ownershipAt(Property $property, DateTimeInterface $cutoff): array
    {
        $owners = $property->investments()->whereIn('status', ['active', 'completed'])->where('created_at', '<', $cutoff)
            ->selectRaw('user_id, SUM(shares_count) AS shares')->groupBy('user_id')->pluck('shares', 'user_id')
            ->map(fn ($shares) => (int) $shares)->all();

        // A listing reserves shares. Only a settled transfer changes ownership.
        foreach (self::where('property_id', $property->id)->where('settled_at', '<', $cutoff)->cursor() as $trade) {
            $owners[$trade->seller_id] = ($owners[$trade->seller_id] ?? 0) - $trade->shares_count;
            $owners[$trade->buyer_id] = ($owners[$trade->buyer_id] ?? 0) + $trade->shares_count;
        }

        abort_if(min([...array_values($owners), 0]) < 0, 409, 'The ownership history does not reconcile.');

        return array_filter($owners);
    }
}
