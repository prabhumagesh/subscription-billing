<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MerchantTest extends TestCase
{
    use RefreshDatabase;

    public function test_registered_key_opens_own_dashboard(): void
    {
        $m = $this->postJson('/api/merchants', ['name' => 'TechMart'])
            ->assertCreated()
            ->json('data');

        $this->getJson("/api/merchants/{$m['merchant_id']}/dashboard", ['X-Api-Key' => $m['api_key']])
            ->assertOk();
    }

    public function test_invalid_key_is_rejected(): void
    {
        $this->getJson('/api/merchants/1/dashboard', ['X-Api-Key' => 'TechMart'])
            ->assertUnauthorized()
            ->assertJson(['error_code' => 'INVALID_API_KEY']);
    }
}