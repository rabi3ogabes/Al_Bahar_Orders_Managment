<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Running low?" reminders (docs/api/RUNNING_LOW.md): how many days a product typically lasts (per product, with a category default), what a
 * customer muted, and every grouped reminder sent (one per customer and day at most: the unique pair) with the products it named, for the
 * stats (sent, opened, reordered within 7 days) and the weekly cap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('reorder_after_days')->nullable();
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedSmallInteger('reorder_after_days')->nullable();
        });
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_reorder_after_days_check CHECK (reorder_after_days IS NULL OR reorder_after_days BETWEEN 1 AND 365)');
        DB::statement('ALTER TABLE categories ADD CONSTRAINT categories_reorder_after_days_check CHECK (reorder_after_days IS NULL OR reorder_after_days BETWEEN 1 AND 365)');

        Schema::create('running_low_mutes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->nullable()->constrained()->cascadeOnDelete(); // null = every reminder muted
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement('CREATE UNIQUE INDEX running_low_mutes_product_unique ON running_low_mutes (user_id, product_id) WHERE product_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX running_low_mutes_all_unique ON running_low_mutes (user_id) WHERE product_id IS NULL');

        Schema::create('running_low_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('sent_on');                                   // the Qatar date it went out: one per customer and day, whatever runs twice
            $table->timestampTz('sent_at');
            $table->jsonb('channels')->nullable();
            $table->timestampTz('opened_at')->nullable();              // the customer opened the "Reorder these" screen from it
            $table->timestampTz('reordered_at')->nullable();           // the customer put the items back in the cart from that screen
            $table->timestampsTz();

            $table->unique(['user_id', 'sent_on']);
            $table->index(['user_id', 'sent_at']);
            $table->index('sent_at');
        });

        Schema::create('running_low_reminder_items', function (Blueprint $table) {
            $table->foreignUuid('reminder_id')->constrained('running_low_reminders')->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->date('due_on');                                    // the predicted run-out date at the time
            $table->unsignedSmallInteger('interval_days');
            $table->string('basis', 12);                               // learned | product | category

            $table->primary(['reminder_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('running_low_reminder_items');
        Schema::dropIfExists('running_low_reminders');
        Schema::dropIfExists('running_low_mutes');
        DB::statement('ALTER TABLE categories DROP CONSTRAINT IF EXISTS categories_reorder_after_days_check');
        DB::statement('ALTER TABLE products DROP CONSTRAINT IF EXISTS products_reorder_after_days_check');
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('reorder_after_days');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('reorder_after_days');
        });
    }
};
