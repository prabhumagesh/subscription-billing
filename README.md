# Usage metering and billing

## Setup
Built and tested on Laravel 13, PHP 8.3 (needs the sqlite3 extension).

    composer install
    cp .env.example .env
    php artisan key:generate
    touch database/database.sqlite
    php artisan migrate:fresh --seed
    php artisan test
    php artisan serve          # also: php artisan queue:work, php artisan schedule:work

## Register a merchant
    curl -X POST localhost:8000/api/merchants -H 'Accept: application/json' -d name=TechMart

Send the returned `api_key` as `X-Api-Key`. A new merchant has no plans or customers; the seeded `demo-key` does.

## Demo
    curl -H 'X-Api-Key: demo-key' localhost:8000/api/merchants/1/dashboard
    curl -X POST localhost:8000/api/usage -H 'X-Api-Key: demo-key' -H 'Accept: application/json' \
      -d customer_id=1 -d units=500 -d idempotency_key=demo-1 -d usage_date=$(date -u +%F)   # run twice
    curl -X POST localhost:8000/api/customers/1/plan -H 'X-Api-Key: demo-key' -d plan_id=2
    php artisan billing:close && php artisan queue:work --stop-when-empty

## Assumptions
- UTC; calendar-month or calendar-year cycles; billed in arrears; money in paise.
- A plan change applies from the start of that day. Each segment gets its own prorated price and allowance, so unused allowance does not carry over.
- Monthly to yearly changes are rejected. Cancellation is not covered.
- Events are accepted for today and yesterday only; invoices are generated on the 2nd.
- Rounding is per line, so split cycles can differ by a paisa.

## Scale (50L+ events)
- Writes are one insert guarded by a unique key. Reports read `daily_usage`, not raw events.
- (customer_id, usage_date, units) covers the aggregation query.
- Next step: monthly RANGE partitions on usage_date. MySQL requires the partition column in every unique key, so move idempotency keys to a separate table with a retention window.
- Under heavier load: buffer writes through a queue or Redis stream.
- The projected overage loops over customers; at large merchant sizes, precompute it in a job.

## Caching
Plans are cached for 10 minutes and forgotten on model save or delete. Bulk query updates bypass those events, so the TTL is the backstop. Segments copy plan terms, so a stale or edited plan never changes past billing. The dashboard is cached for 60 seconds, and totals are as fresh as the last hourly aggregation.

## Rate limit
120 requests/minute per API key on POST /usage.

## Dashboard calculations
- Churn risk: usage this month to date is less than half of the same days last month.
- Projected overage: the current plan's daily pace is extended to the end of the cycle, then billed.

Dashboard page: `/merchant-dashboard`. See `docs/DASHBOARD_GUIDE.md` and `docs/postman_collection.json`.
