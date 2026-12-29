<?php
use App\Http\Middleware\MerchantAuth;
use App\Models\Plan;
use App\Services\Billing;
use Carbon\CarbonImmutable as Date;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, Route};

$own = fn (Request $r, int $id) => abort_unless(DB::table('customers')
    ->where(['id' => $id, 'merchant_id' => $r->attributes->get('merchant_id')])->exists(), 404);

Route::post('usage', function (Request $r) use ($own) {
    $d = $r->validate([
        'customer_id' => 'required|integer', 'units' => 'required|integer|min:1|max:1000000',
        'idempotency_key' => 'required|string|max:100',
        // only today/yesterday, so a closed cycle can't change
        'usage_date' => 'required|date_format:Y-m-d|after_or_equal:yesterday|before_or_equal:today',
    ]);
    $own($r, $d['customer_id']);
    $key = ['merchant_id' => $r->attributes->get('merchant_id'), 'idempotency_key' => $d['idempotency_key']];
    if (DB::table('usage_events')->insertOrIgnore($key + $d)) {
        return response()->json(['status' => 'recorded'], 201);
    }
    $old = DB::table('usage_events')->where($key)->first();
    $same = $old && $old->customer_id == $d['customer_id'] && $old->units == $d['units']
        && substr($old->usage_date, 0, 10) === $d['usage_date'];
    return response()->json(['status' => $same ? 'duplicate' : 'key_conflict'], $same ? 200 : 409);
})->middleware(['throttle:usage', MerchantAuth::class]);

Route::middleware(MerchantAuth::class)->group(function () use ($own) {
    // Subscribe, or change plan effective today
    Route::post('customers/{id}/plan', function (Request $r, int $id) use ($own) {
        $own($r, $id);
        $plan = Plan::cached((int) $r->validate(['plan_id' => 'required|integer'])['plan_id']);
        abort_unless($plan['merchant_id'] == $r->attributes->get('merchant_id'), 404);
        DB::transaction(function () use ($id, $plan) {
            DB::table('customers')->where('id', $id)->lockForUpdate()->first();
            $open = DB::table('segments')->where('customer_id', $id)->whereNull('ends_on')->first();
            abort_if($open && $open->cycle !== $plan['cycle'], 422, 'Changing billing cycle is not supported');
            if ($open) {
                DB::table('segments')->where('id', $open->id)
                    ->update(['ends_on' => today()->subDay()->toDateString()]);
                // second change on the same day replaces the first
                DB::table('segments')->where('id', $open->id)->where('starts_on', today()->toDateString())->delete();
            }
            DB::table('segments')->insert([
                'customer_id' => $id, 'plan_id' => $plan['id'], 'cycle' => $plan['cycle'],
                'base_price' => $plan['base_price'], 'included_units' => $plan['included_units'],
                'overage_rate' => $plan['overage_rate'], 'starts_on' => today()->toDateString(),
            ]);
        });
        return response()->json(['status' => 'ok']);
    });

    Route::get('merchants/{id}/dashboard', function (Request $r, int $id, Billing $billing) {
        abort_unless($id === $r->attributes->get('merchant_id'), 403);
        return Cache::remember("dashboard:$id", 60, function () use ($id, $billing) {
            $now = Date::today();
            $from = $now->startOfMonth()->toDateString();
            $prev = $now->subMonthNoOverflow();
            $usage = fn () => DB::table('daily_usage as u')->where('u.merchant_id', $id)
                ->whereBetween('u.usage_date', [$from, $now->toDateString()]);

            $top = $usage()->join('customers as c', 'c.id', '=', 'u.customer_id')
                ->selectRaw('c.id, c.name, SUM(u.units) as units')
                ->groupBy('c.id', 'c.name')->orderByDesc('units')->limit(5)->get();

            // same number of days in each month, so early-month figures compare fairly
            $sum = 'SUM(CASE WHEN u.usage_date BETWEEN ? AND ? THEN u.units ELSE 0 END)';
            $cur = [$from, $now->toDateString()];
            $old = [$prev->startOfMonth()->toDateString(), $prev->toDateString()];
            $churn = DB::table('daily_usage as u')->join('customers as c', 'c.id', '=', 'u.customer_id')
                ->where('u.merchant_id', $id)->where('u.usage_date', '>=', $old[0])
                ->selectRaw("c.id, c.name, $sum as current_units, $sum as previous_units", [...$cur, ...$old])
                ->groupBy('c.id', 'c.name')
                ->havingRaw("$sum * 2 < $sum", [...$cur, ...$old])->get();

            $projected = 0;
            DB::table('customers')->where('merchant_id', $id)->select('id')->chunkById(500,
                function ($chunk) use (&$projected, $billing, $now) {
                    foreach ($chunk as $c) $projected += $billing->forCustomer($c->id, $now, $now)['overage'] ?? 0;
                });

            return json_decode(json_encode([
                'top_customers' => $top,
                'projected_overage_paise' => $projected,
                'churn_risk' => $churn,
                'daily_trend' => DB::table('daily_usage')->where('merchant_id', $id)
                    ->where('usage_date', '>=', $now->subDays(29)->toDateString())
                    ->selectRaw('usage_date, SUM(units) as units')
                    ->groupBy('usage_date')->orderBy('usage_date')->get(),
            ]), true);
        });
    });
});
