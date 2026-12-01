<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    public const MAX_BALANCE = '999999999999.999';

    public const RESERVED_WITHDRAWAL_STATUSES = ['pending', 'approved'];

    // The user association and balance must be assigned explicitly.
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'balance' => 'decimal:3',
        ];
    }

    public function availableBalance(?string $reserved = null): string
    {
        // Pending and approved requests reserve funds until settled or rejected.
        $reserved ??= (string) $this->withdrawalRequests()->whereIn('status', self::RESERVED_WITHDRAWAL_STATUSES)->sum('amount');

        return bcsub($this->balance, $reserved, 3);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function withdrawalRequests(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class);
    }
}
