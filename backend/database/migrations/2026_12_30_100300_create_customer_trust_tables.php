<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * COD trust rules (docs/api/COD_TRUST.md).
 *  - customer_trust_events: what happened at the door or at the counter: a delivery the customer refused, a customer who could not be reached,
 *    a pickup never collected (no-show). Recorded always (also while the rules are off) so the customer page can show the history.
 *  - customer_trust_overrides: an admin's decision for one customer (automatic / always allow / always block cash on delivery), with the reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_trust_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('order_id')->nullable()->index();
            $table->uuid('order_fulfillment_id')->nullable();
            $table->uuid('delivery_id')->nullable();
            $table->unsignedSmallInteger('attempt')->nullable(); // the delivery attempt this event is for
            $table->string('kind', 16); // refused | unreachable | no_show
            $table->string('reason_code', 48);
            $table->string('payment_method', 24)->nullable();
            $table->decimal('amount', 12, 2)->nullable(); // what was due at the door / counter
            $table->uuid('recorded_by')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->nullable();

            $table->index(['user_id', 'occurred_at']);
        });
        DB::statement("ALTER TABLE customer_trust_events ADD CONSTRAINT customer_trust_events_kind_check CHECK (kind IN ('refused','unreachable','no_show'))");
        // Once per delivery attempt, and once per pickup part for a no-show: a retried request never counts twice.
        DB::statement('CREATE UNIQUE INDEX customer_trust_events_attempt_unique ON customer_trust_events (delivery_id, attempt) WHERE delivery_id IS NOT NULL');
        DB::statement("CREATE UNIQUE INDEX customer_trust_events_no_show_unique ON customer_trust_events (order_fulfillment_id) WHERE kind = 'no_show'");

        Schema::create('customer_trust_overrides', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('cod_mode', 8)->default('auto'); // auto | allow | block
            $table->string('reason', 500);
            $table->uuid('set_by')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE customer_trust_overrides ADD CONSTRAINT customer_trust_overrides_mode_check CHECK (cod_mode IN ('auto','allow','block'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_trust_overrides');
        Schema::dropIfExists('customer_trust_events');
    }
};
