<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Branches\Services\BranchEmployeeService;
use App\Domain\Branches\Services\EmployeeService;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Livewire\Admin\Organization\EmployeeEditor;
use App\Livewire\Admin\Organization\EmployeeIndex;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

/**
 * A driver set up with the branch's "delivery driver" tick-box but without delivery access there: the employee editor says so and gives the access
 * in one click (the checklist's delivery features, or the "Delivery Employee" role, whichever way this person's access is kept), the assignment
 * form warns before saving, and the employees list marks him.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    [$this->wb, $this->prl] = Branch::factory()->count(2)->create();
    $this->admin = User::factory()->superAdmin()->create();
    $this->manager = staffWithRole('branch_manager', $this->wb);
});

/** Like "QA Test Driver": a feature checklist without the delivery features, then the driver tick-box. */
function checklistDriver(Branch $branch, array $features = ['orders_view']): User
{
    $u = app(BranchEmployeeService::class)->create(test()->admin, $branch, [
        'name' => 'QA Test Driver', 'email' => 'qa'.random_int(1000, 99999).'@albahar.qa', 'phone' => null, 'locale' => 'ar', 'job_title' => 'Driver',
        'password' => 'Str0ngPassword!',
    ], $features);
    BranchEmployee::where('user_id', $u->id)->where('branch_id', $branch->id)->update(['is_delivery_driver' => true]);
    app(AccessControl::class)->forget($u);

    return $u->fresh();
}

/** A driver whose access is shared roles (here a sales employee), tick-box on. */
function roleDriver(Branch $branch): User
{
    $u = User::factory()->staff()->create(['name' => 'Role Driver']);
    app(EmployeeService::class)->assignToBranch(test()->admin, $u, $branch, ['sales_employee'], 'Van driver', true);

    return $u->fresh();
}

it('warns about a checklist driver without delivery access and turns it on in one click, keeping his other features', function () {
    $driver = checklistDriver($this->wb);
    $acl = app(AccessControl::class);
    expect($acl->allows($driver, 'deliveries.edit', $this->wb->id))->toBeFalse();
    $this->actingAs($this->manager);

    Livewire::test(EmployeeEditor::class, ['employee' => $driver, 'tab' => 'access'])
        ->assertSee('This driver has no delivery access at this branch')
        ->assertSee('Missing: "See deliveries and drivers", "Create and update deliveries", "Collect cash from customers".')
        ->assertSee('he cannot hand over cash-on-delivery orders')
        ->assertSee('Turn on delivery access')
        ->assertDontSee('Give &quot;Delivery Employee&quot;', false)
        ->call('grantDriverAccess', $this->wb->id)
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success', message: 'Delivery access turned on for this driver.')
        ->assertDontSee('This driver has no delivery access at this branch');

    $acl->forget($driver);
    expect(app(BranchEmployeeService::class)->featuresOf($driver, $this->wb->id))->toContain('orders_view', 'deliveries_view', 'deliveries_manage', 'cash_collect')
        ->and($acl->allows($driver, 'deliveries.edit', $this->wb->id))->toBeTrue()
        ->and($acl->allows($driver, 'payments.create', $this->wb->id))->toBeTrue()
        ->and($acl->allows($driver, 'deliveries.edit', $this->prl->id))->toBeFalse();
    expect(Role::where('personal_user_id', $driver->id)->count())->toBe(1); // still his checklist, not a ready-made role
    expect(AuditLog::where('action', 'employee.access_changed')->where('auditable_id', $driver->id)->where('actor_id', $this->manager->id)->exists())->toBeTrue();
});

it('gives a role-based driver the "Delivery Employee" role in one click, keeping his roles, job title and the tick-box', function () {
    $driver = roleDriver($this->wb);
    $this->actingAs($this->manager);

    Livewire::test(EmployeeEditor::class, ['employee' => $driver, 'tab' => 'access'])
        ->assertSee('This driver has no delivery access at this branch')
        ->assertSee('Give &quot;Delivery Employee&quot;', false)
        ->assertDontSee('Turn on delivery access')
        ->call('grantDriverAccess', $this->wb->id)
        ->assertDispatched('toast', type: 'success', message: 'Delivery access turned on for this driver.')
        ->assertDontSee('This driver has no delivery access at this branch');

    $roles = $driver->roleAssignments()->where('branch_id', $this->wb->id)->with('role')->get()->pluck('role.key')->all();
    expect($roles)->toEqualCanonicalizing(['sales_employee', 'delivery_employee']);
    $a = BranchEmployee::where('user_id', $driver->id)->where('branch_id', $this->wb->id)->first();
    expect($a->is_delivery_driver)->toBeTrue()->and($a->job_title)->toBe('Van driver');
    expect(app(AccessControl::class)->allows($driver->fresh(), 'payments.create', $this->wb->id))->toBeTrue();
});

