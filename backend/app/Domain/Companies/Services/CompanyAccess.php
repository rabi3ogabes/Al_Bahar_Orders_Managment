<?php

namespace App\Domain\Companies\Services;

use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Identity\Models\User;
use App\Support\DomainException;

/** Who may do what in a company account, read from the database each time (never from the client). */
final class CompanyAccess
{
    /** The person's current membership (any company status), with its company; null when they belong to none. */
    public function membership(User $user): ?CompanyMember
    {
        return CompanyMember::query()->where('user_id', $user->id)->whereNull('removed_at')->with('company')->first();
    }

    /** The membership of an ACTIVE company (a suspended company buys nothing and sees nothing but its status). */
    public function activeMembership(User $user): ?CompanyMember
    {
        $m = $this->membership($user);

        return $m && $m->company?->isActive() ? $m : null;
    }

    /** @throws DomainException not_company_member when the person is not in an active company */
    public function member(User $user): CompanyMember
    {
        return $this->activeMembership($user) ?? throw DomainException::make('not_company_member', 403);
    }

    /** @throws DomainException company_admin_only when the person is a buyer, not an admin of their company */
    public function admin(User $user): CompanyMember
    {
        $m = $this->member($user);
        if (! $m->isAdmin()) {
            throw DomainException::make('company_admin_only', 403);
        }

        return $m;
    }
}
