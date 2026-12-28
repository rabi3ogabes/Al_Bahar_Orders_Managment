<?php

namespace App\Domain\Auctions\Services;

use App\Domain\Auctions\Models\Auction;
use App\Domain\Auctions\Models\AuctionAutoBid;
use App\Domain\Auctions\Models\AuctionBid;
use App\Domain\Auctions\Models\AuctionBidder;
use App\Domain\Auctions\Models\AuctionLot;
use App\Domain\Identity\Models\User;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Public auction state. Reserve prices and other bidders' maximums are never exposed. */
class AuctionPresenter
{
    public function card(Auction $a): array
    {
        $a->loadMissing(['translations', 'lots']);

        return [
            'id' => $a->id, 'reference' => $a->reference, 'type' => $a->type, 'status' => $this->publicStatus($a),
            'title' => $a->trans('title'), 'cover_image_url' => $this->url($a->cover_image_path ?? $a->lots->first()?->image_path),
            'starts_at' => BusinessTime::iso($a->starts_at ?? $a->lots->min('starts_at')), 'ends_at' => BusinessTime::iso($a->ends_at ?? $a->lots->max('ends_at')),
            'lots_count' => $a->lots->count(), 'deposit' => Money::of($a->deposit_amount)->isPositive() ? Money::of($a->deposit_amount)->jsonSerialize() : null,
        ];
    }

    public function detail(Auction $a, ?User $viewer): array
    {
        $reg = $viewer ? AuctionBidder::where('auction_id', $a->id)->where('user_id', $viewer->id)->first() : null;

        return $this->card($a) + [
            'description' => $a->trans('description'), 'terms' => $a->trans('terms'),
            'requires_registration' => $a->requires_registration, 'requires_verified_phone' => $a->requires_verified_phone,
            'winner_payment_hours' => $a->winner_payment_hours, 'cod_allowed' => $a->cod_allowed,
            'pickup_allowed' => $a->pickup_allowed, 'delivery_allowed' => $a->delivery_allowed,
            'my_registration' => $reg ? ['status' => $reg->status, 'paddle_number' => $reg->paddle_number] : null,
            'lots' => $this->lots($a->lots, $viewer),
            'server_time' => now()->toIso8601String(),
        ];
    }

    /**
     * Several lots for one viewer (an auction's page, "My bids", the watchlist, the wins). What the viewer has on them (an automatic maximum, a bid,
     * a watch) is read in three queries for the whole list, not three per lot: an auction of 200 lots answered in 600 queries for a signed-in customer.
     *
     * @param  iterable<AuctionLot>  $lots
     * @return list<array<string, mixed>>
     */
    public function lots(iterable $lots, ?User $viewer): array
    {
        $lots = collect($lots)->filter()->values();
        $facts = $this->viewerFacts($lots->pluck('id')->all(), $viewer);

        return $lots->map(fn (AuctionLot $l) => $this->lot($l, $viewer, $facts))->all();
    }

    /**
     * @param  list<string>  $lotIds
     * @return array{auto: array<string, string>, bid: array<string, true>, watch: array<string, true>}|null
     */
    public function viewerFacts(array $lotIds, ?User $viewer): ?array
    {
        if (! $viewer) {
            return null;
        }
        if ($lotIds === []) {
            return ['auto' => [], 'bid' => [], 'watch' => []];
        }

        return [
            'auto' => AuctionAutoBid::whereIn('auction_lot_id', $lotIds)->where('user_id', $viewer->id)->where('status', 'active')->pluck('max_amount', 'auction_lot_id')->all(),
            'bid' => array_fill_keys(DB::table('auction_bids')->whereIn('auction_lot_id', $lotIds)->where('user_id', $viewer->id)->where('status', 'accepted')
                ->distinct()->pluck('auction_lot_id')->map(fn ($id) => (string) $id)->all(), true),
            'watch' => array_fill_keys(DB::table('auction_watchlists')->whereIn('auction_lot_id', $lotIds)->where('user_id', $viewer->id)
                ->pluck('auction_lot_id')->map(fn ($id) => (string) $id)->all(), true),
        ];
    }

