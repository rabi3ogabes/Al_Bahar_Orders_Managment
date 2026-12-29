<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp order updates (docs/api/WHATSAPP_UPDATES.md), off until the owner switches them on:
 *  - `whatsapp_update_consents`: the customer's own yes or no to "Order updates on WhatsApp", with when and where they said it (the account page or
 *    checkout, on the web store or in the app). One row per customer; every change is also in the audit log.
 *  - `whatsapp_update_sends`: one row per order and event, the lock that makes each update go out once (a repeated event, a retried job or two
 *    workers never send it twice), with the notification log row that carries the delivery status. No message text, no phone number.
 *  - `orders.fawran_reminded_at`: when the "send your Fawran transfer" reminder went out, so it is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_update_consents', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('opted_in')->default(false);
            $table->timestampTz('opted_in_at')->nullable();
            $table->timestampTz('opted_out_at')->nullable();
            $table->string('source', 24); // store_account | store_checkout | app_account | app_checkout
            $table->timestampsTz();
            $table->index(['opted_in', 'opted_in_at']);
        });

        Schema::create('whatsapp_update_sends', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 64);
            $table->foreignUuid('notification_log_id')->nullable()->constrained('notification_logs')->nullOnDelete();
            $table->string('status', 16)->default('queued'); // queued | sent | failed | skipped | sms_fallback
            $table->string('reason', 48)->nullable();
            $table->timestampTz('send_after')->nullable(); // held for the quiet hours
            $table->timestampsTz();
            $table->unique(['order_id', 'event']);
            $table->index(['event', 'created_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestampTz('fawran_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('fawran_reminded_at');
        });
        Schema::dropIfExists('whatsapp_update_sends');
        Schema::dropIfExists('whatsapp_update_consents');
    }
};
