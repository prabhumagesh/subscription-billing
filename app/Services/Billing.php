<?php
namespace App\Services;

use Carbon\CarbonImmutable as Date;
use Illuminate\Support\Facades\DB;

class Billing
{
    public static function period(string $cycle, Date $day): array
    {
        return $cycle === 'yearly'
            ? [$day->startOfYear(), $day->endOfYear()->startOfDay()]
            : [$day->startOfMonth(), $day->endOfMonth()->startOfDay()];
    }

    public static function days(string $from, string $to): int
    {
        return (int) Date::parse($from)->diffInDays(Date::parse($to)) + 1;
    }

    /** Pure maths. Each line: days, base_price, included_units, overage_rate, units. */
    public static function calculate(int $cycleDays, array $lines): array
    {
        $base = $overage = 0;
        foreach ($lines as &$l) {
            $l['base'] = (int) round($l['base_price'] * $l['days'] / $cycleDays);
            $l['allowance'] = intdiv($l['included_units'] * $l['days'], $cycleDays);
            $l['overage'] = (int) round(max(0, $l['units'] - $l['allowance']) * $l['overage_rate'] / 1000);
            $base += $l['base'];
            $overage += $l['overage'];
        }
        return ['base' => $base, 'overage' => $overage, 'total' => $base + $overage, 'lines' => $lines];
    }

    /** Recomputes (never increments) daily totals, so re-running is safe. */
    public static function aggregate(array $customerIds, string $from, string $to): void
    {
        DB::table('usage_events')
            ->whereIn('customer_id', $customerIds)->whereBetween('usage_date', [$from, $to])
            ->selectRaw('merchant_id, customer_id, usage_date, SUM(units) as units')
            ->groupBy('merchant_id', 'customer_id', 'usage_date')
            ->get()->chunk(1000)->each(fn ($rows) => DB::table('daily_usage')->upsert(
                $rows->map(fn ($r) => (array) $r)->all(), ['customer_id', 'usage_date'], ['units']
            ));
    }

    /** Bill (or, with $projectAt, forecast) one customer's cycle containing $day. */
    public function forCustomer(int $customerId, Date $day, ?Date $projectAt = null): ?array
    {
        $current = DB::table('segments')->where('customer_id', $customerId)
            ->where('starts_on', '<=', $day->toDateString())->orderByDesc('starts_on')->first();
        if (! $current) return null;

        [$start, $end] = self::period($current->cycle, $day);
        [$s, $e] = [$start->toDateString(), $end->toDateString()];
        $segments = DB::table('segments')->where('customer_id', $customerId)
            ->where('starts_on', '<=', $e)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $s))
            ->orderBy('starts_on')->get();

        $lines = [];
        foreach ($segments as $seg) {
            $from = max(substr($seg->starts_on, 0, 10), $s);
            $to = min(substr($seg->ends_on ?? $e, 0, 10), $e);
            $units = (int) DB::table('daily_usage')->where('customer_id', $customerId)
                ->whereBetween('usage_date', [$from, $to])->sum('units');
            if ($projectAt && $seg->ends_on === null) {
                $elapsed = self::days($from, $projectAt->toDateString());
                $units = (int) round($units * self::days($from, $to) / max(1, $elapsed));
            }
            $lines[] = [
                'plan_id' => $seg->plan_id, 'from' => $from, 'to' => $to,
                'days' => self::days($from, $to), 'units' => $units,
                'base_price' => (int) $seg->base_price,
                'included_units' => (int) $seg->included_units,
                'overage_rate' => (int) $seg->overage_rate,
            ];
        }

        return ['period_start' => $s, 'period_end' => $e]
            + self::calculate(self::days($s, $e), $lines);
    }
}
