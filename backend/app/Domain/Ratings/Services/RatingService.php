<?php

namespace App\Domain\Ratings\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Catalog\Services\StockAlertSettings;
use App\Domain\Fulfillment\Enums\DeliveryStatus;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Operations\Services\StaffAlerts;
use App\Domain\Orders\Enums\FulfillmentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Domain\Ratings\Models\OrderRating;
use App\Domain\Ratings\Support\RatingSettings;
use App\Support\DomainException;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ratings after delivery (docs/api/RATINGS.md): who may rate which order and when, the rating itself, the follow-up a low rating opens for the
 * branch, and the apology. Only the order's customer rates, only once the order was delivered or collected, once per order, within the window.
 */
final class RatingService
{
    public const STAFF_EVENT = 'staff.rating_low';

    public const OFF = 'off';

    public const WAITING = 'waiting';

    public const OPEN = 'open';

    public const RATED = 'rated';

    public const CLOSED = 'closed';

    public function __construct(private readonly RatingSettings $settings, private readonly AuditLogger $audit) {}

    /**
     * When and how the order reached the customer: the last delivered or collected part of it, and for a delivery the driver who handed it over.
     *
     * @return array{at: CarbonImmutable, type: string, fulfillment: OrderFulfillment, delivery: ?Delivery}|null
     */
    public function arrival(Order $order): ?array
    {
        $order->loadMissing('fulfillments');
        $best = null;
        foreach ($order->fulfillments as $f) {
            $at = match ($f->status) {
                FulfillmentStatus::Delivered => $f->delivered_at,
                FulfillmentStatus::PickedUp => $f->picked_up_at,
                default => null,
            };
            if ($at !== null && ($best === null || $at->greaterThan($best['at']))) {
                $best = ['at' => CarbonImmutable::instance($at), 'type' => $f->status === FulfillmentStatus::Delivered ? 'delivery' : 'pickup', 'fulfillment' => $f];
            }
        }
        if ($best === null) {
            return null;
        }
        $delivery = $best['type'] === 'delivery'
            ? Delivery::query()->where('order_fulfillment_id', $best['fulfillment']->id)->where('status', DeliveryStatus::Delivered->value)->orderByDesc('delivered_at')->first()
            : null;

        return $best + ['delivery' => $delivery];
    }

    /** One of OFF / WAITING / OPEN / RATED / CLOSED for this order (for its own customer). */
    public function state(Order $order, ?array $arrival = null, ?OrderRating $rating = null): string
    {
        if ($rating !== null) {
            return self::RATED;
        }
        if (! $this->settings->enabled()) {
            return self::OFF;
        }
        $arrival ??= $this->arrival($order);
        if ($arrival === null) {
            return self::WAITING;
        }

        return $arrival['at']->addDays($this->settings->windowDays())->isPast() ? self::CLOSED : self::OPEN;
    }

