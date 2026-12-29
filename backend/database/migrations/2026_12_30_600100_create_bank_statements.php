<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bank statement matching for Fawran transfers (docs/api/FAWRAN.md, "Bank statement matching").
 *
 *  - bank_statements: one row per uploaded statement (who, when, the file on the PRIVATE disk, the columns chosen, the counts for the history).
 *  - bank_statement_lines: every transaction read from it. A credit line may carry ONE suggestion (a waiting transfer, or an order whose customer never
 *    reported the transfer) with its score, confidence and reasons; a person confirms it. A line is used once: the partial unique index makes sure one
 *    transfer is confirmed by one line only, and a line already seen in this or an earlier statement (same date, amount and reference) is a duplicate.
 *  - bank_statement_profiles: the columns chosen for a bank, offered again on the next statement of the same bank.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('bank_name', 60);
            $table->string('bank_key', 60);
            $table->string('original_name', 255);
            $table->string('file_disk', 32);
            $table->string('file_path', 255);
            $table->char('file_hash', 64);
            $table->unsignedInteger('file_bytes');
            $table->string('format', 8);                                 // csv | xlsx
            $table->string('encoding', 16)->nullable();                  // UTF-8 | UTF-16LE | UTF-16BE | Windows-1256 (CSV only)
            $table->string('delimiter', 4)->nullable();                  // , ; tab | (CSV only)
            $table->unsignedSmallInteger('header_row')->default(1);      // the row holding the column names (0: none)
            $table->jsonb('mapping')->nullable();                        // field => column index
            $table->string('date_order', 4)->default('dmy');             // dmy | mdy, for dates such as 03/04/2026
            $table->string('status', 12)->default('mapping');            // mapping | matched
            $table->unsignedInteger('lines_count')->default(0);
            $table->unsignedInteger('credits_count')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('confirmed_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->unsignedInteger('duplicates_count')->default(0);
            $table->unsignedInteger('ignored_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->decimal('confirmed_total', 14, 2)->default(0);
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->foreignUuid('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('matched_at')->nullable();
            $table->timestampsTz();

            $table->index('created_at');
            $table->index(['uploaded_by', 'created_at']);
            $table->index('file_hash');
        });
        DB::statement("ALTER TABLE bank_statements ADD CONSTRAINT bank_statements_status_check CHECK (status IN ('mapping','matched'))");
        DB::statement("ALTER TABLE bank_statements ADD CONSTRAINT bank_statements_format_check CHECK (format IN ('csv','xlsx'))");
        DB::statement("ALTER TABLE bank_statements ADD CONSTRAINT bank_statements_date_order_check CHECK (date_order IN ('dmy','mdy'))");

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('bank_statement_id')->constrained('bank_statements')->cascadeOnDelete();
            $table->unsignedInteger('line_no');                          // the row number in the file, so finance can find it
            $table->timestampTz('booked_at')->nullable();               // Qatar time, midnight when the statement gives no time
            $table->date('booked_on')->nullable();                      // the Qatar date
            $table->boolean('has_time')->default(false);
            $table->string('direction', 6)->nullable();                  // credit | debit
            $table->decimal('amount', 12, 2)->nullable();                // always positive; direction says which way
            $table->decimal('balance', 14, 2)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('sender_name', 160)->nullable();
            $table->jsonb('raw')->nullable();                            // the cells as text, kept only for a line that could not be read
            $table->char('fingerprint', 64)->nullable();                 // date + amount + reference (or description), to find the same line again
            $table->uuid('duplicate_of')->nullable();                    // the line first read (self reference, added below)
            $table->string('status', 14);                                // debit | invalid | duplicate | open | confirmed | not_customer
            $table->string('problem', 16)->nullable();                   // invalid: date | amount
            $table->string('match_kind', 8)->nullable();                 // transfer | order
            $table->foreignUuid('fawran_transfer_id')->nullable()->constrained('fawran_transfers')->nullOnDelete();
            $table->foreignUuid('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->smallInteger('score')->nullable();
            $table->string('confidence', 8)->nullable();                 // high | medium | low
            $table->jsonb('reasons')->nullable();
            $table->boolean('manual')->default(false);                   // the suggestion was chosen (or removed) by a person: matching again keeps it
            $table->string('result', 10)->nullable();                    // confirmed | refused (the last attempt)
            $table->string('result_code', 48)->nullable();
            $table->string('result_message', 300)->nullable();
            $table->string('note', 300)->nullable();                     // why it is not a customer payment
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->index(['bank_statement_id', 'status']);
            $table->index(['bank_statement_id', 'line_no']);
            $table->index('fingerprint');
            $table->index('fawran_transfer_id');
            $table->index('order_id');
        });
        Schema::table('bank_statement_lines', function (Blueprint $table) {
            $table->foreign('duplicate_of')->references('id')->on('bank_statement_lines')->nullOnDelete();
        });
        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_status_check CHECK (status IN ('debit','invalid','duplicate','open','confirmed','not_customer'))");
        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_direction_check CHECK (direction IS NULL OR direction IN ('credit','debit'))");
        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_kind_check CHECK (match_kind IS NULL OR match_kind IN ('transfer','order'))");
        DB::statement("ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_confidence_check CHECK (confidence IS NULL OR confidence IN ('high','medium','low'))");
        DB::statement('ALTER TABLE bank_statement_lines ADD CONSTRAINT bank_statement_lines_amount_check CHECK (amount IS NULL OR amount >= 0)');
        // A line is used once, and a transfer is confirmed by one line only.
        DB::statement("CREATE UNIQUE INDEX bank_statement_lines_transfer_once ON bank_statement_lines (fawran_transfer_id) WHERE status = 'confirmed'");
        // The same bank credit (date, amount, reference) is confirmed once, whichever statement it was read in.
        DB::statement("CREATE UNIQUE INDEX bank_statement_lines_credit_once ON bank_statement_lines (fingerprint) WHERE status = 'confirmed'");

        Schema::create('bank_statement_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('bank_key', 60)->unique();
            $table->string('bank_name', 60);
            $table->jsonb('mapping');                                    // field => {index, label}
            $table->string('date_order', 4)->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_profiles');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
    }
};
