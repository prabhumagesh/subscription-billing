# Merchant Dashboard Enhancement

This ZIP contains the dashboard enhancement files for:
https://github.com/prabhumagesh/subscription-billing

It is an add-on package, not a complete copy of the Laravel repository.
It intentionally does not include `.env`, credentials, `vendor/`, or database contents.

## Included files

- `app/Services/MerchantDashboard.php`
- `resources/views/merchant-dashboard.blade.php`
- `routes/api-dashboard-snippet.php.txt`
- `routes/web.php.example`

## Install

1. Extract this ZIP into your Laravel project root, preserving folders.
2. Confirm `app/Services/Billing.php`, `app/Http/Middleware/MerchantAuth.php`,
   and the existing billing migrations are present.
3. Open `routes/api.php`.
   - Add `use App\Services\MerchantDashboard;`
   - Replace the existing dashboard GET route with the snippet in
     `routes/api-dashboard-snippet.php.txt`.
   - Keep the route inside the existing MerchantAuth middleware group.
   - Do not replace your usage or plan-change routes.
4. Add the `/merchant-dashboard` route from `routes/web.php.example`
   to your existing `routes/web.php`. Do not overwrite other routes.
5. Run:
   `php artisan optimize:clear`
   `php artisan route:list`
   `php artisan serve`
6. Open:
   `http://127.0.0.1:8000/merchant-dashboard`

## API test

GET `http://127.0.0.1:8000/api/merchants/1/dashboard`

Headers:
- `Accept: application/json`
- `X-Api-Key: demo-key`

The seeded demo merchant in this repository uses merchant ID 1 and `demo-key`.
Use only for local testing. Never deploy the demo key.

## Important

- The dashboard reads from `daily_usage`; run your existing aggregation job first.
- The dashboard caches its response for 60 seconds. Run `php artisan cache:clear`
  after changing demo data if you need to see changes immediately.
- Projected overage reuses the existing `Billing::forCustomer()` implementation.
- Verify currency units in your own data: this project stores monetary values in paise.
- Run `php artisan test` after installation. Add dedicated tests for dashboard
  allowance and churn calculations before treating those behaviors as verified.
- The browser page is a demo UI. For production, protect it with proper merchant
  login/session authorization instead of exposing a demo API key in a page.
