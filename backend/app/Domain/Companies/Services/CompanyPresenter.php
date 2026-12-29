<?php

namespace App\Domain\Companies\Services;

use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Models\CompanyInvitation;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Services\FawranSettings;
use App\Support\BusinessTime;
use App\Support\Money;
use App\Support\Phone;

/** What the customer API answers about company accounts (docs/api/COMPANY_ACCOUNTS.md). Money is always {amount, currency, formatted}. */
final class CompanyPresenter
{
    public function __construct(private readonly CompanyLedger $ledger) {}

    /** @return array<string, mixed>|null */
    public function application(?CompanyApplication $a, string $locale): ?array
    {
        if ($a === null) {
            return null;
        }

        return [
            'id' => $a->id, 'status' => $a->status, 'status_label' => __('companies.application_status.'.$a->status, [], $locale),
            'name_en' => $a->name_en, 'name_ar' => $a->name_ar, 'cr_number' => $a->cr_number, 'contact_name' => $a->contact_name,
            'contact_phone' => $a->contact_phone, 'contact_email' => $a->contact_email, 'address_id' => $a->address_id, 'address' => $a->address_snapshot,
            'monthly_spend' => $a->monthly_spend, 'has_document' => $a->hasDocument(),
            // The reason staff gave when they asked for changes or declined; null otherwise.
            'reason' => in_array($a->status, ['changes_requested', 'declined'], true) ? $a->review_note : null,
            'can_edit' => $a->status === 'changes_requested',
            'submitted_at' => BusinessTime::iso($a->submitted_at), 'reviewed_at' => BusinessTime::iso($a->reviewed_at),
        ];
    }

    /** @return array<string, mixed> */
    public function company(Company $c, ?CompanyMember $me, string $locale): array
    {
        return [
            'id' => $c->id, 'name' => $c->name($locale), 'name_en' => $c->name_en, 'name_ar' => $c->name_ar, 'cr_number' => $c->cr_number,
            'status' => $c->status, 'contact_name' => $c->contact_name, 'contact_phone' => $c->contact_phone, 'contact_email' => $c->contact_email,
            'address' => $c->address_snapshot, 'discount_percent' => (string) $c->discount_percent,
            'role' => $me?->role, 'is_owner' => (bool) $me?->is_owner,
            'can_manage_members' => (bool) $me?->isAdmin(), 'can_view_account' => (bool) $me?->isAdmin(),
            'on_account' => ['enabled' => $c->on_account_enabled && app(CompanySettings::class)->payOnAccount() && Money::of($c->credit_limit)->isPositive(),
                'terms_days' => $c->payment_terms_days],
        ];
    }

    /** @return array<string, mixed> */
    public function member(CompanyMember $m, ?User $viewer = null): array
    {
        return [
            'id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->user?->name, 'phone' => Phone::mask($m->user?->phone),
            'role' => $m->role, 'is_owner' => $m->is_owner, 'is_me' => $viewer !== null && $viewer->id === $m->user_id,
            'joined_at' => BusinessTime::iso($m->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public function invitation(CompanyInvitation $i, string $locale, bool $forInvitee = false): array
    {
        return [
            'id' => $i->id, 'phone' => $forInvitee ? null : Phone::mask($i->phone), 'role' => $i->role, 'status' => $i->status,
            'company' => $forInvitee && $i->company ? ['id' => $i->company->id, 'name' => $i->company->name($locale)] : null,
            'expires_at' => BusinessTime::iso($i->expires_at), 'created_at' => BusinessTime::iso($i->created_at),
        ];
    }

    /**
     * The company's account for its admins: balance, overdue, credit and how to pay.
     *
     * @return array<string, mixed>
     */
    public function account(Company $c, string $locale): array
    {
        $balance = $this->ledger->balance($c);
        $limit = Money::of($c->credit_limit);
        $overdue = $this->ledger->overdue($c);
        $fawran = app(FawranSettings::class);

        return [
            'balance' => $this->money($balance->max(Money::zero()), $locale),
            'credit' => $this->money(Money::zero()->minus($balance)->max(Money::zero()), $locale),
            'overdue' => $this->money($overdue, $locale),
            'credit_limit' => $this->money($limit, $locale),
            'available' => $this->money($limit->minus($balance)->max(Money::zero()), $locale),
            'terms_days' => $c->payment_terms_days,
            'on_account_enabled' => $c->on_account_enabled && app(CompanySettings::class)->payOnAccount() && $limit->isPositive(),
            'oldest_due' => $this->ledger->oldestDue($c)?->toDateString(),
            'open_orders' => $this->ledger->openOrders($c)->map(fn (array $o) => ['order_id' => $o['order']->id, 'number' => $o['order']->number,
                'due_date' => $o['due']->toDateString(), 'left' => $this->money($o['left'], $locale), 'overdue' => $o['overdue']])->all(),
            // How to pay: the Fawran receiving details the owner set in Settings > Payments (never written in code), when Fawran is on.
            'how_to_pay' => [
                'fawran' => $fawran->available() ? $fawran->payTo() : null,
                'reference' => $c->cr_number,
                'note' => __('companies.how_to_pay_note', ['reference' => $c->cr_number], $locale),
            ],
        ];
    }

    /** @return array{amount: string, currency: string, formatted: string} */
    public function money(Money $m, string $locale): array
    {
        return ['amount' => $m->toDecimal(), 'currency' => $m->currency, 'formatted' => $m->format($locale)];
    }
}
