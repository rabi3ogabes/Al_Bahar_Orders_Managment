<?php

namespace App\Domain\Companies\Http;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Companies\Models\CompanyApplication;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Companies\Services\CompanyAccess;
use App\Domain\Companies\Services\CompanyApplicationService;
use App\Domain\Companies\Services\CompanyMemberService;
use App\Domain\Companies\Services\CompanyPresenter;
use App\Domain\Companies\Services\CompanyPricing;
use App\Domain\Companies\Services\CompanySettings;
use App\Domain\Companies\Services\CompanyStatement;
use App\Domain\Pricing\Services\PriceResolver;
use App\Http\Controllers\Api\V1\ApiController;
use App\Rules\PhoneNumber;
use App\Support\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Company accounts for customers: /api/v1/me/company… (docs/api/COMPANY_ACCOUNTS.md). Every route answers 403 `feature_disabled` while the owner
 * has company accounts switched off. Who may do what is read from the database each time (CompanyAccess), never taken from the request.
 *
 * @tags Account · Company
 */
class CompanyController extends ApiController
{
    public function __construct(
        private readonly CompanySettings $settings,
        private readonly CompanyAccess $access,
        private readonly CompanyPresenter $present,
    ) {}

    /** Everything the company area needs on one screen: the application, the company and my role, and invitations waiting for me. */
    public function show(CompanyApplicationService $applications, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $user = $this->user();
        $locale = $user->preferredLocale();
        $membership = $this->access->membership($user);
        $company = $membership?->company;

        return response()->json(['data' => [
            'enabled' => true,
            'application' => $this->present->application($applications->latest($user), $locale),
            'company' => $company ? $this->present->company($company, $membership, $locale) : null,
            'invitations' => $company ? [] : $members->invitationsFor($user)->map(fn ($i) => $this->present->invitation($i, $locale, true))->values(),
            'spend_bands' => CompanyApplication::SPEND_BANDS,
        ]]);
    }

    /** Sends the application (multipart when a CR document is attached), or sends again the one staff asked to change. */
    public function apply(Request $request, CompanyApplicationService $applications): JsonResponse
    {
        $this->settings->assertEnabled();
        $data = $request->validate([
            'name_en' => ['required', 'string', 'min:2', 'max:160'],
            'name_ar' => ['nullable', 'string', 'max:160'],
            'cr_number' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9\-\/]{3,32}$/'],
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'contact_phone' => ['required', 'string', new PhoneNumber],
            'contact_email' => ['required', 'email:rfc', 'max:191'],
            'address_id' => ['required', 'uuid'],
            'monthly_spend' => ['required', 'in:'.implode(',', CompanyApplication::SPEND_BANDS)],
            'document' => ['nullable', 'file', 'max:5120'],
        ]);
        $application = $applications->submit($this->user(), $data, $request->file('document'));

