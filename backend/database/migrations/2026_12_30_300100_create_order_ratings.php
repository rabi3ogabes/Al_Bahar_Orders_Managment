<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ratings after delivery (docs/api/RATINGS.md).
 *
 *  - order_ratings: the customer's rating of an order (1–5 + quick tags + an optional comment) and, for a delivery, of the driver. One per order.
 *    A low rating opens a follow-up for the branch (`follow_up_status` open → resolved, with who handled it and a note).
 *  - rating_prompts: the "How was your order?" message sent once after the order arrived, and its single reminder.
 * Product reviews stay in `reviews` (verified purchase, moderation, product averages): the rating screen reuses them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('order_fulfillment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('delivery_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('driver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('fulfillment_type', 16);
            $table->unsignedSmallInteger('rating');
            $table->jsonb('tags')->nullable();
            $table->text('comment')->nullable();
            $table->unsignedSmallInteger('driver_rating')->nullable();
            $table->jsonb('driver_tags')->nullable();
            $table->text('driver_comment')->nullable();
            $table->boolean('comment_hidden')->default(false);      // moderation: an abusive comment is hidden from the driver app and the lists
            $table->string('locale', 5)->default('en');
            $table->boolean('needs_attention')->default(false);
            $table->string('follow_up_status', 16)->nullable();     // open | resolved
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->timestampTz('apology_sent_at')->nullable();
            $table->timestampsTz();

            $table->index(['branch_id', 'created_at']);
            $table->index(['driver_id', 'created_at']);
        });
        DB::statement('ALTER TABLE order_ratings ADD CONSTRAINT order_ratings_rating_check CHECK (rating BETWEEN 1 AND 5 AND (driver_rating IS NULL OR driver_rating BETWEEN 1 AND 5))');
        DB::statement("ALTER TABLE order_ratings ADD CONSTRAINT order_ratings_follow_up_check CHECK (follow_up_status IS NULL OR follow_up_status IN ('open','resolved'))");
        DB::statement("CREATE INDEX order_ratings_open_idx ON order_ratings (branch_id, created_at) WHERE follow_up_status = 'open'");

        Schema::create('rating_prompts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('arrived_at');
            $table->timestampTz('requested_at')->nullable();
            $table->timestampTz('reminded_at')->nullable();
            $table->timestampsTz();

            $table->index('requested_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rating_prompts');
        Schema::dropIfExists('order_ratings');
    }
};
