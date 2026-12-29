<?php
namespace Tests\Feature;

use App\Services\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_retry_is_counted_once(): void
    {
        $this->seed();
        $c = DB::table('customers')->value('id');
        $body = ['customer_id' => $c, 'units' => 7, 'idempotency_key' => 'abc', 'usage_date' => today()->toDateString()];
        $h = ['X-Api-Key' => 'demo-key'];

        $this->postJson('/api/usage', $body, $h)->assertCreated();
        $this->postJson('/api/usage', $body, $h)->assertOk();
        $this->postJson('/api/usage', ['units' => 8] + $body, $h)->assertStatus(409);

        Billing::aggregate([$c], today()->toDateString(), today()->toDateString());
        Billing::aggregate([$c], today()->toDateString(), today()->toDateString());
        $this->assertEquals(227, DB::table('daily_usage')
            ->where('customer_id', $c)->where('usage_date', today()->toDateString())->value('units'));
    }
}
