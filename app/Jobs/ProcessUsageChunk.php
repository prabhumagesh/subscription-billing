<?php
namespace App\Jobs;

use App\Services\Billing;
use Carbon\CarbonImmutable as Date;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessUsageChunk implements ShouldQueue
{
    use Queueable;
    public int $tries = 3;

    public function __construct(public array $customerIds, public string $day, public bool $invoice = false) {}

    public function handle(Billing $billing): void
    {
        $day = Date::parse($this->day);
        if (! $this->invoice) {
            Billing::aggregate($this->customerIds, $this->day, $this->day);
            return;
        }
        // $day is the last day of the cycle being closed
        Billing::aggregate($this->customerIds, $day->startOfYear()->toDateString(), $this->day);
        foreach ($this->customerIds as $id) {
            $bill = $billing->forCustomer($id, $day);
            if (! $bill || $bill['period_end'] !== $this->day) continue; // yearly, not due
            $bill['lines'] = json_encode($bill['lines']);
            DB::table('invoices')->insertOrIgnore(['customer_id' => $id] + $bill);
        }
    }
}
