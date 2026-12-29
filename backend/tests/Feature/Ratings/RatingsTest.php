<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Marketing\Models\Review;
use App\Domain\Marketing\Services\ReviewService;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Orders\Models\Order;
use App\Domain\Ratings\Models\OrderRating;
use App\Domain\Ratings\Models\RatingPrompt;
use App\Domain\Ratings\Services\RatingPrompter;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Ratings\RatingIndex;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/** A delivery walked to the door and handed over; the session is left as the customer. */
function ratedOrderFixture(?object $x = null): object
{
    $x ??= deliveryAt('out_for_delivery');
    actingAsStaff($x->driver);
    $order = Order::find($x->orderId);
    test()->post("/api/v1/admin/deliveries/{$x->delivery->id}/deliver", ['proof' => UploadedFile::fake()->image('door.jpg'), 'recipient_name' => 'Noor',
        'cod' => ['tender' => 'cash', 'amount' => (string) $order->grand_total]], ['Accept' => 'application/json'])->assertOk();
    actingAsCustomer($x->customer);

    return $x;
}

it('asks for a rating only once the order arrived, and only its own customer can give it', function () {
    $x = deliveryAt('out_for_delivery');
    actingAsCustomer($x->customer);
    $this->getJson("/api/v1/orders/{$x->orderId}/rating")->assertOk()->assertJsonPath('data.state', 'waiting')->assertJsonPath('data.driver', null);
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 5])->assertStatus(422)->assertJsonPath('code', 'rating_waiting');

    ratedOrderFixture($x);
    $card = $this->getJson("/api/v1/orders/{$x->orderId}")->assertOk()->json('data.rating');
    expect($card['state'])->toBe('open')->and($card['type'])->toBe('delivery')->and($card['driver']['first_name'])->toBe(explode(' ', $x->driver->name)[0])
        ->and(collect($card['tags']['order'])->pluck('key'))->toContain('well_packed')->and($card['products'])->toHaveCount(1);

    actingAsCustomer(); // someone else
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 5])->assertNotFound();
    expect(OrderRating::count())->toBe(0);
});

it('takes one rating per order, with the driver and the chosen words, and escapes nothing into markup', function () {
    $x = ratedOrderFixture();
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 5, 'tags' => ['on_time', 'well_packed', 'not_a_tag'], 'comment' => '<b>Lovely</b> service',
        'driver_rating' => 4, 'driver_tags' => ['friendly']])->assertStatus(422); // an unknown tag is refused
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 5, 'tags' => ['on_time', 'well_packed'], 'comment' => '<b>Lovely</b> service',
        'driver_rating' => 4, 'driver_tags' => ['friendly']])->assertCreated()->assertJsonPath('data.state', 'rated')->assertJsonPath('data.given.driver_rating', 4);
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 1])->assertStatus(409)->assertJsonPath('code', 'rating_rated');

    $r = OrderRating::sole();
    expect($r->comment)->toBe('Lovely service')->and($r->driver_id)->toBe($x->driver->id)->and($r->branch_id)->toBe($x->w->a->id)
        ->and($r->needs_attention)->toBeFalse()->and($r->follow_up_status)->toBeNull();
});

it('opens a follow-up for the branch after a low rating, which the branch closes after calling the customer', function () {
    $x = ratedOrderFixture();
    $manager = staffWithRole('branch_manager', $x->w->a);
    actingAsCustomer($x->customer);
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 4, 'driver_rating' => 2, 'driver_tags' => ['late'], 'comment' => '<script>x</script>Late'])->assertCreated();
    $r = OrderRating::sole();
    expect($r->needs_attention)->toBeTrue()->and($r->follow_up_status)->toBe(OrderRating::OPEN)->and($r->apology_sent_at)->toBeNull()
        ->and(Notification::where('user_id', $manager->id)->where('event', 'staff.rating_low')->exists())->toBeTrue();

    $page = Livewire::actingAs($manager)->test(RatingIndex::class, ['tab' => 'follow_up'])->assertOk()->assertSee('Needs attention')->assertDontSeeHtml('<script>x</script>');
    // "Send apology" from the follow-up: once, and a second press says plainly that nothing more was sent.
    $page->call('apologize', $r->id)->assertDispatched('toast', message: __('ratings.admin.apology_sent'), type: 'success');
    $page->call('apologize', $r->id)->assertDispatched('toast', message: __('ratings.admin.apology_not_sent'), type: 'error');
    expect($r->fresh()->apology_sent_at)->not->toBeNull()
        ->and(Notification::where('user_id', $x->customer->id)->where('event', 'rating.apology')->count())->toBe(1);
    $page->call('askResolve', $r->id)->set('note', 'x')->call('resolve')->assertHasErrors('note');
    $page->set('note', 'Called and apologised, a voucher was sent.')->call('resolve')->assertHasNoErrors();
    expect($r->fresh()->follow_up_status)->toBe(OrderRating::RESOLVED)->and($r->fresh()->resolved_by)->toBe($manager->id);

    // Another branch's team does not see it.
    Livewire::actingAs(staffWithRole('branch_manager', $x->w->b))->test(RatingIndex::class)->assertOk()->assertDontSee($r->order->number);
});

