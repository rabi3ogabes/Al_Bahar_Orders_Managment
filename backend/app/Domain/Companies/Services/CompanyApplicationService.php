<?php

namespace App\Domain\Companies\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Orders\Models\UserAddress;
use App\Support\DomainException;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A customer asks for a company account; staff approve it, ask for changes, or decline it (docs/api/COMPANY_ACCOUNTS.md, section "Apply").
 * One open application per customer (database index). Every decision is audited and the customer is told through the notification system,
 * under the rules the owner set for each event.
 */
class CompanyApplicationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyDocumentStore $documents,
        private readonly CompanySettings $settings,
    ) {}

    /** The customer's latest application (open or decided), or null. */
    public function latest(User $user): ?CompanyApplication
    {
        return CompanyApplication::where('user_id', $user->id)->orderByDesc('submitted_at')->first();
    }

    /**
     * Sends a new application, or sends again the one staff asked to change.
     *
     * @param  array{name_en: string, name_ar?: ?string, cr_number: string, contact_name: string, contact_phone: string, contact_email: string,
     *               address_id: string, monthly_spend: string}  $data
     *
     * @throws DomainException company_application_open | already_in_company | company_cr_taken | company_address_invalid | media_invalid
     */
    public function submit(User $user, array $data, ?UploadedFile $document = null): CompanyApplication
    {
        if (CompanyMember::where('user_id', $user->id)->whereNull('removed_at')->exists()) {
            throw DomainException::make('already_in_company', 409);
        }
        $address = UserAddress::where('user_id', $user->id)->whereKey($data['address_id'])->first();
        if ($address === null) {
            throw DomainException::make('company_address_invalid', 422);
        }
        $cr = Str::upper(trim($data['cr_number']));
        if (Company::whereRaw('lower(cr_number) = ?', [Str::lower($cr)])->exists()) {
            throw DomainException::make('company_cr_taken', 409);
        }
        $fields = [
            'name_en' => trim($data['name_en']), 'name_ar' => filled($data['name_ar'] ?? null) ? trim((string) $data['name_ar']) : null, 'cr_number' => $cr,
            'contact_name' => trim($data['contact_name']), 'contact_phone' => Phone::normalize($data['contact_phone']) ?? trim($data['contact_phone']),
            'contact_email' => Str::lower(trim($data['contact_email'])), 'address_id' => $address->id, 'address_snapshot' => $address->snapshot(),
            'monthly_spend' => $data['monthly_spend'],
        ];
        $open = CompanyApplication::where('user_id', $user->id)->whereIn('status', CompanyApplication::OPEN)->first();
        if ($open !== null && $open->status !== 'changes_requested') {
            throw DomainException::make('company_application_open', 409);
        }

        $application = $open ?? new CompanyApplication(['user_id' => $user->id]);
        if (! $application->exists) {
            $application->id = (string) Str::uuid();
        }
        $stored = $document ? $this->documents->store($application->id, $document) : null;
        try {
            return DB::transaction(function () use ($application, $fields, $stored, $user) {
                $old = $application->exists ? $application->only([...array_keys($fields), 'status']) : [];
                $previous = $application->hasDocument() ? ['disk' => (string) $application->document_disk, 'path' => (string) $application->document_path] : null;
                $application->fill($fields + ['status' => 'submitted', 'submitted_at' => now(), 'review_note' => $application->exists ? $application->review_note : null]);
                if ($stored !== null) {
                    $application->fill(['document_disk' => $stored['disk'], 'document_path' => $stored['path'], 'document_mime' => $stored['mime'], 'document_size' => $stored['size']]);
                }
                $application->lock_version = (int) $application->lock_version + 1;
                $application->save();
                $this->audit->log($old === [] ? 'company.application_submitted' : 'company.application_resubmitted', $application, $old,
                    ['status' => 'submitted', 'name_en' => $application->name_en, 'cr_number' => $application->cr_number], actor: $user);
                if ($stored !== null && $previous !== null) {
                    DB::afterCommit(fn () => $this->documents->discard($previous));
                }

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            if ($stored !== null) {
                $this->documents->discard($stored);
            }
            throw DomainException::make('company_application_open', 409);
        } catch (\Throwable $e) {
            if ($stored !== null) {
                $this->documents->discard($stored);
            }
            throw $e;
        }
    }

    /**
     * Approves an application: the company is created with its owner as its first admin.
     *
     * @param  array{discount_percent?: string|int|float|null, credit_limit?: string|int|float|null, payment_terms_days?: int|null, on_account_enabled?: bool}  $terms
     *
     * @throws DomainException company_application_closed | already_in_company | company_cr_taken
     */
    public function approve(CompanyApplication $application, User $staff, array $terms = [], ?string $note = null): Company
    {
        return DB::transaction(function () use ($application, $staff, $terms, $note) {
            $a = CompanyApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if (! $a->isOpen()) {
                throw DomainException::make('company_application_closed', 409);
            }
            if (CompanyMember::where('user_id', $a->user_id)->whereNull('removed_at')->exists()) {
                throw DomainException::make('already_in_company', 409);
            }
            if (Company::whereRaw('lower(cr_number) = ?', [Str::lower($a->cr_number)])->exists()) {
                throw DomainException::make('company_cr_taken', 409);
            }
            $percent = (string) ($terms['discount_percent'] ?? '0');
            $company = Company::create([
                'name_en' => $a->name_en, 'name_ar' => $a->name_ar, 'cr_number' => $a->cr_number, 'contact_name' => $a->contact_name,
                'contact_phone' => $a->contact_phone, 'contact_email' => $a->contact_email, 'address_snapshot' => $a->address_snapshot,
                'monthly_spend' => $a->monthly_spend, 'status' => 'active', 'owner_id' => $a->user_id, 'application_id' => $a->id,
                'discount_percent' => is_numeric($percent) ? max(0, min(Company::MAX_PERCENT, (float) $percent)) : 0,
                'credit_limit' => max(0, (float) ($terms['credit_limit'] ?? 0)),
                'payment_terms_days' => in_array((int) ($terms['payment_terms_days'] ?? 0), Company::TERMS, true) ? (int) $terms['payment_terms_days'] : $this->settings->defaultTermsDays(),
                'on_account_enabled' => (bool) ($terms['on_account_enabled'] ?? false),
                'approved_by' => $staff->id, 'approved_at' => now(),
            ]);
            CompanyMember::create(['company_id' => $company->id, 'user_id' => $a->user_id, 'role' => 'admin', 'is_owner' => true, 'added_by' => $staff->id]);
            $a->forceFill(['status' => 'approved', 'reviewed_by' => $staff->id, 'reviewed_at' => now(), 'review_note' => $note ? trim($note) : null,
                'company_id' => $company->id, 'lock_version' => $a->lock_version + 1])->save();
            $this->audit->log('company.application_approved', $a, ['status' => 'submitted'], ['status' => 'approved', 'company_id' => $company->id,
                'discount_percent' => (string) $company->discount_percent, 'credit_limit' => (string) $company->credit_limit,
                'payment_terms_days' => $company->payment_terms_days, 'on_account_enabled' => $company->on_account_enabled], actor: $staff);
            $this->tell($a->user_id, 'company.application_approved', ['company' => $company->name_en]);

            return $company;
        });
    }

    /** Sends the application back to the customer with what to change; they edit it and send it again. */
    public function requestChanges(CompanyApplication $application, User $staff, string $reason): CompanyApplication
    {
        return $this->decide($application, $staff, 'changes_requested', $reason, 'company.application_changes_requested');
    }

    public function decline(CompanyApplication $application, User $staff, string $reason): CompanyApplication
    {
        return $this->decide($application, $staff, 'declined', $reason, 'company.application_declined');
    }

    private function decide(CompanyApplication $application, User $staff, string $status, string $reason, string $event): CompanyApplication
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw DomainException::make('company_reason_required');
        }

        return DB::transaction(function () use ($application, $staff, $status, $reason, $event) {
            $a = CompanyApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            // Changes can be asked only while staff hold it; a declined or approved application is closed.
            if ($a->status !== 'submitted') {
                throw DomainException::make('company_application_closed', 409);
            }
            $old = $a->status;
            $a->forceFill(['status' => $status, 'reviewed_by' => $staff->id, 'reviewed_at' => now(), 'review_note' => mb_substr($reason, 0, 500),
                'lock_version' => $a->lock_version + 1])->save();
            $this->audit->log($event, $a, ['status' => $old], ['status' => $status, 'reason' => $a->review_note], actor: $staff);
            $this->tell($a->user_id, $event, ['company' => $a->name_en, 'reason' => (string) $a->review_note]);

            return $a;
        });
    }

    /** @param  array<string, string>  $data */
    private function tell(string $userId, string $event, array $data): void
    {
        DB::afterCommit(fn () => rescue(function () use ($userId, $event, $data) {
            $user = User::find($userId);
            if ($user !== null) {
                app(NotificationService::class)->notify($user, $event, $data + ['deep_link' => 'albahar://company', 'reference' => $userId]);
            }
        }, report: true));
    }
}
