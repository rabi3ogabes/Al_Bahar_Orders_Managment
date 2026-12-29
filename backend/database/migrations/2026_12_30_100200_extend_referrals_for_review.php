<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Refer a friend, smarter rules (docs/api/REFERRALS.md): a referral whose friend's first order was delivered waits as `qualified` until the return
 * window has passed (`eligible_at`); a flagged one waits as `review` for staff, who approve or reject it (who and when is kept here and in the audit log).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->timestampTz('eligible_at')->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->index(['status', 'eligible_at']);
        });
    }

    public function down(): void
    {
        Schema::table('referrals', function (Blueprint $table) {
            $table->dropIndex(['status', 'eligible_at']);
            $table->dropColumn(['eligible_at', 'reviewed_by', 'reviewed_at', 'review_note']);
        });
    }
};
