<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who wrote a Fawran report (docs/api/FAWRAN.md, "Bank statement matching"): `customer` (the app or the web store, as until now) or `statement`
 * (finance found the money in the bank statement for an order whose customer never reported it, and recorded the report on their behalf).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fawran_transfers', function (Blueprint $table) {
            $table->string('source', 12)->default('customer');
        });
        DB::statement("ALTER TABLE fawran_transfers ADD CONSTRAINT fawran_transfers_source_check CHECK (source IN ('customer','statement'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fawran_transfers DROP CONSTRAINT IF EXISTS fawran_transfers_source_check');
        Schema::table('fawran_transfers', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};
