<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_used_units_cover_only_the_current_cycle(): void
    {
        $this->seed();
        $id = DB::table('customers')->orderBy('id')->value('id');
        $month = (int) DB::table('daily_usage')->where('customer_id', $id)
            ->whereBetween('usage_date', [today()->startOfMonth()->toDateString(), today()->toDateString()])
            ->sum('units');

        $this->getJson('/api/merchants/1/dashboard', ['X-Api-Key' => 'demo-key'])
            ->assertOk()->assertJsonPath('customer_metrics.0.used_units', $month);
    }
}
