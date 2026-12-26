<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The drivers the admin lets receive orders directly (Settings > Dispatch, "Drivers run delivery orders"). Per branch, off by default. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branch_employees', function (Blueprint $table) {
            $table->boolean('direct_orders')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('branch_employees', function (Blueprint $table) {
            $table->dropColumn('direct_orders');
        });
    }
};
