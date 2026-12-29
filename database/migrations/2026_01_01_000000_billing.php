<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->char('api_key_hash', 64)->unique();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id(); $t->foreignId('merchant_id')->constrained();
            $t->string('name'); $t->string('cycle'); // monthly|yearly
            $t->unsignedBigInteger('base_price');     // paise
            $t->unsignedBigInteger('included_units');
            $t->unsignedBigInteger('overage_rate');   // 1/1000 paise per unit
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->foreignId('merchant_id')->constrained(); $t->string('name');
        });
        // Plan history. Terms are copied so later plan edits never rewrite a bill.
        Schema::create('segments', function (Blueprint $t) {
            $t->id(); $t->foreignId('customer_id')->constrained();
            $t->foreignId('plan_id')->constrained(); $t->string('cycle');
            $t->unsignedBigInteger('base_price');
            $t->unsignedBigInteger('included_units');
            $t->unsignedBigInteger('overage_rate');
            $t->date('starts_on'); $t->date('ends_on')->nullable();
            $t->unique(['customer_id', 'starts_on']);
        });
        Schema::create('usage_events', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('merchant_id'); $t->unsignedBigInteger('customer_id');
            $t->string('idempotency_key', 100); $t->unsignedInteger('units'); $t->date('usage_date');
            $t->unique(['merchant_id', 'idempotency_key']);
            $t->index(['customer_id', 'usage_date', 'units']);
        });
        Schema::create('daily_usage', function (Blueprint $t) {
            $t->unsignedBigInteger('merchant_id'); $t->unsignedBigInteger('customer_id');
            $t->date('usage_date'); $t->unsignedBigInteger('units');
            $t->primary(['customer_id', 'usage_date']);
            $t->index(['merchant_id', 'usage_date']);
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id(); $t->foreignId('customer_id')->constrained();
            $t->date('period_start'); $t->date('period_end');
            $t->unsignedBigInteger('base'); $t->unsignedBigInteger('overage');
            $t->unsignedBigInteger('total'); $t->json('lines');
            $t->unique(['customer_id', 'period_start']);
        });
    }
};
