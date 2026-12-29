<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The customer wallet ("Al Bahar wallet", docs/api/WALLET.md): one account per customer with a cached balance, an append-only ledger of every
 * credit and debit, and the manual adjustments that wait for a second admin. The order payment method `wallet` is added to the orders check
 * constraint without dropping any method another change added (it is read from the live constraint).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 12, 2)->default(0);
            $table->decimal('lifetime_credited', 14, 2)->default(0);
            $table->decimal('lifetime_debited', 14, 2)->default(0);
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE wallet_accounts ADD CONSTRAINT wallet_balance_check CHECK (balance >= 0)');

        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('wallet_account_id')->constrained()->restrictOnDelete();
            $table->uuid('user_id')->index();
            $table->string('direction', 8); // credit | debit
            $table->string('source', 32); // refund | order_payment | order_payment_reversal | referral_reward | goodwill | correction | expiry | fawran_overpayment
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->uuid('order_id')->nullable()->index();
            $table->uuid('refund_id')->nullable();
            $table->string('reference_type', 48)->nullable();
            $table->string('reference_id', 64)->nullable();
            $table->string('reason', 500)->nullable();
            $table->uuid('actor_id')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->timestampTz('expires_at')->nullable(); // credits only, when the wallet expiry setting is on
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['wallet_account_id', 'id']);
            $table->index(['source', 'created_at']);
        });
        DB::statement("ALTER TABLE wallet_entries ADD CONSTRAINT wallet_entries_direction_check CHECK (direction IN ('credit','debit'))");
        DB::statement('ALTER TABLE wallet_entries ADD CONSTRAINT wallet_entries_amount_check CHECK (amount > 0 AND balance_after >= 0)');
        DB::unprepared('CREATE TRIGGER wallet_entries_append_only BEFORE UPDATE OR DELETE ON wallet_entries FOR EACH ROW EXECUTE FUNCTION prevent_ledger_mutation()');

        // A manual credit or debit above the approval amount waits here for a second admin; below it, it is applied at once (and still recorded here).
        Schema::create('wallet_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 8);
            $table->string('source', 32)->default('goodwill'); // goodwill | correction
            $table->decimal('amount', 12, 2);
            $table->string('reason', 500);
            $table->string('status', 16)->default('pending'); // pending | applied | rejected
            $table->uuid('requested_by');
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedBigInteger('wallet_entry_id')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique(); // a double-clicked form asks once
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
        DB::statement("ALTER TABLE wallet_adjustments ADD CONSTRAINT wallet_adjustments_check CHECK (amount > 0 AND direction IN ('credit','debit') AND status IN ('pending','applied','rejected'))");

        $this->setPaymentMethods(fn (array $methods) => array_values(array_unique([...$methods, 'wallet'])));
    }

    public function down(): void
    {
        $this->setPaymentMethods(fn (array $methods) => array_values(array_diff($methods, ['wallet'])));
        Schema::dropIfExists('wallet_adjustments');
        Schema::dropIfExists('wallet_entries');
        Schema::dropIfExists('wallet_accounts');
    }

    /** Rewrites orders_payment_method_check from the methods it holds now, so a method another migration added (fawran) is kept. */
    private function setPaymentMethods(callable $change): void
    {
        $def = (string) (DB::selectOne("SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = 'orders_payment_method_check'")->def ?? '');
        preg_match_all("/'([a-z_]+)'/", $def, $m);
        $methods = $change($m[1] ?: ['sadad', 'cod', 'pay_at_pickup']);
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_method_check');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_payment_method_check CHECK (payment_method IN ('.implode(',', array_map(fn ($x) => "'".$x."'", $methods)).'))');
    }
};
