<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment alerts: what the payment code found that a person must look at (a customer charged without an order, a wrong amount, a
 * duplicate charge…). Raised by the system, deduplicated per case (dedupe_key), resolved by finance with a note.
 * Severity: critical = a customer's money; warning = needs a review; info = for the record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 48);
            $table->string('severity', 16);
            $table->string('dedupe_key', 191)->unique();
            $table->uuid('payment_id')->nullable()->index();
            $table->uuid('order_id')->nullable()->index();
            $table->string('provider_reference', 128)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->jsonb('details')->nullable(); // redacted; never card data
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->string('resolution', 1000)->nullable();
            $table->timestampsTz();

            $table->index(['resolved_at', 'severity']);
        });

        Schema::table('payment_webhook_events', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('payment_webhook_events', function (Blueprint $table) {
            $table->dropColumn('attempts');
        });
        Schema::dropIfExists('payment_alerts');
    }
};