it('shows the same warning in Arabic', function () {
    $driver = checklistDriver($this->wb);
    $this->manager->update(['locale' => 'ar']);
    app()->setLocale('ar');
    $this->actingAs($this->manager);

    Livewire::test(EmployeeEditor::class, ['employee' => $driver, 'tab' => 'access'])
        ->assertSee('هذا السائق لا يملك صلاحيات التوصيل في هذا الفرع')
        ->assertSee('الناقص: «عرض التوصيل والسائقين»، «إنشاء التوصيل وتحديثه»', false)
        ->assertSee('تفعيل صلاحيات التوصيل');
});

it('says so, without a button, when the person editing cannot give these permissions, and the service refuses a forced call', function () {
    $driver = checklistDriver($this->wb);
    $custom = Role::create(['key' => 'staff_adder', 'name_en' => 'Staff adder', 'name_ar' => 'مضيف موظفين', 'scope' => 'branch']);
    $custom->permissions()->sync(Permission::whereIn('key', ['employees.view', 'employees.assign', 'orders.view'])->pluck('id'));
    $adder = staffWithRole('staff_adder', $this->wb);
    $this->actingAs($adder);

    Livewire::test(EmployeeEditor::class, ['employee' => $driver, 'tab' => 'access'])
        ->assertSee('This driver has no delivery access at this branch')
        ->assertSee('You do not hold these permissions at this branch')
        ->assertDontSee('Turn on delivery access')
        ->call('grantDriverAccess', $this->wb->id)
        ->assertDispatched('toast', type: 'error');

    expect(app(AccessControl::class)->allows($driver, 'deliveries.edit', $this->wb->id))->toBeFalse();
});

it('shows no warning for a driver who has delivery access, for someone who is not a driver, or on a switched-off assignment', function () {
    $full = driverFor($this->wb);
    $notDriver = checklistDriver($this->prl);
    BranchEmployee::where('user_id', $notDriver->id)->update(['is_delivery_driver' => false]);
    $off = checklistDriver($this->wb);
    BranchEmployee::where('user_id', $off->id)->update(['is_active' => false]);
    $this->actingAs($this->admin);

    foreach ([$full, $notDriver, $off] as $u) {
        Livewire::test(EmployeeEditor::class, ['employee' => $u, 'tab' => 'access'])->assertDontSee('This driver has no delivery access at this branch');
    }
});

it('warns in the assignment form when the driver tick-box is on and the ticked roles give no delivery access, with a one-click tick', function () {
    $u = User::factory()->staff()->create();
    $this->actingAs($this->manager);

    Livewire::test(EmployeeEditor::class, ['employee' => $u, 'tab' => 'access'])
        ->set('assign.branch_id', $this->wb->id)
        ->set('assign.roles', ['sales_employee'])
        ->assertDontSee('A driver needs &quot;Delivery Employee&quot; at this branch', false)
        ->set('assign.is_delivery_driver', true)
        ->assertSee('A driver needs &quot;Delivery Employee&quot; at this branch', false)
        ->call('tickDriverRole')
        ->assertSet('assign.roles', ['sales_employee', 'delivery_employee'])
        ->assertDontSee('A driver needs &quot;Delivery Employee&quot; at this branch', false)
        ->call('saveAssignment')
        ->assertDispatched('toast', type: 'success');

    expect(app(AccessControl::class)->allows($u->fresh(), 'deliveries.edit', $this->wb->id))->toBeTrue();
});

it('tells a checklist employee\'s editor to use the one-click button after saving, since roles cannot be added to a checklist', function () {
    $u = checklistDriver($this->wb);
    BranchEmployee::where('user_id', $u->id)->update(['is_delivery_driver' => false]);
    $this->actingAs($this->manager);

    Livewire::test(EmployeeEditor::class, ['employee' => $u, 'tab' => 'access'])
        ->call('editAssignment', $this->wb->id)
        ->set('assign.is_delivery_driver', true)
        ->assertSee('His access here is a feature checklist without delivery access.')
        ->call('saveAssignment')
        ->assertSee('Turn on delivery access');
});

it('marks a driver without delivery access in the employees list, and not a driver who has it', function () {
    $missing = checklistDriver($this->wb);
    $fine = driverFor($this->wb);
    $this->actingAs($this->admin);

    $html = Livewire::test(EmployeeIndex::class)->html();

    $rowOf = fn (User $u) => substr($html, strpos($html, e($u->name)), 4000);
    expect(substr_count($html, 'data-driver-gap'))->toBe(1)
        ->and($rowOf($missing))->toContain('data-driver-gap')->toContain('Driver without delivery access')
        ->and($rowOf($fine))->not->toContain('data-driver-gap');
});
