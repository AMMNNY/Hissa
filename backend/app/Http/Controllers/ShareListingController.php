<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\ShareListing;
use App\Models\ShareLot;
use App\Models\ShareTrade;
use App\Models\Transaction;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShareListingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['mine' => ['sometimes', 'boolean'], 'property_id' => ['sometimes', 'integer', 'min:1']]);
        $user = $request->user();
        $query = ShareListing::query()->with('property:id,title,city,status,investment_type')
            ->withExists(['property as tradable' => fn ($property) => ShareListing::tradableProperties($property)]);

        if (! empty($filters['mine'])) {
            $query->where('seller_id', $user->id);
        } else {
            $query->where('status', 'open')->where('remaining_shares', '>', 0)->where('seller_id', '!=', $user->id)
                ->whereHas('seller', fn ($seller) => $seller->where('status', 'active'))
                ->whereHas('property', fn ($property) => ShareListing::tradableProperties($property));
        }

        if (isset($filters['property_id'])) {
            $query->where('property_id', $filters['property_id']);
        }

        return response()->json($query->latest('id')->paginate(12)->withQueryString());
    }

    public function show(Request $request, ShareListing $listing): JsonResponse
    {
        $userId = $request->user()->id;
        $listing = ShareListing::query()->with('property:id,title,city,status,investment_type')
            ->withExists(['property as tradable' => fn ($property) => ShareListing::tradableProperties($property)])->findOrFail($listing->id);
        $isSeller = $listing->seller_id === $userId;
        $isBuyer = ShareTrade::where('share_listing_id', $listing->id)->where('buyer_id', $userId)->exists();
        abort_unless($isSeller || $isBuyer || ($listing->tradable && $listing->status === 'open'
            && $listing->seller()->where('status', 'active')->exists()), 404);

        return response()->json([...$listing->toArray(), 'is_seller' => $isSeller,
            'tradable' => $listing->tradable && $listing->seller()->where('status', 'active')->exists()]);
    }

    public function holdings(Request $request): JsonResponse
    {
        $filters = $request->validate(['property_id' => ['sometimes', 'integer', 'min:1']]);
        $lots = ShareLot::where('user_id', $request->user()->id)
            ->when(isset($filters['property_id']), fn ($query) => $query->where('property_id', $filters['property_id']))
            ->with('property:id,title,city,status,investment_type')
            ->withExists(['property as tradable' => fn ($property) => ShareListing::tradableProperties($property)])
            ->withSum('sales as sold_shares', 'shares_count')
            ->withSum(['listings as reserved_shares' => fn ($query) => $query->where('status', 'open')], 'remaining_shares')
            ->whereHas('property', fn ($property) => $property->where('status', '!=', 'closed'))
            ->whereRaw('share_lots.shares_count > (select coalesce(sum(share_trades.shares_count), 0) from share_trades where share_trades.seller_lot_id = share_lots.id)')
            ->latest('id')->paginate(12)->withQueryString();

        return response()->json($lots->through(fn (ShareLot $lot) => [
            ...$lot->toArray(),
            'owned_shares' => $lot->ownedShares(),
            'reserved_shares' => $lot->reservedShares(),
            'available_shares' => $lot->ownedShares() - $lot->reservedShares(),
        ]));
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['request_key' => $request->header('Idempotency-Key')]);
        $data = $request->validate([
            'share_lot_id' => ['required', 'integer', 'min:1'],
            'shares_count' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'asking_price' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:'.Wallet::MAX_BALANCE],
            'request_key' => ['required', 'uuid'],
        ]);
        $seller = $request->user();
        $lot = ShareLot::where('user_id', $seller->id)->findOrFail($data['share_lot_id']);
        $key = strtolower($data['request_key']);

        [$listing, $created] = DB::transaction(function () use ($seller, $lot, $data, $key): array {
            $property = Property::lockForUpdate()->findOrFail($lot->property_id);
            // Property mutations are serialized per property. The wallet also serializes seller request keys.
            $seller->wallet()->lockForUpdate()->firstOrFail();
            $existing = ShareListing::where('seller_id', $seller->id)->where('request_key', $key)->first();
            if ($existing) {
                abort_unless($existing->share_lot_id === $lot->id && $existing->shares_count === (int) $data['shares_count']
                    && bccomp($existing->asking_price, (string) $data['asking_price'], 3) === 0, 409, 'This request key was used for a different listing.');

                return [$existing, false];
            }

            $this->ensureTradable($property);
            $shares = (int) $data['shares_count'];
            abort_if($shares > $lot->ownedShares() - $lot->reservedShares(), 409, 'You do not have enough unreserved shares.');
            abort_if(bccomp(bcmul((string) $data['asking_price'], (string) $shares, 3), Wallet::MAX_BALANCE, 3) > 0,
                422, 'The listing value is too large.');

            $listing = new ShareListing;
            $listing->forceFill([
                'share_lot_id' => $lot->id, 'seller_id' => $seller->id, 'property_id' => $property->id,
                'shares_count' => $shares, 'remaining_shares' => $shares, 'asking_price' => $data['asking_price'],
                'status' => 'open', 'request_key' => $key,
            ])->save();

            return [$listing, true];
        }, 3);

        return response()->json($listing, $created ? 201 : 200);
    }

    public function cancel(Request $request, ShareListing $listing): JsonResponse
    {
        abort_unless($listing->seller_id === $request->user()->id, 404);

        return DB::transaction(function () use ($listing): JsonResponse {
            Property::lockForUpdate()->findOrFail($listing->property_id);
            $locked = ShareListing::lockForUpdate()->findOrFail($listing->id);
            abort_if($locked->status === 'filled', 409, 'This listing has already sold out.');
            if ($locked->status === 'open') {
                $locked->forceFill(['status' => 'cancelled'])->save();
            }

            return response()->json($locked);
        }, 3);
    }

    public function purchase(Request $request, ShareListing $listing): JsonResponse
    {
        $request->merge(['request_key' => $request->header('Idempotency-Key')]);
        $data = $request->validate([
            'shares_count' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'request_key' => ['required', 'uuid'],
        ]);
        $buyer = $request->user();
        $key = strtolower($data['request_key']);
        $shares = (int) $data['shares_count'];

        [$trade, $created] = DB::transaction(function () use ($listing, $buyer, $key, $shares): array {
            $property = Property::lockForUpdate()->findOrFail($listing->property_id);
            $locked = ShareListing::lockForUpdate()->findOrFail($listing->id);
            abort_if($buyer->id === $locked->seller_id, 409, 'You cannot buy your own shares.');
            $wallets = Wallet::whereIn('user_id', [$buyer->id, $locked->seller_id])->orderBy('id')->lockForUpdate()->get()->keyBy('user_id');
            $buyerWallet = $wallets->get($buyer->id);
            $sellerWallet = $wallets->get($locked->seller_id);
            abort_unless($buyerWallet && $sellerWallet, 409, 'Both parties must have a wallet.');
            $existing = ShareTrade::where('buyer_id', $buyer->id)->where('request_key', $key)->first();
            if ($existing) {
                abort_unless($existing->share_listing_id === $locked->id && $existing->shares_count === $shares,
                    409, 'This request key was used for a different trade.');

                return [$existing, false];
            }

            $this->ensureTradable($property);
            abort_unless($locked->seller()->where('status', 'active')->exists(), 409, 'The seller is unavailable.');
            abort_unless($locked->status === 'open' && $shares <= $locked->remaining_shares, 409, 'Not enough listed shares are available.');
            $lot = $locked->lot;
            abort_unless($lot->ownedShares() >= $lot->reservedShares(), 409, 'The reserved shares do not reconcile.');
            $proceeds = bcmul($locked->asking_price, (string) $shares, 3);
            abort_if(bccomp($buyerWallet->availableBalance(), $proceeds, 3) < 0, 409, 'The wallet has insufficient available funds.');
            $sellerBalance = bcadd($sellerWallet->balance, $proceeds, 3);
            abort_if(bccomp($sellerBalance, Wallet::MAX_BALANCE, 3) > 0, 409, 'The seller wallet cannot receive this payment.');

            $now = now();
            $buyerLot = new ShareLot;
            $buyerLot->forceFill([
                'property_id' => $property->id, 'user_id' => $buyer->id, 'shares_count' => $shares,
                'cost_per_share' => $locked->asking_price, 'acquired_at' => $now,
            ])->save();

            $trade = new ShareTrade;
            $trade->forceFill([
                'share_listing_id' => $locked->id, 'property_id' => $property->id,
                'seller_lot_id' => $lot->id, 'buyer_lot_id' => $buyerLot->id,
                'seller_id' => $locked->seller_id, 'buyer_id' => $buyer->id, 'shares_count' => $shares,
                'price_per_share' => $locked->asking_price, 'proceeds' => $proceeds,
                'seller_cost_basis' => bcmul($lot->cost_per_share, (string) $shares, 3),
                'request_key' => $key, 'settled_at' => $now,
            ])->save();

            $buyerWallet->balance = bcsub($buyerWallet->balance, $proceeds, 3);
            $buyerWallet->save();
            $sellerWallet->balance = $sellerBalance;
            $sellerWallet->save();
            $this->recordPayment($buyerWallet, $trade, 'share_purchase', 'debit', $key);
            $this->recordPayment($sellerWallet, $trade, 'share_sale', 'credit');

            $remaining = $locked->remaining_shares - $shares;
            $locked->forceFill(['remaining_shares' => $remaining, 'status' => $remaining ? 'open' : 'filled'])->save();

            return [$trade, true];
        }, 3);

        return response()->json($trade, $created ? 201 : 200);
    }

    private function ensureTradable(Property $property): void
    {
        abort_unless($property->verification_status === 'approved' && in_array($property->status, ['open', 'funded'], true)
            && ! $property->sale()->where('status', '!=', 'rejected')->exists(), 409, 'This property is not open for share trading.');
    }

    private function recordPayment(Wallet $wallet, ShareTrade $trade, string $type, string $direction, ?string $key = null): void
    {
        $transaction = new Transaction;
        $transaction->forceFill([
            'type' => $type, 'amount' => $trade->proceeds, 'direction' => $direction, 'status' => 'completed', 'request_key' => $key,
        ]);
        $transaction->reference()->associate($trade);
        $wallet->transactions()->save($transaction);
    }
}
