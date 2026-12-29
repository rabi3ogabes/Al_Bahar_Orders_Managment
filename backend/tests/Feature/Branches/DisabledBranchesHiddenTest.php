<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Identity\Models\User;
use App\Domain\Marketing\Models\Promotion;
use App\Domain\Notifications\Models\MarketingCampaign;
use App\Domain\Operations\Services\LiveBoard;
use App\Domain\Reports\Services\ReportService;
use App\Livewire\Admin\Branches\BranchIndex;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Finance\CashIndex;
use App\Livewire\Admin\Inventory\PurchaseOrderIndex;
use App\Livewire\Admin\Marketing\CampaignIndex;
use App\Livewire\Admin\Marketing\PromotionIndex;
use App\Livewire\Admin\Organization\EmployeeEditor;
use App\Livewire\Admin\Organization\EmployeeIndex;
use App\Livewire\Admin\Sales\OrderIndex;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/../Commerce/CashShiftSupport.php';

/*
 * The owner's rule: "we have only one branch active now, so don't show in any page the branch who is disabled".
 *  - lists of branches to look at or pick show the active ones;
 *  - a disabled branch the record being edited is linked to stays in its picker, marked "(disabled)";
 *  - a disabled branch that still holds work (cash to hand in or bank, an open shift, open orders) stays where that work is done, marked "Disabled branch";
 *  - totals keep counting what happened there; the branches page can show the disabled ones again.
 * Pearl (PRL) is disabled and sorts first, so a list that forgot the rule would show it at the top.
 */

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo(qatar('2026-11-19 12:00'));
    $this->off = opsBranch(attributes: ['code' => 'PRL', 'name_en' => 'Pearl Closed Branch', 'name_ar' => 'فرع اللؤلؤة المغلق', 'sort_order' => 0]);
    $this->on = opsBranch(attributes: ['code' => 'MRK', 'name_en' => 'Markhiya Branch', 'name_ar' => 'فرع المرخية', 'sort_order' => 1]);
    $this->on2 = opsBranch(attributes: ['code' => 'WAK', 'name_en' => 'Wakra Branch', 'name_ar' => 'فرع الوكرة', 'sort_order' => 2]);
    $this->off->update(['status' => 'inactive']);
    $this->admin = User::factory()->superAdmin()->create();
});

/** The branch codes of a list of branches (models or the plain arrays of the boards), in the order shown. */
function codesOf(iterable $branches): array
{
    return collect($branches)->map(fn ($b) => is_array($b) ? $b['code'] : $b->code)->values()->all();
}

// ── The model ───────────────────────────────────────────────────────────────────────────────────────────────────────

it('lists the active branches, plus the disabled ones it is asked to keep, and labels a kept one', function () {
    expect(Branch::listed()->orderBy('sort_order')->pluck('code')->all())->toBe(['MRK', 'WAK'])
        ->and(Branch::listed([$this->off->id, null, ''])->orderBy('sort_order')->pluck('code')->all())->toBe(['PRL', 'MRK', 'WAK'])
        ->and(Branch::disabled()->pluck('code')->all())->toBe(['PRL']);

    $off = Branch::find($this->off->id);
    expect($off->isDisabled())->toBeTrue()->and($off->disabledTag())->toBe(' (disabled)')->and(Branch::find($this->on->id)->disabledTag())->toBe('');
    // A query that did not read the status never marks a branch disabled by mistake.
    expect(Branch::query()->whereKey($this->off->id)->first(['id', 'code'])->isDisabled())->toBeFalse();
    app()->setLocale('ar');
    expect($off->disabledTag())->toBe(' (معطّل)');
});

// ── The cash page ───────────────────────────────────────────────────────────────────────────────────────────────────

it('leaves a disabled branch off the cash page: no shift card, not in the branch filter', function () {
    Livewire::actingAs(opsStaff('accountant'))->test(CashIndex::class)
        ->assertViewHas('shiftBranches', fn ($b) => codesOf($b) === ['MRK', 'WAK'])
        ->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK'])
        ->assertSeeHtml('data-shift-branch="MRK"')->assertDontSeeHtml('data-shift-branch="PRL"')->assertDontSee('Pearl Closed Branch')
        ->assertDontSeeHtml('data-branch-disabled');
});

