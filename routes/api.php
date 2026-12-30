
<?php

use App\Http\Middleware\MerchantAuth;
use App\Models\Plan;
use App\Services\MerchantDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

// --------------------------------------------------
// HELPER: VALIDATE CUSTOMER OWNERSHIP
// --------------------------------------------------

$own = function (Request $request, int $customerId): void {

    $exists = DB::table('customers')
        ->where('id', $customerId)
        ->where(
            'merchant_id',
            $request->attributes->get('merchant_id')
        )
        ->exists();

    abort_unless(
        $exists,
        404,
        'Customer not found for this merchant.'
    );
};


// --------------------------------------------------
// MERCHANT REGISTRATION API
// POST /api/merchants
// --------------------------------------------------

Route::post('merchants', function (Request $request) {

    $data = $request->validate([
        'name' => 'required|string|max:255|unique:merchants,name',
    ]);

    // Generate a secure API key.
    $apiKey = bin2hex(random_bytes(32));

    // Store only the SHA-256 hash.
    $merchantId = DB::table('merchants')->insertGetId([
        'name' => $data['name'],
        'api_key_hash' => hash('sha256', $apiKey),
    ]);

    // Return the API key only once.
    return response()->json([
        'status' => 'success',
        'message' => 'Merchant registered successfully.',
        'data' => [
            'merchant_id' => $merchantId,
            'name' => $data['name'],
            'api_key' => $apiKey,
        ],
    ], 201);

})->middleware('throttle:10,1');


// --------------------------------------------------
// USAGE API
// POST /api/usage
// --------------------------------------------------

Route::post('usage', function (Request $request) use ($own) {

    // Step 1: Validate request.
    $data = $request->validate([
        'customer_id' => 'required|integer|min:1',
        'units' => 'required|integer|min:1|max:1000000',
        'idempotency_key' => 'required|string|max:100',
        'usage_date' => [
            'required',
            'date_format:Y-m-d',
            'after_or_equal:yesterday',
            'before_or_equal:today',
        ],
    ]);

    // Step 2: Validate customer ownership.
    $own($request, (int) $data['customer_id']);

    $merchantId = (int) $request->attributes->get('merchant_id');

    // Step 3: Identify the unique merchant/key combination.
    $key = [
        'merchant_id' => $merchantId,
        'idempotency_key' => $data['idempotency_key'],
    ];

    // Step 4: Check existing idempotency key.
    $existing = DB::table('usage_events')
        ->where($key)
        ->first();

    if ($existing) {

        $samePayload =
            (int) $existing->customer_id === (int) $data['customer_id']
            && (int) $existing->units === (int) $data['units']
            && substr($existing->usage_date, 0, 10) === $data['usage_date'];

        if ($samePayload) {
            return response()->json([
                'status' => 'duplicate',
                'message' => 'This usage event has already been recorded.',
                'idempotency_key' => $data['idempotency_key'],
            ], 200);
        }

        return response()->json([
            'status' => 'key_conflict',
            'message' => 'This idempotency key has already been used with different request data.',
            'idempotency_key' => $data['idempotency_key'],
        ], 409);
    }

    // Step 5: Insert the new usage event.
    $inserted = DB::table('usage_events')->insertOrIgnore([
        'merchant_id' => $merchantId,
        'customer_id' => (int) $data['customer_id'],
        'units' => (int) $data['units'],
        'idempotency_key' => $data['idempotency_key'],
        'usage_date' => $data['usage_date'],
    ]);

    if ($inserted) {

        // Invalidate dashboard cache after new usage.
        Cache::forget('dashboard:' . $merchantId);

        return response()->json([
            'status' => 'recorded',
            'message' => 'Usage event recorded successfully.',
            'idempotency_key' => $data['idempotency_key'],
        ], 201);
    }

    // Step 6: Handle a concurrent request or ignored insert.
    $existing = DB::table('usage_events')
        ->where($key)
        ->first();

    if ($existing) {

        $samePayload =
            (int) $existing->customer_id === (int) $data['customer_id']
            && (int) $existing->units === (int) $data['units']
            && substr($existing->usage_date, 0, 10) === $data['usage_date'];

        return response()->json([
            'status' => $samePayload ? 'duplicate' : 'key_conflict',
            'message' => $samePayload
                ? 'This usage event has already been recorded.'
                : 'This idempotency key has already been used with different request data.',
        ], $samePayload ? 200 : 409);
    }

    return response()->json([
        'status' => 'database_error',
        'message' => 'Usage event could not be inserted. Check the database constraints and application logs.',
    ], 500);

})->middleware([
    'throttle:usage',
    MerchantAuth::class,
]);


// --------------------------------------------------
// AUTHENTICATED MERCHANT APIs
// --------------------------------------------------

Route::middleware(MerchantAuth::class)->group(function () use ($own) {


    // --------------------------------------------------
    // CUSTOMER PLAN CHANGE API
    // POST /api/customers/{id}/plan
    // --------------------------------------------------

    Route::post('customers/{id}/plan', function (
        Request $request,
        int $id
    ) use ($own) {

        // Validate customer ownership.
        $own($request, $id);

        // Validate requested plan.
        $data = $request->validate([
            'plan_id' => 'required|integer|min:1',
        ]);

        // Retrieve cached plan.
        $plan = Plan::cached((int) $data['plan_id']);

        if (!$plan) {
            abort(404, 'Requested plan was not found.');
        }

        // Ensure plan belongs to authenticated merchant.
        abort_unless(
            (int) $plan['merchant_id'] ===
            (int) $request->attributes->get('merchant_id'),
            404,
            'Plan not found for this merchant.'
        );

        DB::transaction(function () use ($id, $plan) {

            // Lock customer record.
            DB::table('customers')
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            // Get currently active segment.
            $open = DB::table('segments')
                ->where('customer_id', $id)
                ->whereNull('ends_on')
                ->first();

            // Do not allow changing billing cycle.
            abort_if(
                $open && $open->cycle !== $plan['cycle'],
                422,
                'Changing billing cycle is not supported.'
            );

            if ($open) {

                DB::table('segments')
                    ->where('id', $open->id)
                    ->update([
                        'ends_on' => today()
                            ->subDay()
                            ->toDateString(),
                    ]);

                // A second change on the same day replaces
                // the previous segment created that day.
                DB::table('segments')
                    ->where('id', $open->id)
                    ->where(
                        'starts_on',
                        today()->toDateString()
                    )
                    ->delete();
            }

            // Create new plan segment.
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

        // Invalidate merchant dashboard cache.
        Cache::forget(
            'dashboard:' .
            $request->attributes->get('merchant_id')
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Customer plan updated successfully.',
            'customer_id' => $id,
            'plan_id' => $plan['id'],
        ], 200);

    });


    // --------------------------------------------------
    // MERCHANT DASHBOARD API
    // GET /api/merchants/{id}/dashboard
    // --------------------------------------------------

    Route::get(
        'merchants/{id}/dashboard',
        function (
            Request $request,
            int $id,
            MerchantDashboard $dashboard
        ) {

            // Merchant can only access their own dashboard.
            abort_unless(
                $id === (int) $request->attributes->get('merchant_id'),
                403,
                'You are not authorized to access this merchant dashboard.'
            );

            // Cache dashboard for 60 seconds.
            $result = Cache::remember(
                "dashboard:$id",
                60,
                function () use ($id, $dashboard) {

                    return json_decode(
                        json_encode(
                            $dashboard->getDashboard($id)
                        ),
                        true
                    );

                }
            );

            return response()->json($result, 200);

        }
    );

});