    /** @param  array{auto: array<string, string>, bid: array<string, true>, watch: array<string, true>}|null  $facts  from {@see self::viewerFacts()}, when the caller has them */
    public function lot(AuctionLot $l, ?User $viewer, ?array $facts = null): array
    {
        $known = $viewer !== null && $facts !== null;
        $myAuto = ! $viewer ? null : ($known ? ($facts['auto'][$l->id] ?? null)
            : AuctionAutoBid::where('auction_lot_id', $l->id)->where('user_id', $viewer->id)->where('status', 'active')->value('max_amount'));
        $myStatus = null;
        if ($viewer) {
            $hasBid = $known ? isset($facts['bid'][$l->id])
                : DB::table('auction_bids')->where('auction_lot_id', $l->id)->where('user_id', $viewer->id)->where('status', 'accepted')->exists();
            $myStatus = match (true) {
                in_array($l->status, ['sold'], true) && $l->current_leader_id === $viewer->id => 'won',
                in_array($l->status, ['sold', 'unsold'], true) && $hasBid => 'lost',
                $l->current_leader_id === $viewer->id => 'leading',
                $hasBid => 'outbid',
                default => null,
            };
        }

        return [
            'id' => $l->id, 'auction_id' => $l->auction_id, 'lot_number' => $l->lot_number, 'title' => $l->localized('title'), 'description' => $l->localized('description'),
            'image_url' => $this->url($l->image_path), 'quantity' => $l->quantity, 'status' => $l->status,
            'starting_price' => Money::of($l->starting_price)->jsonSerialize(),
            'current_price' => $l->current_price !== null ? Money::of($l->current_price)->jsonSerialize() : null,
            'min_next_bid' => $l->minNextBid()->jsonSerialize(), 'min_increment' => Money::of($l->min_increment)->jsonSerialize(),
            'buy_now_price' => $l->buy_now_price !== null ? Money::of($l->buy_now_price)->jsonSerialize() : null,
            'reserve_met' => $l->reserveMet(), 'bid_count' => $l->bid_count, 'last_sequence' => $l->last_event_sequence,
            'starts_at' => BusinessTime::iso($l->starts_at), 'ends_at' => BusinessTime::iso($l->ends_at), 'extension_count' => $l->extension_count,
            'server_time' => now()->toIso8601String(),
            'my_status' => $myStatus, 'my_max_auto_bid' => $myAuto ? Money::of($myAuto)->jsonSerialize() : null,
            'is_watching' => ! $viewer ? false : ($known ? isset($facts['watch'][$l->id])
                : DB::table('auction_watchlists')->where('user_id', $viewer->id)->where('auction_lot_id', $l->id)->exists()),
        ];
    }

    /** Bid history with bidder anonymisation ("Bidder 12" / "You"). */
    public function bids(AuctionLot $l, ?User $viewer): array
    {
        $paddles = AuctionBidder::where('auction_id', $l->auction_id)->pluck('paddle_number', 'user_id');

        return $l->bids()->where('status', 'accepted')->orderByDesc('bid_number')->limit(100)->get()->map(fn ($b) => [
            'bid_number' => $b->bid_number, 'amount' => Money::of($b->amount)->jsonSerialize(), 'type' => $b->type === 'auto' ? 'auto' : 'manual',
            'bidder' => $viewer && $b->user_id === $viewer->id ? __('auctions.you') : __('auctions.bidder', ['n' => $paddles[$b->user_id] ?? '—']),
            'is_mine' => $viewer !== null && $b->user_id === $viewer->id,
            'placed_at' => BusinessTime::iso($b->placed_at),
        ])->all();
    }

    /** One bid row as seen by $viewer (null = public broadcast, always anonymised). */
    public function bid(AuctionBid $b, ?User $viewer = null): array
    {
        $mine = $viewer !== null && $b->user_id === $viewer->id;
        $paddle = $mine ? null : AuctionBidder::where('auction_id', $b->relationLoaded('lot') ? $b->lot->auction_id : AuctionLot::whereKey($b->auction_lot_id)->value('auction_id'))->where('user_id', $b->user_id)->value('paddle_number');

        return [
            'bid_number' => $b->bid_number, 'amount' => Money::of($b->amount)->jsonSerialize(), 'type' => $b->type === 'auto' ? 'auto' : 'manual',
            'bidder' => $mine ? __('auctions.you') : __('auctions.bidder', ['n' => $paddle ?? '—']),
            'is_mine' => $mine, 'status' => $b->status, 'placed_at' => BusinessTime::iso($b->placed_at),
        ];
    }

    /** Strip identifiers from event payloads before they leave the server. */
    public function publicPayload(array $payload): array
    {
        // previous_leader is an identity; reason is the auctioneer's internal note (never for the public channel).
        unset($payload['previous_leader'], $payload['reason']);

        return $payload;
    }

    public function publicStatus(Auction $a): string
    {
        return match ($a->status) {
            'scheduled' => $a->lots->contains('status', 'open') ? 'live' : 'upcoming',
            'live', 'paused' => 'live',
            'closed', 'cancelled' => 'completed',
            default => $a->status,
        };
    }

    private function url(?string $path): ?string
    {
        return $path ? (str_starts_with($path, 'http') ? $path : Storage::disk(config('platform.media.disk'))->url($path)) : null;
    }
}
