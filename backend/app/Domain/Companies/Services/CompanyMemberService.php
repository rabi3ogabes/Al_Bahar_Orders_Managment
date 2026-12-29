<?php

namespace App\Domain\Companies\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Companies\Models\Company;
use App\Domain\Companies\Models\CompanyInvitation;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Services\NotificationService;
use App\Support\DomainException;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The people who buy for a company (docs/api/COMPANY_ACCOUNTS.md, section "Members").
 *  - A company admin invites a colleague by phone. The colleague signs in (or creates a customer account) with that phone and accepts.
 *  - Roles: `buyer` places orders for the company; `admin` also manages the members and sees the account and statements.
 *  - A person belongs to at most one company (database index). The owner is never removed and never loses the admin role.
 */
class CompanyMemberService
{
    public function __construct(private readonly AuditLogger $audit, private readonly CompanySettings $settings) {}

    /** @return Collection<int, CompanyMember> */
    public function members(Company $company): Collection
    {
        return CompanyMember::where('company_id', $company->id)->whereNull('removed_at')->with('user')->orderByDesc('is_owner')->orderBy('created_at')->get();
    }

    /** @return Collection<int, CompanyInvitation> */
    public function pendingInvitations(Company $company): Collection
    {
        return CompanyInvitation::where('company_id', $company->id)->where('status', 'pending')->where('expires_at', '>', now())->orderByDesc('created_at')->get();
    }

    /**
     * Invitations waiting for this person (by their own verified phone), with their company.
     *
     * @return Collection<int, CompanyInvitation>
     */
    public function invitationsFor(User $user): Collection
    {
        $phone = Phone::normalize((string) $user->phone);
        if ($phone === null) {
            return new Collection;
        }

        return CompanyInvitation::where('phone', $phone)->where('status', 'pending')->where('expires_at', '>', now())
            ->whereHas('company', fn ($q) => $q->where('status', 'active'))->with('company')->orderByDesc('created_at')->get();
    }

    /** @throws DomainException phone_invalid | invitee_already_in_company | member_limit_reached | invitation_exists */
    public function invite(Company $company, User $by, string $phone, string $role): CompanyInvitation
    {
        $phone = Phone::normalize($phone);
        if ($phone === null) {
            throw DomainException::make('phone_invalid');
        }
        if (! in_array($role, CompanyMember::ROLES, true)) {
            throw DomainException::make('validation_failed');
        }

        return DB::transaction(function () use ($company, $by, $phone, $role) {
            Company::whereKey($company->id)->lockForUpdate()->first(['id']);
            $existing = User::where('phone', $phone)->first();
            if ($existing !== null && CompanyMember::where('user_id', $existing->id)->whereNull('removed_at')->exists()) {
                throw DomainException::make('invitee_already_in_company', 409);
            }
            $taken = CompanyMember::where('company_id', $company->id)->whereNull('removed_at')->count()
                + CompanyInvitation::where('company_id', $company->id)->where('status', 'pending')->where('expires_at', '>', now())->count();
            if ($taken >= $this->settings->maxMembers()) {
                throw DomainException::make('member_limit_reached', 409, ['max' => $this->settings->maxMembers()]);
            }
            // An old invitation to the same phone that ran out is closed first, so the new one can be sent.
            CompanyInvitation::where('company_id', $company->id)->where('phone', $phone)->where('status', 'pending')->where('expires_at', '<=', now())
                ->update(['status' => 'revoked', 'responded_at' => now()]);
            try {
                $inv = CompanyInvitation::create(['company_id' => $company->id, 'phone' => $phone, 'role' => $role, 'status' => 'pending',
                    'invited_by' => $by->id, 'expires_at' => now()->addDays(CompanyInvitation::DAYS)]);
            } catch (UniqueConstraintViolationException) {
                throw DomainException::make('invitation_exists', 409);
            }
            $this->audit->log('company.member_invited', $company, [], ['phone' => Phone::mask($phone), 'role' => $role], actor: $by);
            if ($existing !== null) {
                $this->tell($existing->id, 'company.invited', ['company' => $company->name_en, 'name' => $by->name]);
            }

            return $inv;
        });
    }

