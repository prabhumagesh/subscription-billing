<?php
namespace Tests\Unit;

use App\Services\Billing;
use PHPUnit\Framework\TestCase;

class BillingTest extends TestCase
{
    private function line(int $days, int $units, int $price = 3000, int $inc = 300, int $rate = 2000): array
    {
        return ['days' => $days, 'units' => $units, 'base_price' => $price, 'included_units' => $inc, 'overage_rate' => $rate];
    }

    public function test_exact_allowance_has_no_overage(): void
    {
        $this->assertSame(3000, Billing::calculate(30, [$this->line(30, 300)])['total']);
    }

    public function test_one_unit_over(): void
    {
        $this->assertSame(2, Billing::calculate(30, [$this->line(30, 301)])['overage']);
    }

    public function test_mid_cycle_start_prorates_price_and_allowance(): void
    {
        $b = Billing::calculate(30, [$this->line(15, 200)]);
        $this->assertSame([1500, 100], [$b['base'], $b['overage']]);
    }

    public function test_plan_change_bills_each_segment(): void
    {
        $b = Billing::calculate(30, [$this->line(10, 150), $this->line(20, 100, 6000, 900, 1000)]);
        $this->assertSame([5000, 100], [$b['base'], $b['overage']]);
    }

    public function test_leap_february_day_count(): void
    {
        $this->assertSame(29, Billing::days('2028-02-01', '2028-02-29'));
    }
}
