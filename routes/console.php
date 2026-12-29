<?php
use App\Jobs\ProcessUsageChunk;
use Illuminate\Support\Facades\{Artisan, DB, Schedule};

$dispatch = function (string $day, bool $invoice) {
    DB::table('customers')->select('id')->chunkById(500, fn ($c) =>
        ProcessUsageChunk::dispatch($c->pluck('id')->all(), $day, $invoice));
};

Artisan::command('usage:aggregate {day?}', function () use ($dispatch) {
    $dispatch($this->argument('day') ?? today()->toDateString(), false);
});
Artisan::command('billing:close {day?}', function () use ($dispatch) {
    $dispatch($this->argument('day') ?? today()->subMonthNoOverflow()->endOfMonth()->toDateString(), true);
});

Schedule::command('usage:aggregate')->hourly();
Schedule::call(fn () => $dispatch(today()->subDay()->toDateString(), false))->dailyAt('00:30');
Schedule::command('billing:close')->monthlyOn(2, '02:00');
