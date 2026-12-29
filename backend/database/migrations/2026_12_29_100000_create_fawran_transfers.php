<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fawran bank transfers (docs/api/FAWRAN.md).
 *
 *  - orders.payment_method accepts `fawran` (payments.method and payments.provider have no list of values: `fawran` / `fawran`).
 *  - fawran_transfers: one row per transfer the customer reports. The staff decision (verified / rejected) is written on the same row; a
 *    customer who reports again after a rejection makes a NEW row on a NEW payment attempt, so every report keeps its own story.
 *    The receipt image sits on the PRIVATE disk and is only reached through a short-lived signed staff route; its path never leaves the server.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('sadad','cod','pay_at_pickup','fawran'))");

        Schema::create('fawran_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignUuid('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->nullOnDelete();   // the order's first fulfilment branch: who verifies it
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('expected_amount', 12, 2);
            $table->decimal('reported_amount', 12, 2);
            $table->string('sender_name', 120);
            $table->string('sender_account_hint', 8);                    // the last 4 digits of the sender's account or mobile
            $table->string('sender_bank', 60)->nullable();
            $table->string('bank_reference', 64)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->string('receipt_disk', 32)->nullable();
            $table->string('receipt_path', 255)->nullable();
            $table->string('status', 12)->default('submitted');          // submitted | verified | rejected
            $table->decimal('received_amount', 12, 2)->nullable();      // what staff saw arrive in the bank account
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reject_reason', 24)->nullable();             // not_received | wrong_amount | wrong_reference | unreadable_receipt | other
            $table->string('review_note', 500)->nullable();
            $table->timestampTz('staff_alerted_at')->nullable();
            $table->timestampTz('admin_alerted_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index(['branch_id', 'status']);
            $table->index('bank_reference');
            $table->index('order_id');
        });
        DB::statement("ALTER TABLE fawran_transfers ADD CONSTRAINT fawran_transfers_status_check CHECK (status IN ('submitted','verified','rejected'))");
        DB::statement("ALTER TABLE fawran_transfers ADD CONSTRAINT fawran_transfers_reason_check CHECK (reject_reason IS NULL OR reject_reason IN ('not_received','wrong_amount','wrong_reference','unreadable_receipt','other'))");
        DB::statement('ALTER TABLE fawran_transfers ADD CONSTRAINT fawran_transfers_money_check CHECK (expected_amount >= 0 AND reported_amount >= 0 AND (received_amount IS NULL OR received_amount >= 0))');
        // One report per payment attempt: a re-report after a rejection is a new attempt.
        DB::statement('CREATE UNIQUE INDEX fawran_transfers_payment_unique ON fawran_transfers (payment_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('fawran_transfers');
        // Refuses (the constraint check fails) while orders paid by Fawran exist: they would be left with a method the old list does not know.
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('sadad','cod','pay_at_pickup'))");
    }
};
