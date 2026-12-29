<?php

use App\Domain\Companies\Models\CompanyInvitation;
use App\Domain\Companies\Models\CompanyMember;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Settings\Services\Settings;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/CompanySupport.php';

beforeEach(function () {
    $this->w = commerceWorld();
    companiesOn();
    $this->company = companyFor($this->w->customer);
    $this->colleague = User::factory()->create(['phone' => '+97455777888']);
});

it('lets the company admin invite a colleague by phone, who joins as a buyer', function () {
    $inv = $this->postJson('/api/v1/me/company/members', ['phone' => '5577 7888', 'role' => 'buyer'])->assertCreated()->json('data');
    expect($inv['phone'])->not->toContain('777888')->and(CompanyInvitation::firstOrFail()->phone)->toBe('+97455777888')
        ->and(Notification::where('user_id', $this->colleague->id)->where('event', 'company.invited')->exists())->toBeTrue();

    Sanctum::actingAs($this->colleague, ['customer']);
    $this->getJson('/api/v1/me/company')->assertOk()->assertJsonPath('data.company', null)
        ->assertJsonPath('data.invitations.0.company.name', 'Pearl Facilities WLL')->assertJsonPath('data.invitations.0.role', 'buyer');
    $this->postJson('/api/v1/me/company/invitations/'.$inv['id'].'/accept')->assertOk()->assertJsonPath('data.role', 'buyer')
        ->assertJsonPath('data.can_manage_members', false);
    expect(CompanyMember::where('user_id', $this->colleague->id)->whereNull('removed_at')->value('company_id'))->toBe($this->company->id)
        ->and(Notification::where('user_id', $this->w->customer->id)->where('event', 'company.member_joined')->exists())->toBeTrue();

    // A buyer sees the members but cannot manage them or see the account.
    $this->getJson('/api/v1/me/company/members')->assertOk()->assertJsonCount(2, 'data.members')->assertJsonPath('data.invitations', []);
    $this->postJson('/api/v1/me/company/members', ['phone' => '55000111', 'role' => 'buyer'])->assertStatus(403)->assertJsonPath('code', 'company_admin_only');
    $this->getJson('/api/v1/me/company/account')->assertStatus(403)->assertJsonPath('code', 'company_admin_only');
});

it('keeps a person in at most one company', function () {
    $other = User::factory()->create(['phone' => '+97455999000']);
    companyFor($other, ['cr_number' => 'CR-OTHER']);
    $this->postJson('/api/v1/me/company/members', ['phone' => '55999000', 'role' => 'buyer'])->assertStatus(409)->assertJsonPath('code', 'invitee_already_in_company');

    // Invited by two companies: joining one closes the other's invitation.
    $inv = $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'admin'])->assertCreated()->json('data');
    Sanctum::actingAs($other, ['customer']);
    $second = $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'buyer'])->assertCreated()->json('data');
    Sanctum::actingAs($this->colleague, ['customer']);
    $this->postJson('/api/v1/me/company/invitations/'.$inv['id'].'/accept')->assertOk();
    $this->postJson('/api/v1/me/company/invitations/'.$second['id'].'/accept')->assertStatus(404)->assertJsonPath('code', 'invitation_not_found');
    expect(CompanyMember::where('user_id', $this->colleague->id)->whereNull('removed_at')->count())->toBe(1);
});

it('never lets someone accept an invitation sent to another phone', function () {
    $inv = $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'admin'])->assertCreated()->json('data');
    Sanctum::actingAs(User::factory()->create(['phone' => '+97455111222']), ['customer']);
    $this->postJson('/api/v1/me/company/invitations/'.$inv['id'].'/accept')->assertStatus(404)->assertJsonPath('code', 'invitation_not_found');
    expect(CompanyMember::count())->toBe(1);
});

it('changes roles and removes members, but never the owner', function () {
    $member = CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $this->colleague->id, 'role' => 'buyer']);
    $owner = CompanyMember::where('user_id', $this->w->customer->id)->firstOrFail();
    $this->patchJson('/api/v1/me/company/members/'.$member->id, ['role' => 'admin'])->assertOk()->assertJsonPath('data.role', 'admin');
    $this->patchJson('/api/v1/me/company/members/'.$owner->id, ['role' => 'buyer'])->assertStatus(409)->assertJsonPath('code', 'cannot_change_owner');
    $this->deleteJson('/api/v1/me/company/members/'.$owner->id)->assertStatus(409)->assertJsonPath('code', 'cannot_remove_owner');
    $this->deleteJson('/api/v1/me/company/members/'.$member->id)->assertOk();
    expect($member->fresh()->removed_at)->not->toBeNull();
    // Removed: they may join another company later.
    $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'buyer'])->assertCreated();
});

it('lets a member leave, but not the owner', function () {
    CompanyMember::create(['company_id' => $this->company->id, 'user_id' => $this->colleague->id, 'role' => 'buyer']);
    $this->postJson('/api/v1/me/company/leave')->assertStatus(409)->assertJsonPath('code', 'cannot_remove_owner');
    Sanctum::actingAs($this->colleague, ['customer']);
    $this->postJson('/api/v1/me/company/leave')->assertOk();
    $this->getJson('/api/v1/me/company')->assertJsonPath('data.company', null);
});

it('caps the members of a company, invitations included', function () {
    app(Settings::class)->set('b2b.max_members', 3);
    $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'buyer'])->assertCreated();
    $this->postJson('/api/v1/me/company/members', ['phone' => '55777889', 'role' => 'buyer'])->assertCreated();
    $this->postJson('/api/v1/me/company/members', ['phone' => '55777890', 'role' => 'buyer'])->assertStatus(409)->assertJsonPath('code', 'member_limit_reached');
    $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'buyer'])->assertStatus(409);
});

it('revokes an invitation that was not answered', function () {
    $inv = $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'buyer'])->assertCreated()->json('data');
    $this->deleteJson('/api/v1/me/company/invitations/'.$inv['id'])->assertOk();
    Sanctum::actingAs($this->colleague, ['customer']);
    $this->getJson('/api/v1/me/company')->assertJsonPath('data.invitations', []);
    $this->postJson('/api/v1/me/company/invitations/'.$inv['id'].'/accept')->assertStatus(404);
});

it('rate limits invitations', function () {
    for ($i = 0; $i < 30; $i++) {
        $this->postJson('/api/v1/me/company/members', ['phone' => 'bad', 'role' => 'buyer'])->assertStatus(422);
    }
    $this->postJson('/api/v1/me/company/members', ['phone' => '55777888', 'role' => 'buyer'])->assertStatus(429);
});