        return response()->json(['data' => $this->present->application($application, $this->user()->preferredLocale())], 201);
    }

    public function members(CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $me = $this->access->member($this->user());
        $locale = $this->user()->preferredLocale();

        return response()->json(['data' => [
            'members' => $members->members($me->company)->map(fn (CompanyMember $m) => $this->present->member($m, $this->user()))->values(),
            'invitations' => $me->isAdmin() ? $members->pendingInvitations($me->company)->map(fn ($i) => $this->present->invitation($i, $locale))->values() : [],
            'max_members' => $this->settings->maxMembers(),
        ]]);
    }

    public function invite(Request $request, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $data = $request->validate(['phone' => ['required', 'string', new PhoneNumber], 'role' => ['required', 'in:'.implode(',', CompanyMember::ROLES)]]);
        $me = $this->access->admin($this->user());
        $inv = $members->invite($me->company, $this->user(), $data['phone'], $data['role']);

        return response()->json(['data' => $this->present->invitation($inv, $this->user()->preferredLocale())], 201);
    }

    public function updateMember(Request $request, string $member, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $data = $request->validate(['role' => ['required', 'in:'.implode(',', CompanyMember::ROLES)]]);
        $me = $this->access->admin($this->user());
        $m = $members->changeRole($me->company, $this->user(), $member, $data['role']);

        return response()->json(['data' => $this->present->member($m->load('user'), $this->user())]);
    }

    public function removeMember(string $member, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $me = $this->access->admin($this->user());
        $members->remove($me->company, $this->user(), $member);

        return response()->json(['data' => ['removed' => true]]);
    }

    /** A member leaves the company (the owner cannot: they stay its first admin). */
    public function leave(CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $me = $this->access->membership($this->user()) ?? throw DomainException::make('not_company_member', 403);
        $members->remove($me->company, $this->user(), $me->id);

        return response()->json(['data' => ['left' => true]]);
    }

    public function revokeInvitation(string $invitation, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $me = $this->access->admin($this->user());
        $members->revoke($me->company, $this->user(), $invitation);

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function acceptInvitation(string $invitation, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $m = $members->accept($this->user(), $invitation);
        $m->load('company');

        return response()->json(['data' => $this->present->company($m->company, $m, $this->user()->preferredLocale())]);
    }

    public function declineInvitation(string $invitation, CompanyMemberService $members): JsonResponse
    {
        $this->settings->assertEnabled();
        $members->decline($this->user(), $invitation);

        return response()->json(['data' => ['declined' => true]]);
    }

    /** The account (company admins): balance, overdue, credit, open orders and how to pay. */
    public function account(): JsonResponse
    {
        $this->settings->assertEnabled();
        $me = $this->access->admin($this->user());

        return response()->json(['data' => $this->present->account($me->company, $this->user()->preferredLocale())]);
    }

    public function statement(Request $request, CompanyStatement $statements): JsonResponse
    {
        $this->settings->assertEnabled();
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $me = $this->access->admin($this->user());
        $locale = $this->user()->preferredLocale();

        return response()->json(['data' => $statements->toArray($statements->build($me->company, CompanyStatement::month($request->query('month'))), $locale)]);
    }

    public function statementPdf(Request $request, CompanyStatement $statements): Response
    {
        $this->settings->assertEnabled();
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'lang' => ['nullable', 'in:en,ar']]);
        $me = $this->access->admin($this->user());
        $month = CompanyStatement::month($request->query('month'));
        $locale = (string) ($request->query('lang') ?: $this->user()->preferredLocale());

        return $statements->pdf($me->company, $month, $locale)->download(CompanyStatement::filename($me->company, $month->format('Y-m')));
    }

    /**
     * Company prices for products on screen (the store and app show them with the normal price struck through). Only for members of an active
     * company; the checkout works them out again on its own.
     */
    public function prices(Request $request, CompanyPricing $pricing, PriceResolver $prices): JsonResponse
    {
        $this->settings->assertEnabled();
        $data = $request->validate(['variant_ids' => ['required', 'array', 'min:1', 'max:100'], 'variant_ids.*' => ['uuid'], 'branch_id' => ['nullable', 'uuid']]);
        $me = $this->access->member($this->user());
        $locale = $this->user()->preferredLocale();
        $variants = ProductVariant::with('product')->whereIn('id', array_unique($data['variant_ids']))->get();
        $pricing->prime($me->company, $variants);
        $out = [];
        foreach ($variants as $v) {
            $normal = $prices->price($v, $data['branch_id'] ?? null);
            $company = $pricing->price($me->company, $v, $normal);
            if ($company !== null) {
                $out[] = ['variant_id' => $v->id, 'product_id' => $v->product_id, 'regular' => $this->present->money($company->regular, $locale),
                    'company' => $this->present->money($company->final(), $locale),
                    'percent_off' => $company->regular->isPositive() ? (int) floor(($company->regular->minor - $company->final()->minor) * 100 / $company->regular->minor) : 0];
            }
        }

        return response()->json(['data' => ['company' => ['id' => $me->company->id, 'name' => $me->company->name($locale)], 'prices' => $out]]);
    }
}