it('sends the apology right away when the owner switched it on', function () {
    app(Settings::class)->set('ratings.auto_apology', true);
    $x = ratedOrderFixture();
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 1, 'tags' => ['damaged']])->assertCreated();
    expect(OrderRating::sole()->apology_sent_at)->not->toBeNull()
        ->and(Notification::where('user_id', $x->customer->id)->where('event', 'rating.apology')->value('title'))->toContain('We are sorry');
});

it('shows a driver only his own ratings, with the customer\'s first name only', function () {
    $x = ratedOrderFixture();
    $x->customer->update(['name' => 'Noor Al Thani']);
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 5, 'driver_rating' => 5, 'driver_tags' => ['careful'], 'driver_comment' => 'Very kind'])->assertCreated();

    actingAsStaff($x->driver);
    $mine = $this->getJson('/api/v1/admin/dispatch/driver/ratings')->assertOk()->json('data');
    expect($mine['average'])->toBe(5)->and($mine['count'])->toBe(1)->and($mine['recent'][0])->toMatchArray(['rating' => 5, 'comment' => 'Very kind', 'customer' => 'Noor'])
        ->and(json_encode($mine))->not->toContain('Thani')->not->toContain((string) $x->customer->phone);

    actingAsStaff(driverFor($x->w->a));
    expect($this->getJson('/api/v1/admin/dispatch/driver/ratings')->assertOk()->json('data'))->toMatchArray(['average' => null, 'count' => 0, 'recent' => []]);
});

it('asks once after the order arrived and reminds once, never at night', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00', 'Asia/Qatar'));
    $x = ratedOrderFixture();
    $now = CarbonImmutable::parse('2026-12-20 12:00', 'Asia/Qatar');
    $prompter = app(RatingPrompter::class);
    expect($prompter->run($now)['requested'])->toBe(1)->and($prompter->run($now)['requested'])->toBe(0)
        ->and(Notification::where('user_id', $x->customer->id)->where('event', 'rating.request')->count())->toBe(1);

    app(Settings::class)->set('alerts.quiet_start', '22:00');
    app(Settings::class)->set('alerts.quiet_end', '08:00');
    expect($prompter->run($now->addDays(3)->setTime(23, 0))['skipped'] ?? null)->toBe('quiet');
    expect($prompter->run($now->addDays(3))['reminded'])->toBe(1)->and($prompter->run($now->addDays(4))['reminded'])->toBe(0)
        ->and(RatingPrompt::sole()->reminded_at)->not->toBeNull();

    // A rated order is never reminded.
    $this->postJson("/api/v1/orders/{$x->orderId}/rating", ['rating' => 5])->assertCreated();
    expect(Notification::where('user_id', $x->customer->id)->where('event', 'rating.reminder')->count())->toBe(1);
});

it('updates the product average from the approved product reviews left on the rating screen', function () {
    $x = ratedOrderFixture();
    $productId = Order::find($x->orderId)->items()->value('product_id');
    $this->post("/api/v1/products/{$productId}/reviews", ['rating' => 4, 'body' => 'Sturdy and easy to clean'], ['Accept' => 'application/json'])->assertSuccessful();
    $review = Review::where('product_id', $productId)->sole();
    expect($review->is_verified_purchase)->toBeTrue();

    app(ReviewService::class)->moderate($review, staffWithRole('marketing_manager'), 'approved');
    expect(Product::find($productId))->rating_count->toBe(1)->and((float) Product::find($productId)->rating_average)->toBe(4.0);
    expect($this->getJson("/api/v1/orders/{$x->orderId}/rating")->json('data.products.0'))->toMatchArray(['reviewed' => true]);
});
