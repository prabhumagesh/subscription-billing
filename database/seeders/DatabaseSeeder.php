<?php
namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $m = DB::table('merchants')->insertGetId(['name' => 'Acme Corp', 'api_key_hash' => hash('sha256', 'demo-key')]);
        $p = Plan::create(['merchant_id' => $m, 'name' => 'Growth', 'cycle' => 'monthly',
            'base_price' => 499900, 'included_units' => 3000, 'overage_rate' => 50000]);
        Plan::create(['merchant_id' => $m, 'name' => 'Scale', 'cycle' => 'monthly',
            'base_price' => 999900, 'included_units' => 10000, 'overage_rate' => 30000]);

        // [name, units/day last month, units/day this month]
        foreach ([['Beta Retail', 200, 220], ['Craft Foods', 150, 160], ['Nova Traders', 100, 30]] as [$name, $old, $new]) {
            $c = DB::table('customers')->insertGetId(['merchant_id' => $m, 'name' => $name]);
            $start = today()->subMonthNoOverflow()->startOfMonth();
            DB::table('segments')->insert(['customer_id' => $c, 'plan_id' => $p->id, 'starts_on' => $start->toDateString()]
                + $p->only('cycle', 'base_price', 'included_units', 'overage_rate'));
            for ($d = $start->copy(); $d <= today(); $d->addDay()) {
                DB::table('usage_events')->insert(['merchant_id' => $m, 'customer_id' => $c,
                    'idempotency_key' => "seed-$c-{$d->toDateString()}", 'usage_date' => $d->toDateString(),
                    'units' => $d->isSameMonth(today()) ? $new : $old]);
                DB::table('daily_usage')->insert(['merchant_id' => $m, 'customer_id' => $c,
                    'usage_date' => $d->toDateString(), 'units' => $d->isSameMonth(today()) ? $new : $old]);
            }
        }
    }
}
