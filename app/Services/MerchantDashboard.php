<?php

namespace App\Services;

use Carbon\CarbonImmutable as Date;
use Illuminate\Support\Facades\DB;

class MerchantDashboard
{
    public function __construct(private Billing $billing) {}

    public function getDashboard(int $merchantId): array
    {
        $today = Date::today();

        $monthStart = $today->startOfMonth()->toDateString();
        $todayString = $today->toDateString();

        $previousMonth = $today->subMonthNoOverflow();
        $previousStart = $previousMonth->startOfMonth()->toDateString();
        $previousEnd = $previousMonth->toDateString();

        // 1. Top 5 customers by current-month usage
        $topCustomers = DB::table('daily_usage as u')
            ->join('customers as c', 'c.id', '=', 'u.customer_id')
            ->where('u.merchant_id', $merchantId)
            ->whereBetween('u.usage_date', [$monthStart, $todayString])
            ->selectRaw('c.id, c.name, SUM(u.units) as units')
            ->groupBy('c.id', 'c.name')
            ->orderByDesc('units')
            ->limit(5)
            ->get();

        // 2. Compare current and previous month usage
        $usageComparison = DB::table('customers as c')
            ->leftJoin('daily_usage as u', function ($join) use (
                $previousStart,
                $todayString,
                $merchantId
            ) {
                $join->on('u.customer_id', '=', 'c.id')
                    ->where('u.merchant_id', '=', $merchantId)
                    ->whereBetween('u.usage_date', [
                        $previousStart,
                        $todayString
                    ]);
            })
            ->where('c.merchant_id', $merchantId)
            ->select('c.id', 'c.name')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN u.usage_date BETWEEN ? AND ? THEN u.units ELSE 0 END), 0) as current_units',
                [$monthStart, $todayString]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN u.usage_date BETWEEN ? AND ? THEN u.units ELSE 0 END), 0) as previous_units',
                [$previousStart, $previousEnd]
            )
            ->groupBy('c.id', 'c.name')
            ->get();

        // 3. Identify customers with usage reduction above 50%
        $churnRisk = $usageComparison
            ->filter(fn ($customer) =>
                (int) $customer->previous_units > 0
                && (int) $customer->current_units * 2
                    < (int) $customer->previous_units
            )
            ->map(function ($customer) {
                $previous = (int) $customer->previous_units;
                $current = (int) $customer->current_units;

                return [
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'current_units' => $current,
                    'previous_units' => $previous,
                    'drop_percentage' => round(
                        (($previous - $current) / $previous) * 100,
                        2
                    ),
                ];
            })
            ->values();

        // 4. Customer subscription and usage metrics
        $customerMetrics = DB::table('segments as s')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->join('plans as p', 'p.id', '=', 's.plan_id')
            ->leftJoin('daily_usage as u', function ($join) use (
                $todayString,
                $merchantId
            ) {
                $join->on('u.customer_id', '=', 's.customer_id')
                    ->where('u.merchant_id', '=', $merchantId)
                    ->whereColumn('u.usage_date', '>=', 's.starts_on')
                    ->where('u.usage_date', '<=', $todayString)
                    // count only the current cycle, not everything since the plan started
                    ->whereRaw("u.usage_date >= CASE WHEN s.cycle = 'yearly' THEN ? ELSE ? END", [
                        Date::today()->startOfYear()->toDateString(),
                        Date::today()->startOfMonth()->toDateString(),
                    ]);
            })
            ->where('c.merchant_id', $merchantId)
            ->where('s.starts_on', '<=', $todayString)
            ->where(function ($query) use ($todayString) {
                $query->whereNull('s.ends_on')
                    ->orWhere('s.ends_on', '>=', $todayString);
            })
            ->select(
                'c.id as customer_id',
                'c.name as customer_name',
                'p.name as plan_name',
                's.cycle',
                's.starts_on',
                's.base_price',
                's.included_units',
                's.overage_rate'
            )
            ->selectRaw('COALESCE(SUM(u.units), 0) as used_units')
            ->groupBy(
                'c.id',
                'c.name',
                'p.name',
                's.cycle',
                's.starts_on',
                's.base_price',
                's.included_units',
                's.overage_rate'
            )
            ->orderBy('c.id')
            ->get()
            ->map(function ($customer) use ($today) {

                [$cycleStart, $cycleEnd] = Billing::period(
                    $customer->cycle,
                    $today
                );

                $cycleDays = Billing::days(
                    $cycleStart->toDateString(),
                    $cycleEnd->toDateString()
                );

                $segmentStart = Date::parse($customer->starts_on);

                $effectiveStart = $segmentStart->greaterThan($cycleStart)
                    ? $segmentStart
                    : $cycleStart;

                $elapsedDays = Billing::days(
                    $effectiveStart->toDateString(),
                    $today->toDateString()
                );

                $allowanceToDate = $cycleDays > 0
                    ? intdiv(
                        (int) $customer->included_units * $elapsedDays,
                        $cycleDays
                    )
                    : 0;

                $usedUnits = (int) $customer->used_units;

                return [
                    'customer_id' => $customer->customer_id,
                    'customer_name' => $customer->customer_name,
                    'active_plan' => $customer->plan_name,
                    'billing_cycle' => $customer->cycle,
                    'used_units' => $usedUnits,
                    'included_units' => (int) $customer->included_units,
                    'allowance_to_date' => $allowanceToDate,

                    'usage_percentage' => $allowanceToDate > 0
                        ? round(
                            ($usedUnits / $allowanceToDate) * 100,
                            2
                        )
                        : ($usedUnits > 0 ? 100 : 0),

                    'remaining_units' => max(
                        0,
                        $allowanceToDate - $usedUnits
                    ),

                    'overage_units' => max(
                        0,
                        $usedUnits - $allowanceToDate
                    ),

                    'cycle_start' => $cycleStart->toDateString(),
                    'cycle_end' => $cycleEnd->toDateString(),
                ];
            })
            ->values();

        // 5. Calculate projected overage
        $projectedOverage = 0;

        DB::table('customers')
            ->where('merchant_id', $merchantId)
            ->select('id')
            ->chunkById(500, function ($customers) use (
                &$projectedOverage,
                $today
            ) {
                foreach ($customers as $customer) {
                    $bill = $this->billing->forCustomer(
                        (int) $customer->id,
                        $today,
                        $today
                    );

                    $projectedOverage += (int) ($bill['overage'] ?? 0);
                }
            });

        // 6. Daily usage trend for the last 30 days
        $dailyTrend = DB::table('daily_usage')
            ->where('merchant_id', $merchantId)
            ->whereBetween('usage_date', [
                $today->subDays(29)->toDateString(),
                $todayString
            ])
            ->selectRaw('usage_date, SUM(units) as units')
            ->groupBy('usage_date')
            ->orderBy('usage_date')
            ->get();

        // 7. Return plain arrays for reliable JSON serialization
        return [
            'merchant_id' => $merchantId,

            'generated_at' => now()->toDateTimeString(),

            'summary' => [
                'total_customers' => DB::table('customers')
                    ->where('merchant_id', $merchantId)
                    ->count(),

                'active_subscriptions' => $customerMetrics->count(),

                'churn_risk_count' => $churnRisk->count(),

                'projected_overage_paise' => $projectedOverage,
            ],

            'top_customers' => $topCustomers->values()->all(),

            'customer_metrics' => $customerMetrics->values()->all(),

            'churn_risk' => $churnRisk->values()->all(),

            'daily_trend' => $dailyTrend->values()->all(),
        ];
    }
}