    /** @throws DomainException invitation_not_found | already_in_company | member_limit_reached */
    public function accept(User $user, string $invitationId): CompanyMember
    {
        return DB::transaction(function () use ($user, $invitationId) {
            $inv = $this->ownInvitation($user, $invitationId);
            $company = Company::whereKey($inv->company_id)->lockForUpdate()->first();
            if ($company === null || ! $company->isActive()) {
                throw DomainException::make('invitation_not_found', 404);
            }
            if (CompanyMember::where('user_id', $user->id)->whereNull('removed_at')->exists()) {
                throw DomainException::make('already_in_company', 409);
            }
            if (CompanyMember::where('company_id', $company->id)->whereNull('removed_at')->count() >= $this->settings->maxMembers()) {
                throw DomainException::make('member_limit_reached', 409, ['max' => $this->settings->maxMembers()]);
            }
            try {
                $member = CompanyMember::create(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $inv->role, 'is_owner' => false, 'added_by' => $inv->invited_by]);
            } catch (UniqueConstraintViolationException) {
                throw DomainException::make('already_in_company', 409);
            }
            $inv->forceFill(['status' => 'accepted', 'user_id' => $user->id, 'responded_at' => now()])->save();
            // Other companies' invitations to the same person are closed: they now belong to this one.
            CompanyInvitation::where('phone', $inv->phone)->where('status', 'pending')->whereKeyNot($inv->id)->update(['status' => 'declined', 'responded_at' => now()]);
            $this->audit->log('company.member_joined', $company, [], ['user_id' => $user->id, 'role' => $member->role], actor: $user);
            if ($inv->invited_by !== null) {
                $this->tell($inv->invited_by, 'company.member_joined', ['company' => $company->name_en, 'name' => $user->name]);
            }

            return $member;
        });
    }

    public function decline(User $user, string $invitationId): void
    {
        DB::transaction(function () use ($user, $invitationId) {
            $inv = $this->ownInvitation($user, $invitationId);
            $inv->forceFill(['status' => 'declined', 'user_id' => $user->id, 'responded_at' => now()])->save();
        });
    }

    public function revoke(Company $company, User $by, string $invitationId): void
    {
        DB::transaction(function () use ($company, $by, $invitationId) {
            $inv = CompanyInvitation::where('company_id', $company->id)->whereKey($invitationId)->where('status', 'pending')->lockForUpdate()->first()
                ?? throw DomainException::make('invitation_not_found', 404);
            $inv->forceFill(['status' => 'revoked', 'responded_at' => now()])->save();
            $this->audit->log('company.invitation_revoked', $company, [], ['phone' => Phone::mask($inv->phone)], actor: $by);
        });
    }

    /** @throws DomainException member_not_found | cannot_change_owner */
    public function changeRole(Company $company, User $by, string $memberId, string $role): CompanyMember
    {
        if (! in_array($role, CompanyMember::ROLES, true)) {
            throw DomainException::make('validation_failed');
        }

        return DB::transaction(function () use ($company, $by, $memberId, $role) {
            $m = $this->member($company, $memberId);
            if ($m->is_owner) {
                throw DomainException::make('cannot_change_owner', 409);
            }
            $old = $m->role;
            $m->forceFill(['role' => $role])->save();
            $this->audit->log('company.member_role_changed', $company, ['user_id' => $m->user_id, 'role' => $old], ['user_id' => $m->user_id, 'role' => $role], actor: $by);

            return $m;
        });
    }

    /** Removes a member (an admin removing a colleague, staff in the dashboard, or the person leaving). The owner stays. */
    public function remove(Company $company, User $by, string $memberId): void
    {
        DB::transaction(function () use ($company, $by, $memberId) {
            $m = $this->member($company, $memberId);
            if ($m->is_owner) {
                throw DomainException::make('cannot_remove_owner', 409);
            }
            $m->forceFill(['removed_at' => now(), 'removed_by' => $by->id])->save();
            $this->audit->log($by->id === $m->user_id ? 'company.member_left' : 'company.member_removed', $company, ['user_id' => $m->user_id, 'role' => $m->role], [], actor: $by);
        });
    }

    private function member(Company $company, string $memberId): CompanyMember
    {
        return CompanyMember::where('company_id', $company->id)->whereKey($memberId)->whereNull('removed_at')->lockForUpdate()->first()
            ?? throw DomainException::make('member_not_found', 404);
    }

    private function ownInvitation(User $user, string $invitationId): CompanyInvitation
    {
        $phone = Phone::normalize((string) $user->phone);
        $inv = $phone === null ? null : CompanyInvitation::whereKey($invitationId)->where('phone', $phone)->where('status', 'pending')
            ->where('expires_at', '>', now())->lockForUpdate()->first();

        return $inv ?? throw DomainException::make('invitation_not_found', 404);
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
