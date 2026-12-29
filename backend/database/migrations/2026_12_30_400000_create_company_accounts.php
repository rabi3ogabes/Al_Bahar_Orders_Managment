<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company accounts (B2B), docs/api/COMPANY_ACCOUNTS.md.
 *
 *  - company_applications: what a signed-in customer asks for (one open application per customer). The CR document, when sent, sits on the
 *    PRIVATE disk and is only reached through a short-lived signed staff route.
 *  - companies: an approved account, its prices (a percentage for the whole catalog, per category, and fixed prices per product) and its
 *    credit (limit, terms in days, and whether it may pay on account).
 *  - company_members: who buys for the company. A person belongs to at most one company at a time.
 *  - company_invitations: a member invites a colleague by phone; the colleague accepts from their own customer account.
 *  - company_ledger_entries: the account, append-only like every money ledger here (debit = the company owes more, credit = it owes less).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('submitted');          // submitted | changes_requested | approved | declined
            $table->string('name_en', 160);
            $table->string('name_ar', 160)->nullable();
            $table->string('cr_number', 32);
            $table->string('contact_name', 120);
            $table->string('contact_phone', 20);
            $table->string('contact_email', 191);
            $table->foreignUuid('address_id')->nullable()->constrained('user_addresses')->nullOnDelete();
            $table->jsonb('address_snapshot')->nullable();
            $table->string('monthly_spend', 16);                         // under_5k | 5k_20k | 20k_50k | over_50k
            $table->string('document_disk', 32)->nullable();
            $table->string('document_path', 255)->nullable();
            $table->string('document_mime', 64)->nullable();
            $table->unsignedInteger('document_size')->nullable();
            $table->string('review_note', 500)->nullable();              // the reason the customer sees (changes needed, declined)
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('submitted_at');
            $table->uuid('company_id')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampsTz();

            $table->index(['status', 'submitted_at']);
            $table->index('user_id');
        });
        DB::statement("ALTER TABLE company_applications ADD CONSTRAINT company_applications_status_check CHECK (status IN ('submitted','changes_requested','approved','declined'))");
        DB::statement("ALTER TABLE company_applications ADD CONSTRAINT company_applications_spend_check CHECK (monthly_spend IN ('under_5k','5k_20k','20k_50k','over_50k'))");
        // One open application per customer.
        DB::statement("CREATE UNIQUE INDEX company_applications_open_unique ON company_applications (user_id) WHERE status IN ('submitted','changes_requested')");

        Schema::create('companies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name_en', 160);
            $table->string('name_ar', 160)->nullable();
            $table->string('cr_number', 32);
            $table->string('contact_name', 120);
            $table->string('contact_phone', 20);
            $table->string('contact_email', 191);
            $table->jsonb('address_snapshot')->nullable();
            $table->string('monthly_spend', 16)->nullable();
            $table->string('status', 12)->default('active');             // active | suspended
            $table->foreignUuid('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('application_id')->nullable()->constrained('company_applications')->nullOnDelete();
            $table->decimal('discount_percent', 5, 2)->default(0);       // the whole catalog, 0-50
            $table->boolean('on_account_enabled')->default(false);
            $table->decimal('credit_limit', 12, 2)->default(0);
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->string('internal_note', 1000)->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampsTz();

            $table->index('status');
        });
        DB::statement("ALTER TABLE companies ADD CONSTRAINT companies_status_check CHECK (status IN ('active','suspended'))");
        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_discount_check CHECK (discount_percent >= 0 AND discount_percent <= 50)');
        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_credit_check CHECK (credit_limit >= 0)');
        DB::statement('ALTER TABLE companies ADD CONSTRAINT companies_terms_check CHECK (payment_terms_days IN (7,15,30))');
        DB::statement('CREATE UNIQUE INDEX companies_cr_unique ON companies (lower(cr_number))');
        DB::statement('ALTER TABLE company_applications ADD CONSTRAINT company_applications_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL');

        Schema::create('company_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 12)->default('buyer');                // admin | buyer
            $table->boolean('is_owner')->default(false);
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('removed_at')->nullable();
            $table->foreignUuid('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['company_id', 'removed_at']);
        });
        DB::statement("ALTER TABLE company_members ADD CONSTRAINT company_members_role_check CHECK (role IN ('admin','buyer'))");
        // A person belongs to at most one company at a time.
        DB::statement('CREATE UNIQUE INDEX company_members_one_company ON company_members (user_id) WHERE removed_at IS NULL');

        Schema::create('company_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('phone', 20);
            $table->string('role', 12)->default('buyer');
            $table->string('status', 12)->default('pending');            // pending | accepted | declined | revoked
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();   // who answered
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->timestampsTz();

            $table->index(['phone', 'status']);
        });
        DB::statement("ALTER TABLE company_invitations ADD CONSTRAINT company_invitations_role_check CHECK (role IN ('admin','buyer'))");
        DB::statement("ALTER TABLE company_invitations ADD CONSTRAINT company_invitations_status_check CHECK (status IN ('pending','accepted','declined','revoked'))");
        DB::statement("CREATE UNIQUE INDEX company_invitations_pending_unique ON company_invitations (company_id, phone) WHERE status = 'pending'");

        Schema::create('company_price_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('categories')->cascadeOnDelete();
            $table->decimal('percent', 5, 2);
            $table->timestampsTz();

            $table->unique(['company_id', 'category_id']);
        });
        DB::statement('ALTER TABLE company_price_rules ADD CONSTRAINT company_price_rules_percent_check CHECK (percent >= 0 AND percent <= 50)');

        Schema::create('company_product_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignUuid('product_variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->timestampsTz();

            $table->index(['company_id', 'product_id']);
        });
        DB::statement('ALTER TABLE company_product_prices ADD CONSTRAINT company_product_prices_price_check CHECK (price > 0)');
        DB::statement('CREATE UNIQUE INDEX company_product_prices_product_unique ON company_product_prices (company_id, product_id) WHERE product_variant_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX company_product_prices_variant_unique ON company_product_prices (company_id, product_variant_id) WHERE product_variant_id IS NOT NULL');

        Schema::create('company_ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('type', 16);                                  // order | order_change | cancellation | refund | payment | adjustment
            $table->string('direction', 6);                              // debit (owes more) | credit (owes less)
            $table->decimal('amount', 12, 2);
            $table->foreignUuid('order_id')->nullable()->constrained('orders')->restrictOnDelete();
            $table->string('method', 16)->nullable();                    // payments: bank_transfer | fawran | cheque | cash
            $table->string('reference', 64)->nullable();
            $table->date('entry_date');
            $table->date('due_date')->nullable();                        // order debits: the date the terms run out
            $table->string('note', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['company_id', 'entry_date']);
            $table->index('order_id');
        });
        DB::statement("ALTER TABLE company_ledger_entries ADD CONSTRAINT company_ledger_type_check CHECK (type IN ('order','order_change','cancellation','refund','payment','adjustment'))");
        DB::statement("ALTER TABLE company_ledger_entries ADD CONSTRAINT company_ledger_direction_check CHECK (direction IN ('debit','credit'))");
        DB::statement("ALTER TABLE company_ledger_entries ADD CONSTRAINT company_ledger_method_check CHECK (method IS NULL OR method IN ('bank_transfer','fawran','cheque','cash'))");
        DB::statement('ALTER TABLE company_ledger_entries ADD CONSTRAINT company_ledger_amount_check CHECK (amount > 0)');
        // The same bank reference is never recorded twice for one company.
        DB::statement("CREATE UNIQUE INDEX company_ledger_payment_reference_unique ON company_ledger_entries (company_id, lower(reference)) WHERE type = 'payment' AND reference IS NOT NULL");
        DB::unprepared('CREATE TRIGGER company_ledger_entries_append_only BEFORE UPDATE OR DELETE ON company_ledger_entries FOR EACH ROW EXECUTE FUNCTION prevent_ledger_mutation()');
    }

    public function down(): void
    {
        Schema::dropIfExists('company_ledger_entries');
        Schema::dropIfExists('company_product_prices');
        Schema::dropIfExists('company_price_rules');
        Schema::dropIfExists('company_invitations');
        Schema::dropIfExists('company_members');
        DB::statement('ALTER TABLE company_applications DROP CONSTRAINT IF EXISTS company_applications_company_fk');
        Schema::dropIfExists('companies');
        Schema::dropIfExists('company_applications');
    }
};
