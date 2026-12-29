<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Back-in-stock and price alerts, second step (docs/api/STOCK_ALERTS.md):
 *  - `stock_alerts.source`: who made the alert. `customer` = the customer pressed "Tell me" on the product page; `wishlist` = the store watches the price of
 *    a product the customer saved to the wishlist (Settings > Notifications, on by default). Taking the product off the wishlist removes only a `wishlist`
 *    alert, never one the customer asked for.
 *  - `stock_alert_optouts`: a customer who pressed "Stop all alerts". Their alerts are gone and saving to the wishlist no longer starts watching a price;
 *    asking for an alert again by hand lifts it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_alerts', function (Blueprint $table) {
            $table->string('source', 16)->default('customer');
        });
        Schema::create('stock_alert_optouts', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alert_optouts');
        Schema::table('stock_alerts', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
