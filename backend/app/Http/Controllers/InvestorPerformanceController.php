<?php

namespace App\Http\Controllers;

use App\Models\ProfitDistribution;
use App\Models\Property;
use App\Models\PropertySale;
use App\Models\ShareLot;
use App\Models\ShareTrade;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvestorPerformanceController extends Controller
{
    private const TOTALS = [
        'total_invested' => '0.000', 'active_cost_basis' => '0.000', 'rental_income' => '0.000',
        'share_sale_proceeds' => '0.000', 'property_sale_proceeds' => '0.000',
        'capital_recovered' => '0.000', 'realized_profit' => '0.000',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'year' => ['required_with:month', 'integer', 'between:2000,2100'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'property_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $userId = $request->user()->id;
        $year = $filters['year'] ?? null;
        $month = $filters['month'] ?? null;
        $start = $year ? CarbonImmutable::create((int) $year, (int) ($month ?? 1), 1, 0, 0, 0, 'UTC') : null;
        $end = $start ? ($month ? $start->addMonth() : $start->addYear()) : CarbonImmutable::now('UTC')->addSecond();

        return response()->json(DB::transaction(fn () => $this->report($userId, $filters['property_id'] ?? null, $start, $end)));
    }

    private function report(int $userId, ?int $propertyId, ?CarbonImmutable $start, CarbonImmutable $end): array
    {
        $lots = ShareLot::where('user_id', $userId);
        $properties = Property::whereIn('id', (clone $lots)->select('property_id'))->orderBy('title')->get(['id', 'title']);
        $currentYear = CarbonImmutable::now('UTC')->year;
        $firstAcquisition = (clone $lots)->min('acquired_at');
        $firstYear = $firstAcquisition ? max(2000, (int) substr($firstAcquisition, 0, 4)) : $currentYear;
        $selected = $properties->filter(fn (Property $property) => $propertyId === null || $property->id === $propertyId);
        $propertyIds = $selected->modelKeys();
        $byProperty = [];
        $events = [];

        foreach ($selected as $property) {
            $byProperty[$property->id] = self::TOTALS;
        }

        foreach ($lots->whereIn('property_id', $propertyIds)->where('acquired_at', '<', $end)->get() as $lot) {
            $cost = bcmul($lot->cost_per_share, (string) $lot->shares_count, 3);
            $row = &$byProperty[$lot->property_id];
            $row['total_invested'] = bcadd($row['total_invested'], $cost, 3);
            $row['active_cost_basis'] = bcadd($row['active_cost_basis'], $cost, 3);
            $events[] = ['date' => $lot->acquired_at, 'cost' => $cost, 'profit' => '0.000'];
        }
        unset($row);

        foreach (ShareTrade::where('seller_id', $userId)->whereIn('property_id', $propertyIds)->where('settled_at', '<', $end)->get() as $trade) {
            $profit = $this->disposal($byProperty[$trade->property_id], 'share_sale_proceeds', $trade->proceeds, $trade->seller_cost_basis,
                $start === null || $trade->settled_at->gte($start));
            $events[] = ['date' => $trade->settled_at, 'cost' => '0.000', 'profit' => $profit];
        }

        $payouts = ProfitDistribution::where('user_id', $userId)->whereIn('property_id', $propertyIds)
            ->where('distributed_at', '<', $end)->get();
        $salePayouts = $payouts->whereNotNull('sale_id')->keyBy('sale_id');
        foreach ($payouts->whereNotNull('revenue_id') as $payout) {
            if ($start === null || $payout->distributed_at->gte($start)) {
                $row = &$byProperty[$payout->property_id];
                $row['rental_income'] = bcadd($row['rental_income'], $payout->amount, 3);
                $row['realized_profit'] = bcadd($row['realized_profit'], $payout->amount, 3);
                unset($row);
            }
            $events[] = ['date' => $payout->distributed_at, 'cost' => '0.000', 'profit' => $payout->amount];
        }

        foreach (PropertySale::whereIn('property_id', $propertyIds)->where('status', 'distributed')
            ->where('distributed_at', '<', $end)->get() as $sale) {
            // A zero-proceeds sale still disposes of the shares and realizes their full cost as a loss.
            $proceeds = $salePayouts->get($sale->id)?->amount ?? '0.000';
            $basis = $this->finalSaleBasis($userId, $sale);
            $profit = $this->disposal($byProperty[$sale->property_id], 'property_sale_proceeds', $proceeds, $basis,
                $start === null || $sale->distributed_at->gte($start));
            $events[] = ['date' => $sale->distributed_at, 'cost' => '0.000', 'profit' => $profit];
        }

        $totals = self::TOTALS;
        foreach ($byProperty as $row) {
            foreach ($row as $field => $amount) {
                $totals[$field] = bcadd($totals[$field], $amount, 3);
            }
        }

        return [
            'totals' => [...$totals, 'realized_return_percent' => $this->percent($totals['realized_profit'], $totals['total_invested'])],
            'properties' => $properties,
            'years' => range($currentYear, min($currentYear, $firstYear)),
            'by_property' => $selected->map(fn (Property $property) => ['property' => $property, ...$byProperty[$property->id]])->values(),
            'monthly' => $this->monthly($events, $start, $end),
        ];
    }

    private function finalSaleBasis(int $userId, PropertySale $sale): string
    {
        $cutoff = $sale->sold_at->copy()->addDay()->startOfDay();
        $basis = '0.000';
        foreach (ShareLot::where('user_id', $userId)->where('property_id', $sale->property_id)
            ->where('acquired_at', '<', $cutoff)
            ->withSum(['sales as sold_shares' => fn ($query) => $query->where('settled_at', '<', $cutoff)], 'shares_count')->get() as $lot) {
            $basis = bcadd($basis, bcmul($lot->cost_per_share, (string) ($lot->shares_count - (int) $lot->sold_shares), 3), 3);
        }

        return $basis;
    }

    private function disposal(array &$row, string $field, string $proceeds, string $basis, bool $inPeriod): string
    {
        $row['active_cost_basis'] = bcsub($row['active_cost_basis'], $basis, 3);
        $profit = bcsub($proceeds, $basis, 3);
        if ($inPeriod) {
            $row[$field] = bcadd($row[$field], $proceeds, 3);
            $recovered = bccomp($proceeds, $basis, 3) < 0 ? $proceeds : $basis;
            $row['capital_recovered'] = bcadd($row['capital_recovered'], $recovered, 3);
            $row['realized_profit'] = bcadd($row['realized_profit'], $profit, 3);
        }

        return $profit;
    }

    private function monthly(array $events, ?CarbonImmutable $start, CarbonImmutable $end): array
    {
        $months = [];
        foreach ($events as ['date' => $date, 'cost' => $cost, 'profit' => $profit]) {
            $key = $date->format('Y-m');
            $months[$key]['cost'] = bcadd($months[$key]['cost'] ?? '0.000', $cost, 3);
            $months[$key]['profit'] = bcadd($months[$key]['profit'] ?? '0.000', $profit, 3);
        }
        ksort($months);
        $first = $start ?? (array_key_first($months) ? CarbonImmutable::parse(array_key_first($months).'-01', 'UTC') : null);
        if ($first === null) {
            return [];
        }

        // The first visible point includes prior realized results for the same property filter.
        $capital = $profit = '0.000';
        $rows = [];
        foreach ($months as $key => $totals) {
            if ($key >= $first->format('Y-m')) {
                break;
            }
            $capital = bcadd($capital, $totals['cost'], 3);
            $profit = bcadd($profit, $totals['profit'], 3);
        }
        for ($month = $first; $month < $end; $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $net = $months[$key]['profit'] ?? '0.000';
            $capital = bcadd($capital, $months[$key]['cost'] ?? '0.000', 3);
            $profit = bcadd($profit, $net, 3);
            $rows[] = [
                'month' => $key, 'realized_profit' => $net, 'cumulative_profit' => $profit,
                'cumulative_return_percent' => $this->percent($profit, $capital),
            ];
        }

        return $rows;
    }

    private function percent(string $profit, string $capital): ?string
    {
        return bccomp($capital, '0', 3) === 0 ? null : bcdiv(bcmul($profit, '100', 3), $capital, 2);
    }
}
