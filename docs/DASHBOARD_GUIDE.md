# Dashboard guide

Run `php artisan serve --port=8010` and open http://127.0.0.1:8010/merchant-dashboard. Keep the key `demo-key` and merchant `1`, then click **Load Dashboard**.

| Panel | Meaning |
| --- | --- |
| Total Customers / Active Subscriptions | Counts for this merchant |
| Churn Risk | Usage this month is under half of the same days last month |
| Projected Overage | Current daily pace extended to cycle end, billed above the allowance (API value is in paise) |
| Top 5 Customers | Highest usage this month |
| Customer Plan and Usage | Current cycle usage against the allowance **to date** (prorated to today), not the full allowance |
| Daily Usage | Totals for the last 30 days |

## Refreshing
New events show after aggregation and the 60 second cache:

    php artisan usage:aggregate
    php artisan queue:work --stop-when-empty
    php artisan cache:clear

## Postman
Import `docs/postman_collection.json`, then run the collection in order. Change `base_url` if your port differs. The requests change data (adds usage, moves customer 1 to plan 2); reset with `php artisan migrate:fresh --seed`.
