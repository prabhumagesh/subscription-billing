
<?php

use App\Http\Middleware\MerchantAuth;
use App\Models\Plan;
use App\Services\MerchantDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache, DB, Route};

// Validate that the customer belongs to the authenticated merchant.
$own = fn (Request $r, int $id) => abort_unless(
    DB::table('customers')
        ->where([
            'id' => $id,
            'merchant_id' => $r->attributes->get('merchant_id')
        ])
        ->exists(),
    404
);

// --------------------------------------------------
// USAGE API
// --------------------------------------------------

Route::post('usage', function (Request $r) use ($own) {

    $d = $r->validate([
        'customer_id' => 'required|integer',
        'units' => 'required|integer|min:1|max:1000000',
        'idempotency_key' => 'required|string|max:100',

        // Only today or yesterday is allowed.
        'usage_date' => 'required|date_format:Y-m-d|after_or_equal:yesterday|before_or_equal:today',
    ]);

    $own($r, $d['customer_id']);

    $key = [
        'merchant_id' => $r->attributes->get('merchant_id'),
        'idempotency_key' => $d['idempotency_key']
    ];

    if (DB::table('usage_events')->insertOrIgnore($key + $d)) {
        Cache::forget('dashboard:' . $r->attributes->get('merchant_id'));

        return response()->json([
            'status' => 'recorded'
        ], 201);
    }

    $old = DB::table('usage_events')->where($key)->first();

    $same = $old
        && $old->customer_id == $d['customer_id']
        && $old->units == $d['units']
        && substr($old->usage_date, 0, 10) === $d['usage_date'];

    return response()->json([
        'status' => $same ? 'duplicate' : 'key_conflict'
    ], $same ? 200 : 409);

})->middleware(['throttle:usage', MerchantAuth::class]);


// --------------------------------------------------
// AUTHENTICATED MERCHANT APIs
// --------------------------------------------------

Route::middleware(MerchantAuth::class)->group(function () use ($own) {

    // --------------------------------------------------
    // CUSTOMER PLAN CHANGE API
    // --------------------------------------------------

    Route::post('customers/{id}/plan', function (Request $r, int $id) use ($own) {

        $own($r, $id);

        $plan = Plan::cached(
            (int) $r->validate([
                'plan_id' => 'required|integer'
            ])['plan_id']
        );

        abort_unless(
            $plan['merchant_id'] == $r->attributes->get('merchant_id'),
            404
        );

        DB::transaction(function () use ($id, $plan) {

            DB::table('customers')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            $open = DB::table('segments')
                ->where('customer_id', $id)
                ->whereNull('ends_on')
                ->first();

            abort_if(
                $open && $open->cycle !== $plan['cycle'],
                422,
                'Changing billing cycle is not supported'
            );

            if ($open) {

                DB::table('segments')
                    ->where('id', $open->id)
                    ->update([
                        'ends_on' => today()->subDay()->toDateString()
                    ]);

                // A second change on the same day replaces the first.
                DB::table('segments')
                    ->where('id', $open->id)
                    ->where('starts_on', today()->toDateString())
                    ->delete();
            }

            DB::table('segments')->insert([
                'customer_id' => $id,
                'plan_id' => $plan['id'],
                'cycle' => $plan['cycle'],
                'base_price' => $plan['base_price'],
                'included_units' => $plan['included_units'],
                'overage_rate' => $plan['overage_rate'],
                'starts_on' => today()->toDateString(),
            ]);

        });

        Cache::forget(
            'dashboard:' . $r->attributes->get('merchant_id')
        );

        return response()->json([
            'status' => 'ok'
        ]);

    });


    // --------------------------------------------------
    // MERCHANT DASHBOARD API
    // --------------------------------------------------

    Route::get(
        'merchants/{id}/dashboard',
        function (
            Request $r,
            int $id,
            MerchantDashboard $dashboard
        ) {

            // Ensure the merchant can only access their own dashboard.
            abort_unless(
                $id === $r->attributes->get('merchant_id'),
                403
            );

            // Cache dashboard response for 60 seconds.
            return Cache::remember(
                "dashboard:$id",
                60,
                function () use ($id, $dashboard) {

                    return $dashboard->getDashboard($id);

                }
            );

        }
    );

});
