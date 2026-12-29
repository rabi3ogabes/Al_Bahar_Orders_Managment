<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ready-made kits («باقات جاهزة», docs/api/KITS.md): a named set of products sold together at one price.
 *
 *  - kits: the kit itself (names, description, pictures, the price rule, the dates it is on sale, an optional limit per customer).
 *  - kit_items: what is inside (a product variant and how many of it in one kit).
 *  - cart_kits: kits in a cart; one line per kit, its quantity is the number of kits.
 *  - kit_sales: one row per kit bought in an order (the "bundle"): counts the per-customer limit and the sales numbers of the dashboard.
 *  - order_items: a kit is placed as its components; each component line remembers its bundle and the kit as it was sold, so picking,
 *    stock, cancellations, returns and invoices keep working on ordinary lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 120)->unique();
            $table->string('name_en');
            $table->string('name_ar');
            $table->text('description_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->jsonb('images')->nullable();                     // list of media paths, first = cover
            $table->string('pricing_type', 16);                      // fixed | percent
            $table->decimal('price', 12, 2)->nullable();             // fixed: the kit price
            $table->decimal('percent_off', 5, 2)->nullable();        // percent: off the components' total
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->unsignedSmallInteger('per_customer_limit')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('show_on_home')->default(true);
            $table->integer('sort_order')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['is_active', 'sort_order']);
        });
        DB::statement("ALTER TABLE kits ADD CONSTRAINT kits_pricing_check CHECK ((pricing_type = 'fixed' AND price IS NOT NULL AND price > 0) OR (pricing_type = 'percent' AND percent_off IS NOT NULL AND percent_off > 0 AND percent_off < 100))");
        DB::statement('ALTER TABLE kits ADD CONSTRAINT kits_window_check CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)');
        DB::statement('ALTER TABLE kits ADD CONSTRAINT kits_limit_check CHECK (per_customer_limit IS NULL OR per_customer_limit >= 1)');

        Schema::create('kit_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('kit_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();

            $table->unique(['kit_id', 'product_variant_id']);
            $table->index('product_id');
        });
        DB::statement('ALTER TABLE kit_items ADD CONSTRAINT kit_items_quantity_check CHECK (quantity BETWEEN 1 AND 99)');

        Schema::create('cart_kits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('kit_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('price_at_add', 12, 2)->nullable();
            $table->timestampsTz();

            $table->unique(['cart_id', 'kit_id']);
        });
        DB::statement('ALTER TABLE cart_kits ADD CONSTRAINT cart_kits_quantity_check CHECK (quantity BETWEEN 1 AND 20)');

        Schema::create('kit_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('kit_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('bundle_id')->unique();
            $table->unsignedSmallInteger('quantity');
            $table->decimal('components_total', 12, 2);
            $table->decimal('kit_total', 12, 2);
            $table->decimal('savings', 12, 2);
            $table->timestampTz('created_at')->useCurrent();

            $table->index('kit_id');
            $table->index(['user_id', 'kit_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->uuid('bundle_id')->nullable()->index();
            $table->foreignUuid('kit_id')->nullable()->constrained('kits')->nullOnDelete();
            $table->string('kit_name_en')->nullable();
            $table->string('kit_name_ar')->nullable();
            $table->unsignedSmallInteger('kit_quantity')->nullable();            // kits in the bundle
            $table->unsignedSmallInteger('kit_component_quantity')->nullable();  // units of this component in ONE kit
            $table->decimal('kit_discount', 12, 2)->nullable();                  // this line's share of the kit saving (part of discount_amount)
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kit_id');
            $table->dropIndex(['bundle_id']);
            $table->dropColumn(['bundle_id', 'kit_name_en', 'kit_name_ar', 'kit_quantity', 'kit_component_quantity', 'kit_discount']);
        });
        Schema::dropIfExists('kit_sales');
        Schema::dropIfExists('cart_kits');
        Schema::dropIfExists('kit_items');
        Schema::dropIfExists('kits');
    }
};
