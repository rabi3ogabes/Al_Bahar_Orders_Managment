<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repeat orders ("subscribe & save", docs/api/REPEAT_ORDERS.md): a customer's standing order that the scheduler places for them every 1 to 8 weeks
 * through the normal quote and place path. One row per plan, its lines, and one run per plan and date (the unique pair is what makes a date
 * impossible to order twice). Orders made by a plan point back at it (`orders.repeat_order_id`), which is what the "Repeat" badge reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repeat_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 12)->default('active');                     // active | paused | cancelled
            $table->unsignedSmallInteger('frequency_weeks');                      // 1 | 2 | 4 | 6 | 8
            $table->date('next_date');                                            // the next date an order is placed on (Asia/Qatar)
            $table->string('fulfillment_type', 16);                               // delivery | pickup
            $table->foreignUuid('address_id')->nullable()->constrained('user_addresses')->nullOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained()->nullOnDelete(); // pickup branch; for delivery the branch that last served it (staff scope)
            $table->string('slot_window', 12)->default('any');                     // any | morning | afternoon | evening
            $table->string('payment_method', 24);
            $table->string('source', 8)->default('order');                         // order | cart
            $table->foreignUuid('source_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignUuid('last_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->string('last_failure_reason', 48)->nullable();
            $table->string('paused_reason', 16)->nullable();                       // customer | failures | staff
            $table->decimal('last_estimated_total', 12, 2)->nullable();            // the total the customer last saw (for "the total changed" in the reminder)
            $table->timestampTz('paused_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['status', 'next_date']);
            $table->index(['user_id', 'status']);
            $table->index(['branch_id', 'status']);
        });
        DB::statement("ALTER TABLE repeat_orders ADD CONSTRAINT repeat_orders_status_check CHECK (status IN ('active','paused','cancelled'))");
        DB::statement('ALTER TABLE repeat_orders ADD CONSTRAINT repeat_orders_frequency_check CHECK (frequency_weeks IN (1,2,4,6,8))');
        DB::statement("ALTER TABLE repeat_orders ADD CONSTRAINT repeat_orders_type_check CHECK (fulfillment_type IN ('delivery','pickup'))");
        DB::statement("ALTER TABLE repeat_orders ADD CONSTRAINT repeat_orders_window_check CHECK (slot_window IN ('any','morning','afternoon','evening'))");

        Schema::create('repeat_order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('repeat_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_variant_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity');
            $table->timestampsTz();

            $table->unique(['repeat_order_id', 'product_variant_id']);
        });
        DB::statement('ALTER TABLE repeat_order_items ADD CONSTRAINT repeat_order_items_qty_check CHECK (quantity > 0)');

        Schema::create('repeat_order_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('repeat_order_id')->constrained()->cascadeOnDelete();
            $table->date('run_date');
            $table->string('status', 12)->default('scheduled');                   // scheduled | placed | partial | skipped | failed
            $table->string('reason', 48)->nullable();                              // why skipped or failed (customer, nothing_available, payment_unavailable, ...)
            $table->foreignUuid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->jsonb('missing')->nullable();                                  // [{variant_id, name_en, name_ar, requested, placed}] items left out
            $table->decimal('estimated_total', 12, 2)->nullable();                 // the total told in the reminder
            $table->decimal('total', 12, 2)->nullable();                           // the order's total
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampsTz();

            $table->unique(['repeat_order_id', 'run_date']);
            $table->index(['run_date', 'status']);
        });
        DB::statement("ALTER TABLE repeat_order_runs ADD CONSTRAINT repeat_order_runs_status_check CHECK (status IN ('scheduled','placed','partial','skipped','failed'))");

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignUuid('repeat_order_id')->nullable()->constrained('repeat_orders')->nullOnDelete();
            $table->index('repeat_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['repeat_order_id']);
            $table->dropConstrainedForeignId('repeat_order_id');
        });
        Schema::dropIfExists('repeat_order_runs');
        Schema::dropIfExists('repeat_order_items');
        Schema::dropIfExists('repeat_orders');
        // Drafts the scheduler left behind (it deletes its own, this is the safety net): nothing else uses the status.
        DB::table('carts')->where('status', 'repeat_draft')->delete();
    }
};
