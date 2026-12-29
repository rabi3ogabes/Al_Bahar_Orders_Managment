<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Orders placed for a company (docs/api/COMPANY_ACCOUNTS.md):
 *  - company_id and company_snapshot (the name and CR number as they were when the order was placed, for the invoice), and the customer's PO number;
 *  - orders.payment_method accepts `on_account` (pay later against the company's credit). payments.method and payments.provider have no list of
 *    values: `on_account` / `on_account`.
 *
 * The payment-method check is rebuilt from the LIVE list (read from pg_constraint), so every value another change added before or after this one
 * stays allowed: up() only adds `on_account`, down() only takes it away again, and only while no order uses it.
 */
return new class extends Migration
{
    private const CHECK = 'orders_payment_method_check';

    private const METHOD = 'on_account';

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignUuid('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->jsonb('company_snapshot')->nullable();
            $table->string('po_number', 40)->nullable();
            $table->index('company_id');
        });

        $methods = $this->liveMethods();
        if (! in_array(self::METHOD, $methods, true)) {
            $this->rebuild([...$methods, self::METHOD]);
        }
    }

    public function down(): void
    {
        if (! DB::table('orders')->where('payment_method', self::METHOD)->exists()) {
            $methods = array_values(array_diff($this->liveMethods(), [self::METHOD]));
            if ($methods !== []) {
                $this->rebuild($methods);
            }
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['company_id']);
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn(['company_snapshot', 'po_number']);
        });
    }

    /**
     * The values the check allows right now, in its order. Its definition reads like
     * CHECK (((payment_method)::text = ANY ((ARRAY['sadad'::character varying, 'cod'::character varying])::text[]))).
     *
     * @return list<string>
     */
    private function liveMethods(): array
    {
        $def = DB::selectOne("SELECT pg_get_constraintdef(c.oid) AS def FROM pg_constraint c WHERE c.conname = ? AND c.conrelid = 'orders'::regclass", [self::CHECK]);
        if ($def === null) {
            // No check at all (never expected): start from the values every release has had.
            return ['sadad', 'cod', 'pay_at_pickup', 'fawran'];
        }
        preg_match_all("/'([a-z0-9_]+)'/", (string) $def->def, $m);

        return array_values(array_unique($m[1]));
    }

    /** @param  list<string>  $methods */
    private function rebuild(array $methods): void
    {
        $list = implode(',', array_map(fn (string $m) => "'".$m."'", $methods));
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS '.self::CHECK);
        DB::statement('ALTER TABLE orders ADD CONSTRAINT '.self::CHECK." CHECK (payment_method IN ({$list}))");
    }
};
