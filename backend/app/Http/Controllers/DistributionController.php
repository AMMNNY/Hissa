<?php

namespace App\Http\Controllers;

use App\Models\ProfitDistribution;
use App\Models\Property;
use App\Models\PropertyRevenue;
use App\Models\PropertySale;
use App\Models\ShareListing;
use App\Models\ShareTrade;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Notifications\AccountNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DistributionController extends Controller
{
    public function revenue(PropertyRevenue $revenue): JsonResponse
    {
        return $this->distribute($revenue);
    }

    public function sale(PropertySale $sale): JsonResponse
    {
        return $this->distribute($sale);
    }

    private function distribute(PropertyRevenue|PropertySale $record): JsonResponse
    {
        $summary = DB::transaction(function () use ($record): array {
            $property = Property::lockForUpdate()->findOrFail($record->property_id);
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
            if ($record->status === 'distributed') {
                return $this->summary($record);
            }
            abort_unless($record->status === 'approved', 409, 'The record must be approved first.');

            $isSale = $record instanceof PropertySale;
            $net = bcsub($isSale ? $record->selling_price : $record->amount, $record->expenses, 3);
            abort_if(bccomp($net, '0', 3) < 0, 409, 'There are no proceeds to distribute because expenses exceed receipts.');

            // Rental requires ownership before the period starts. A sale cutoff includes its entire calendar date.
            $cutoff = $isSale ? $record->sold_at->copy()->addDay()->startOfDay() : $record->period_start->copy()->startOfDay();
            $investments = $property->investments()->whereIn('status', ['active', 'completed']);
            if ($isSale) {
                abort_if((clone $investments)->where('created_at', '>=', $cutoff)->exists()
                    || ShareTrade::where('property_id', $property->id)->where('settled_at', '>=', $cutoff)->exists(),
                    409, 'An ownership transfer was recorded after the sale date.');
            }
            $eligible = ShareTrade::ownershipAt($property, $cutoff);

            $ownerShares = $property->total_shares - array_sum($eligible);
            abort_if($ownerShares < 0, 409, 'Eligible shares exceed the total shares for this property.');
            if ($ownerShares > 0) {
                $eligible[$property->owner_id] = ($eligible[$property->owner_id] ?? 0) + $ownerShares;
            }

            $allocations = $this->splitFils($net, $eligible, $property->total_shares);
            $wallets = Wallet::whereIn('user_id', array_column($allocations, 'user_id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('user_id');
            $distributedAt = now();

            foreach ($allocations as $allocation) {
                $recipient = $allocation['user_id'];
                $wallet = $wallets->get($recipient);
                abort_unless($wallet, 409, 'Every payout recipient must have a wallet.');

                $this->pay($wallet, $record, $allocation, $distributedAt);
            }

            if ($isSale) {
                $property->status = 'closed';
                $property->save();
                $property->investments()->where('status', 'active')->update(['status' => 'completed']);
                ShareListing::where('property_id', $property->id)->where('status', 'open')->update(['status' => 'cancelled']);
            }

            $record->forceFill(['status' => 'distributed', 'distributed_at' => $distributedAt])->save();

            return $this->summary($record);
        }, 3);

        return response()->json($summary);
    }

    private function splitFils(string $net, array $eligible, int $totalShares): array
    {
        $shares = (string) $totalShares;
        $netFils = (int) bcmul($net, '1000', 0);
        $unallocated = $netFils;
        $allocations = [];

        foreach ($eligible as $userId => $shareCount) {
            $product = bcmul((string) $netFils, (string) $shareCount, 0);
            $wholeFils = (int) bcdiv($product, $shares, 0);
            $unallocated -= $wholeFils;
            $allocations[] = [
                'user_id' => $userId, 'shares' => $shareCount, 'fils' => $wholeFils,
                'remainder' => (int) bcmod($product, $shares),
            ];
        }

        // Award spare fils to the largest fractional remainders, breaking ties by user ID.
        usort($allocations, fn (array $left, array $right) => ($right['remainder'] <=> $left['remainder'])
            ?: ($left['user_id'] <=> $right['user_id']));
        for ($index = 0; $index < $unallocated; $index++) {
            $allocations[$index]['fils']++;
        }

        return array_values(array_filter($allocations, fn (array $allocation) => $allocation['fils'] > 0));
    }

    private function pay(Wallet $wallet, PropertyRevenue|PropertySale $record, array $allocation, \DateTimeInterface $distributedAt): void
    {
        $amount = bcdiv((string) $allocation['fils'], '1000', 3);
        $balance = bcadd($wallet->balance, $amount, 3);
        abort_if(bccomp($balance, Wallet::MAX_BALANCE, 3) > 0, 409, 'A recipient wallet cannot receive this payout.');
        $wallet->balance = $balance;
        $wallet->save();

        $transaction = new Transaction;
        $transaction->forceFill([
            'type' => $record instanceof PropertySale ? 'sale_payout' : 'rental_income',
            'amount' => $amount, 'direction' => 'credit', 'status' => 'completed',
        ]);
        $transaction->reference()->associate($record);
        $wallet->transactions()->save($transaction);

        $distribution = new ProfitDistribution;
        $distribution->forceFill([
            'user_id' => $wallet->user_id,
            'property_id' => $record->property_id,
            'shares_count' => $allocation['shares'],
            'amount' => $amount,
            'distributed_at' => $distributedAt,
            'transaction_id' => $transaction->id,
        ]);
        $record->profitDistributions()->save($distribution);

        $wallet->user->notify(new AccountNotification('profit_distributed', [
            'property_id' => $record->property_id, 'distribution_id' => $distribution->id,
            'amount' => $amount, 'type' => $transaction->type,
        ]));
    }

    private function summary(PropertyRevenue|PropertySale $record): array
    {
        return [
            'id' => $record->id,
            'status' => $record->status,
            'distributed_at' => $record->distributed_at,
            'recipients_count' => $record->profitDistributions()->count(),
            'total_distributed' => bcadd((string) $record->profitDistributions()->sum('amount'), '0', 3),
        ];
    }
}
