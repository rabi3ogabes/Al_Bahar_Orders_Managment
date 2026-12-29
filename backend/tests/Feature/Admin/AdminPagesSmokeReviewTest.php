<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Orders\Models\Order;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

/**
 * Every admin page opens for a super admin, in English and in Arabic, with real records behind it (an order out for delivery), and never
 * shows a raw translation key such as "sales_admin.reason_x" in place of words.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->world = deliveryAt('out_for_delivery');
    $this->admin = User::factory()->superAdmin()->create();
});

function rawKeysIn(string $html): array
{
    $files = collect(glob(lang_path('en/*.php')))->map(fn ($f) => basename($f, '.php'))->implode('|');
    $key = '(('.$files.')\.[a-z0-9_]+(?:\.[a-z0-9_]+)*)';
    // A translation key shown as words: the whole text of an element, or the whole of a label-like attribute.
    preg_match_all('/>\s*'.$key.'\s*</', $html, $text);
    preg_match_all('/\b(?:placeholder|aria-label|title|alt)="\s*'.$key.'\s*"/', $html, $attrs);

    return collect([...$text[1], ...$attrs[1]])->unique()->reject(fn (string $k) => Lang::has($k) || Route::has($k))->values()->all();
}

it('opens every admin page without errors or raw keys, in both languages', function (string $locale) {
    $this->actingAs($this->admin)->withSession(['locale' => $locale]);
    $order = Order::findOrFail($this->world->orderId);
    $params = [
        'admin.orders.show' => ['order' => $order->id],
        'admin.customers.show' => ['customer' => $this->world->customer->id],
        'admin.products.edit' => ['product' => Product::query()->value('id')],
        'admin.branches.edit' => ['branch' => Branch::query()->value('id')],
        'admin.employees.edit' => ['employee' => $this->world->mgr->id],
        'admin.roles.edit' => ['role' => Role::query()->where('key', 'branch_manager')->value('id')],
    ];
    // Signed-out pages (sign-in, forgot password) send a signed-in admin away; their own tests open them.
    $skip = ['admin.login', 'admin.password.request', 'admin.two-factor.challenge', 'admin.locale', 'admin.search', 'admin.driver', 'admin.daily-close.print',
        'admin.print.note.batch', 'admin.print.picking.batch', 'admin.products.labels'];
    $failures = [];
    foreach (Route::getRoutes() as $route) {
        $name = $route->getName();
        if (! $name || ! str_starts_with($name, 'admin.') || ! in_array('GET', $route->methods(), true) || in_array($name, $skip, true)) {
            continue;
        }
        if ($route->parameterNames() !== [] && ! isset($params[$name])) {
            continue;
        }
        $response = $this->get(route($name, $params[$name] ?? []));
        if ($response->status() !== 200) {
            $failures[] = "$name: HTTP {$response->status()}";

            continue;
        }
        if ($keys = rawKeysIn((string) $response->getContent())) {
            $failures[] = "$name: raw keys ".implode(', ', $keys);
        }
    }

    expect($failures)->toBe([]);
})->with(['en', 'ar']);