it('keeps a disabled branch on the cash page while a driver still holds its cash, marked "Disabled branch"', function () {
    $driver = opsStaff('delivery_employee', $this->off);
    $c = csCollect($this->off, $driver, '120.00');

    Livewire::actingAs(opsStaff('accountant'))->test(CashIndex::class)
        ->assertViewHas('shiftBranches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK'])
        ->assertViewHas('branches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK'])
        ->assertSeeHtml('data-shift-branch="PRL"')->assertSeeHtml('data-shift-disabled')->assertSeeHtml('data-branch-disabled')->assertSee('Disabled branch');
    app()->setLocale('ar');
    Livewire::actingAs(opsStaff('accountant'))->test(CashIndex::class)->assertSee('فرع معطّل');

    // Handed in but not banked yet: still there. Banked: gone.
    $handover = csHandIn($this->admin, $driver, $this->off, '120.00');
    expect(DB::table('cash_collections')->where('id', $c['id'])->value('handed_in_at'))->not->toBeNull();
    Livewire::actingAs(opsStaff('accountant'))->test(CashIndex::class)->assertViewHas('shiftBranches', fn ($b) => in_array('PRL', codesOf($b), true));
    DB::table('cash_handovers')->where('id', $handover->id)->update(['deposited_at' => now(), 'deposit_reference' => 'BANK-1', 'deposited_by' => $this->admin->id]);
    Livewire::actingAs(opsStaff('accountant'))->test(CashIndex::class)->assertViewHas('shiftBranches', fn ($b) => codesOf($b) === ['MRK', 'WAK']);
});

it('keeps a disabled branch with an open cash shift on the cash page, so the shift can be closed', function () {
    csOpen(opsStaff('branch_manager', $this->off), $this->off, 5);

    Livewire::actingAs(opsStaff('accountant'))->test(CashIndex::class)
        ->assertViewHas('shiftBranches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK'])
        ->assertSeeHtml('data-shift-state="open"')->assertSeeHtml('data-shift-disabled');
});

// ── The shared table filter and the pickers for new records ─────────────────────────────────────────────────────────