    /**
     * The customer rates the order (and, for a delivery, its driver).
     *
     * @param  array{rating: int, tags?: list<string>, comment?: ?string, driver_rating?: ?int, driver_tags?: list<string>, driver_comment?: ?string}  $data
     */
    public function submit(User $user, Order $order, array $data): OrderRating
    {
        if ($order->user_id !== $user->id) {
            throw new DomainException('not_found', __('ratings.errors.not_found'), 404);
        }
        $arrival = $this->arrival($order);
        $state = $this->state($order, $arrival, OrderRating::where('order_id', $order->id)->first());
        if ($state !== self::OPEN) {
            throw new DomainException('rating_'.$state, __('ratings.errors.'.$state), $state === self::RATED ? 409 : 422);
        }
        $driverId = $arrival['delivery']?->driver_id;
        $low = $this->settings->lowThreshold();

        try {
            $rating = DB::transaction(function () use ($user, $order, $data, $arrival, $driverId, $low) {
                $withDriver = $driverId !== null && isset($data['driver_rating']);
                $rating = OrderRating::create([
                    'order_id' => $order->id, 'user_id' => $user->id, 'branch_id' => $arrival['fulfillment']->branch_id, 'order_fulfillment_id' => $arrival['fulfillment']->id,
                    'delivery_id' => $arrival['delivery']?->id, 'driver_id' => $driverId, 'fulfillment_type' => $arrival['type'],
                    'rating' => (int) $data['rating'], 'tags' => self::tags($data['tags'] ?? [], OrderRating::ORDER_TAGS), 'comment' => self::text($data['comment'] ?? null, 1000),
                    'driver_rating' => $withDriver ? (int) $data['driver_rating'] : null,
                    'driver_tags' => $withDriver ? self::tags($data['driver_tags'] ?? [], OrderRating::DRIVER_TAGS) : null,
                    'driver_comment' => $withDriver ? self::text($data['driver_comment'] ?? null, 500) : null,
                    'locale' => $user->preferredLocale(),
                ]);
                if ($rating->lowest() <= $low) {
                    $rating->update(['needs_attention' => true, 'follow_up_status' => OrderRating::OPEN]);
                }
                $this->audit->log('rating.submitted', $order, [], ['rating' => $rating->rating, 'driver_rating' => $rating->driver_rating, 'needs_attention' => $rating->needs_attention], actor: $user);

                return $rating;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('rating_rated', __('ratings.errors.rated'), 409); // a second tap of the same button
        }
        if ($rating->needs_attention) {
            $this->afterLow($rating, $order);
        }

        return $rating;
    }

    /** The branch called the customer: the follow-up is closed with what was done. */
    public function resolve(User $staff, OrderRating $rating, string $note): OrderRating
    {
        if ($rating->follow_up_status !== OrderRating::OPEN) {
            throw new DomainException('follow_up_closed', __('ratings.admin.err_closed'), 422);
        }
        $rating->update(['follow_up_status' => OrderRating::RESOLVED, 'resolved_by' => $staff->id, 'resolved_at' => now(), 'resolution_note' => self::text($note, 1000)]);
        $this->audit->log('rating.follow_up_resolved', $rating, ['follow_up_status' => OrderRating::OPEN], ['follow_up_status' => OrderRating::RESOLVED], actor: $staff);

        return $rating;
    }

    /** Moderation: an abusive comment is hidden from the driver app and the lists (the stars still count). */
    public function hideComment(User $staff, OrderRating $rating, bool $hidden): OrderRating
    {
        $rating->update(['comment_hidden' => $hidden]);
        $this->audit->log($hidden ? 'rating.comment_hidden' : 'rating.comment_shown', $rating, [], [], actor: $staff);

        return $rating;
    }

    /** "We are sorry": sent once, by the setting right after a low rating or by a team member from the follow-up. */
    public function apologize(OrderRating $rating, ?User $staff = null): bool
    {
        $claimed = OrderRating::whereKey($rating->id)->whereNull('apology_sent_at')->update(['apology_sent_at' => now()]);
        $customer = $rating->customer()->first();
        if ($claimed !== 1 || $customer === null) {
            return false;
        }
        $order = $rating->order()->first(['id', 'number']);
        $sent = app(NotificationService::class)->notify($customer, 'rating.apology', ['name' => self::firstName($customer->name), 'order_number' => (string) $order?->number,
            'deep_link' => 'albahar://orders/'.$rating->order_id, 'reference' => $rating->id]);
        $this->audit->log('rating.apology_sent', $rating, [], ['channels' => $sent], actor: $staff);
        $rating->apology_sent_at = CarbonImmutable::now();

        return $sent !== [];
    }

    public static function firstName(?string $name): string
    {
        return (string) (preg_split('/\s+/u', trim((string) $name))[0] ?? '');
    }

    /** The branch hears about a low rating at once (inbox, and a push outside quiet hours); the customer gets the apology when the owner switched it on. */
    private function afterLow(OrderRating $rating, Order $order): void
    {
        try {
            if ($rating->branch_id !== null) {
                $alerts = app(StaffAlerts::class);
                $people = $alerts->recipients($rating->branch_id, ['ratings.edit']);
                $stars = $rating->lowest();
                $alerts->send($people, self::STAFF_EVENT,
                    fn (string $locale) => ['title' => __('ratings.staff.low_title', ['number' => $order->number], $locale), 'body' => __('ratings.staff.low_body', ['stars' => $stars], $locale)],
                    ['order_id' => $order->id, 'number' => $order->number, 'branch_id' => $rating->branch_id], route('admin.ratings.index', ['tab' => 'follow_up'], false),
                    push: ! app(StockAlertSettings::class)->quietHours()->contains(CarbonImmutable::now()));
            }
            if ($this->settings->autoApology()) {
                $this->apologize($rating);
            }
        } catch (Throwable $e) {
            report($e); // the rating is saved; a failed alert must not show the customer an error
        }
    }

    /**
     * @param  array<mixed>  $given
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private static function tags(array $given, array $allowed): array
    {
        return array_values(array_intersect($allowed, array_map('strval', $given)));
    }

    private static function text(?string $text, int $max): ?string
    {
        $clean = trim(strip_tags((string) $text));

        return $clean === '' ? null : mb_substr($clean, 0, $max);
    }
}
