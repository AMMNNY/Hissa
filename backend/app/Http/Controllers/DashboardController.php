<?php

namespace App\Http\Controllers;

use App\Models\Investment;
use App\Models\Property;
use App\Models\PropertyRevenue;
use App\Models\PropertySale;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function admin(): JsonResponse
    {
        $investments = Investment::query()->where('status', '!=', 'cancelled');

        return response()->json([
            'users_by_role' => User::query()->selectRaw('role, COUNT(*) AS total')->groupBy('role')->pluck('total', 'role'),
            'properties_by_verification_status' => Property::query()->selectRaw('verification_status, COUNT(*) AS total')
                ->groupBy('verification_status')->pluck('total', 'verification_status'),
            'pending_property_verifications' => Property::where('verification_status', 'pending')->count(),
            'investments_count' => (clone $investments)->count(),
            'total_invested' => $this->amount($investments->sum('total_amount')),
            'recent_transactions' => Transaction::query()->latest('id')->limit(10)->get(),
            'pending_withdrawals' => WithdrawalRequest::where('status', 'pending')->count(),
            'pending_revenues' => PropertyRevenue::where('status', 'pending')->count(),
            'pending_sales' => PropertySale::where('status', 'pending')->count(),
        ]);
    }

    public function users(): JsonResponse
    {
        return response()->json(User::query()->select('id', 'name', 'email', 'role', 'status', 'created_at')
            ->latest('id')->paginate(20));
    }

    public function owner(Request $request): JsonResponse
    {
        $owner = $request->user();
        $properties = $owner->properties();
        $propertyIds = $owner->properties()->select('properties.id')->getQuery();
        $investments = Investment::whereIn('property_id', $propertyIds)->where('status', '!=', 'cancelled');

        return response()->json([
            'properties_count' => (clone $properties)->count(),
            'properties_by_verification_status' => (clone $properties)
                ->selectRaw('verification_status, COUNT(*) AS total')->groupBy('verification_status')->pluck('total', 'verification_status'),
            'total_raised' => $this->amount((clone $investments)->sum('total_amount')),
            'investors_count' => (clone $investments)->distinct()->count('user_id'),
            'purchased_shares' => (int) $investments->sum('shares_count'),
            'pending_revenues' => PropertyRevenue::whereIn('property_id', $propertyIds)->where('status', 'pending')->count(),
            'pending_sales' => PropertySale::whereIn('property_id', $propertyIds)->where('status', 'pending')->count(),
            'actual_earnings' => $this->amount($owner->profitDistributions()->sum('amount')),
            'recent_transactions' => $owner->wallet?->transactions()->latest('id')->limit(10)->get() ?? [],
        ]);
    }

    public function investor(Request $request): JsonResponse
    {
        $investor = $request->user();
        $investments = $investor->investments()->where('status', '!=', 'cancelled');
        $earnings = $investor->profitDistributions();

        return response()->json([
            'wallet_balance' => $investor->wallet?->balance,
            'investments_count' => (clone $investments)->count(),
            'total_invested' => $this->amount($investments->sum('total_amount')),
            'actual_earnings' => $this->amount((clone $earnings)->sum('amount')),
            'earnings_by_day' => $earnings->selectRaw('DATE(distributed_at) AS day, SUM(amount) AS amount')
                ->groupByRaw('DATE(distributed_at)')->oldest('day')->get()
                ->map(fn ($row) => ['day' => $row->day, 'amount' => $this->amount($row->amount)]),
            'recent_transactions' => $investor->wallet?->transactions()->latest('id')->limit(10)->get() ?? [],
        ]);
    }

    private function amount(string|int $amount): string
    {
        return bcadd((string) $amount, '0', 3);
    }
}
