<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A Fawran report recorded by the branch or an admin from the order itself (docs/api/FAWRAN.md, "Staff payment actions on the order"): the person
 * checked the bank account and confirmed the payment whether or not the customer reported the transfer. Adds `staff` next to `customer` and `statement`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE fawran_transfers DROP CONSTRAINT IF EXISTS fawran_transfers_source_check');
        DB::statement("ALTER TABLE fawran_transfers ADD CONSTRAINT fawran_transfers_source_check CHECK (source IN ('customer','statement','staff'))");
    }

    public function down(): void
    {
        // Rows written by staff keep their meaning as reports recorded on the customer's behalf, like the statement ones.
        DB::statement("UPDATE fawran_transfers SET source = 'statement' WHERE source = 'staff'");
        DB::statement('ALTER TABLE fawran_transfers DROP CONSTRAINT IF EXISTS fawran_transfers_source_check');
        DB::statement("ALTER TABLE fawran_transfers ADD CONSTRAINT fawran_transfers_source_check CHECK (source IN ('customer','statement'))");
    }
};