it('offers only active branches in the shared branch filter, keeping a disabled one an old link already picked', function () {
    $this->actingAs($this->admin);
    Livewire::test(EmployeeIndex::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK']);
    Livewire::withQueryParams(['branch' => $this->off->id])->test(EmployeeIndex::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK']);
});

it('keeps a disabled branch in the order filter while it has open orders, never in a picker for something new', function () {
    $this->actingAs($this->admin);
    Livewire::test(OrderIndex::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK']);

    opsOrder($this->off, [], ['status' => 'delivered'], opsAgo(90));   // finished: nothing to do there
    Livewire::test(OrderIndex::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK']);

    opsOrder($this->off, [], ['status' => 'pending'], opsAgo(10));     // still open: it stays where it is handled
    Livewire::test(OrderIndex::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK']);
    Livewire::test(PurchaseOrderIndex::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK']);
});

// ── The dashboard ───────────────────────────────────────────────────────────────────────────────────────────────────

it('leaves a disabled branch out of the dashboard branch switcher, while its sales still count', function () {
    $this->actingAs($this->admin);
    Livewire::test(Dashboard::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK'])->assertDontSee('Pearl Closed Branch');
    // An old link to it still opens it, named, rather than silently showing every branch.
    Livewire::withQueryParams(['branch' => $this->off->id])->test(Dashboard::class)->assertViewHas('branches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK']);
});

// ── The live board and the staff app ────────────────────────────────────────────────────────────────────────────────

it('shows a disabled branch on the live board only while it has open orders, with its chip marked', function () {
    $board = app(LiveBoard::class);
    expect(codesOf($board->for($this->admin)->branches))->toBe(['MRK', 'WAK']);

    opsOrder($this->off, [], ['status' => 'delivered'], opsAgo(90));
    expect(codesOf($board->for($this->admin)->branches))->toBe(['MRK', 'WAK']);

    $open = opsOrder($this->off, [], ['status' => 'pending'], opsAgo(10));
    $b = $board->for($this->admin);
    expect(codesOf($b->branches))->toBe(['PRL', 'MRK', 'WAK'])
        ->and($b->branches[0])->toBe(['id' => $this->off->id, 'code' => 'PRL', 'name' => 'Pearl Closed Branch', 'disabled' => true])
        ->and($b->branches[1])->not->toHaveKey('disabled')
        ->and(collect($b->lanes['new']['cards'])->pluck('number')->all())->toContain($open['number']);

    $this->withoutVite()->actingAs($this->admin)->get(route('admin.operations.board'))->assertOk()->assertSee('Disabled branch');
});

it('gives the staff app the active branches, starts on an active one, and adds a disabled one with open orders, flagged', function () {
    actingAsStaff($this->admin);
    $this->getJson('/api/v1/admin/dispatch/overview')->assertOk()
        ->assertJsonPath('data.branch.id', $this->on->id)   // Pearl sorts first, but it is switched off
        ->assertJsonPath('data.branches', [['id' => $this->on->id, 'name' => 'Markhiya Branch'], ['id' => $this->on2->id, 'name' => 'Wakra Branch']]);

    opsOrder($this->off, [], ['status' => 'pending'], opsAgo(10));
    $this->getJson('/api/v1/admin/dispatch/overview')->assertOk()
        ->assertJsonPath('data.branch.id', $this->on->id)
        ->assertJsonPath('data.branches.0', ['id' => $this->off->id, 'name' => 'Pearl Closed Branch', 'disabled' => true])
        ->assertJsonCount(3, 'data.branches');
    $this->getJson('/api/v1/admin/dispatch/overview?branch_id='.$this->off->id)->assertOk()->assertJsonPath('data.branch.disabled', true)->assertJsonPath('data.new', 1);
});

// ── Editing something already linked to a disabled branch ───────────────────────────────────────────────────────────

it('does not offer a disabled branch for a new employee or a new assignment', function () {
    $this->actingAs($this->admin);
    Livewire::test(EmployeeEditor::class)->assertViewHas('newBranches', fn ($b) => codesOf($b) === ['MRK', 'WAK'])->assertDontSee('Pearl Closed Branch');

    $mrkOnly = staffWithRole('sales_employee', $this->on);
    Livewire::test(EmployeeEditor::class, ['employee' => $mrkOnly])->set('tab', 'access')->assertViewHas('assignableBranches', fn ($b) => codesOf($b) === ['MRK', 'WAK'])
        ->assertDontSee('Pearl Closed Branch');
});

it('keeps the disabled branch an employee already works at in the editor, last and marked, and opens on an active one', function () {
    $this->actingAs($this->admin);
    $both = staffWithRole('sales_employee', $this->off, ['name' => 'Huda Both']);
    BranchEmployee::create(['branch_id' => $this->on->id, 'user_id' => $both->id, 'is_active' => true]);

    Livewire::test(EmployeeEditor::class, ['employee' => $both])
        ->assertViewHas('assignableBranches', fn ($b) => codesOf($b) === ['MRK', 'WAK', 'PRL'])
        ->assertViewHas('accessBranches', fn ($b) => codesOf($b) === ['MRK', 'PRL'])
        ->assertSet('branchId', $this->on->id)
        ->set('tab', 'access')->assertSee('Pearl Closed Branch (disabled)')->assertSee('Disabled branch');
    app()->setLocale('ar');
    Livewire::test(EmployeeEditor::class, ['employee' => $both])->set('tab', 'access')->assertSee('فرع اللؤلؤة المغلق (معطّل)')->assertSee('فرع معطّل');
});

it('keeps the disabled branch a promotion already targets in its picker, marked, and does not offer it to a new promotion', function () {
    $this->actingAs(staffWithRole('marketing_manager'));
    Livewire::test(PromotionIndex::class)->call('createPromotion')->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK'])->assertDontSee('Pearl Closed Branch');

    // Made while Pearl was open, then Pearl was switched off.
    $this->off->update(['status' => 'active']);
    Livewire::test(PromotionIndex::class)->call('createPromotion')->set('p.name_en', 'Pearl days')->set('p.name_ar', 'أيام اللؤلؤة')->set('p.type', 'percentage')
        ->set('p.value', '10')->set('p.requires_coupon', false)->set('branchIds', [$this->off->id])->call('savePromotion')->assertHasNoErrors();
    $this->off->update(['status' => 'inactive']);
    $promo = Promotion::firstOrFail();

    Livewire::test(PromotionIndex::class)->call('editPromotion', $promo->id)->assertSet('branchIds', [$this->off->id])
        ->assertViewHas('branches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK'])->assertSee('Pearl Closed Branch (disabled)');
});

it('keeps the disabled branch a draft campaign already targets in its picker, marked, and does not offer it to a new campaign', function () {
    $this->actingAs(staffWithRole('marketing_manager'));
    Livewire::test(CampaignIndex::class)->call('create')->assertViewHas('branches', fn ($b) => codesOf($b) === ['MRK', 'WAK']);

    $c = MarketingCampaign::create(['name' => 'Pearl regulars', 'title_en' => 'Thank you', 'title_ar' => 'شكراً لكم', 'body_en' => 'A gift for you', 'body_ar' => 'هدية لكم',
        'deep_link' => null, 'channels' => ['in_app'], 'status' => 'draft', 'segment' => ['branch_ids' => [$this->off->id]]]);
    Livewire::test(CampaignIndex::class)->call('edit', $c->id)->assertSet('form.branch_ids', [$this->off->id])
        ->assertViewHas('branches', fn ($b) => codesOf($b) === ['PRL', 'MRK', 'WAK'])->assertSee('Pearl Closed Branch (disabled)');
});

// ── The branches page and its API ───────────────────────────────────────────────────────────────────────────────────

it('shows the active branches on the branches page, with a switch to show the disabled ones kept in the address', function () {
    $this->actingAs($this->admin);
    Livewire::test(BranchIndex::class)
        ->assertSee('Markhiya Branch')->assertDontSee('Pearl Closed Branch')->assertSee('Show disabled branches (1)')
        ->toggle('showDisabled')->assertSet('showDisabled', true)->assertSee('Pearl Closed Branch')->assertSee('Hide disabled branches')
        ->toggle('showDisabled')->assertDontSee('Pearl Closed Branch');

    Livewire::withQueryParams(['disabled' => '1'])->test(BranchIndex::class)->assertSet('showDisabled', true)->assertSee('Pearl Closed Branch');

    app()->setLocale('ar');
    Livewire::withQueryParams([])->test(BranchIndex::class)->assertSet('showDisabled', false)->assertSee('عرض الفروع المعطّلة (1)')->assertDontSee('فرع اللؤلؤة المغلق');
});

it('has the admin branches API list the active branches unless asked for the disabled ones', function () {
    actingAsStaff($this->admin);
    expect(collect($this->getJson('/api/v1/admin/branches')->assertOk()->json('data'))->pluck('code')->sort()->values()->all())->toBe(['MRK', 'WAK']);
    expect(collect($this->getJson('/api/v1/admin/branches?status=inactive')->assertOk()->json('data'))->pluck('code')->all())->toBe(['PRL']);
    expect($this->getJson('/api/v1/admin/branches?status=all')->assertOk()->json('data'))->toHaveCount(3);
    $this->getJson('/api/v1/admin/branches?status=closed')->assertStatus(422);
});

// ── Reports ─────────────────────────────────────────────────────────────────────────────────────────────────────────

it('leaves a disabled branch out of a per-branch report while the total keeps counting it, unless it still has cash to hand in', function () {
    $reports = app(ReportService::class);
    $run = fn () => $reports->run($this->admin, 'finance_collections', '2026-11-19', '2026-11-19');
    $offDriver = opsStaff('delivery_employee', $this->off);
    csCollect($this->off, $offDriver, '120.00');
    $onCash = csCollect($this->on, opsStaff('delivery_employee', $this->on), '80.00');
    DB::table('cash_collections')->where('id', $onCash['id'])->update(['handed_in_at' => now()]);

    // Still in the driver's hands at Pearl: its row stays.
    expect(collect($run()['rows'])->pluck('branch')->sort()->values()->all())->toBe(['MRK', 'PRL']);

    $handover = csHandIn($this->admin, $offDriver, $this->off, '120.00');
    DB::table('cash_handovers')->where('id', $handover->id)->update(['deposited_at' => now(), 'deposit_reference' => 'BANK-1', 'deposited_by' => $this->admin->id]); // banked
    $r = $run();
    expect(collect($r['rows'])->pluck('branch')->all())->toBe(['MRK'])->and($r['summary']['collected'])->toBe('200.00');
    // Asked for Pearl by name (an old link): its rows are shown.
    expect(collect($reports->run($this->admin, 'finance_collections', '2026-11-19', '2026-11-19', $this->off->id)['rows'])->pluck('branch')->all())->toBe(['PRL']);
});
