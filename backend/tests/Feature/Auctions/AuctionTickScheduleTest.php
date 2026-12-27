<?php

use App\Domain\Auctions\Models\AuctionWinner;
use App\Domain\Auctions\Services\AuctionTickSchedule;
use App\Domain\Auctions\Services\LotService;
use App\Domain\Identity\Models\User;
use App\Domain\Reports\Services\SchedulerHeartbeat;
use App\Domain\Reports\Services\SystemHealth;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Organization\SettingsIndex;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * How often auctions:tick runs is the owner's choice (Settings > Auctions), not a line in the code: automatic (the default) runs the job only
 * when a lot is due to open or close or a winner is past the payment deadline; the fixed choices run it every 5 seconds, every minute, every
 * 15 minutes or once an hour (at minute 37).
 */

function tickEvent(string $frequency): Event
{
    return AuctionTickSchedule::configure(new Event(app(CacheEventMutex::class), 'php artisan auctions:tick'), $frequency);
}

function setTickFrequency(string $frequency): void
{
    app(Settings::class)->set(AuctionTickSchedule::KEY, $frequency);
}

it('gives the job the timing of each choice, and anything unknown reads as the default', function () {
    expect(tickEvent('every_5_seconds')->expression)->toBe('* * * * *')->and(tickEvent('every_5_seconds')->repeatSeconds)->toBe(5)
        ->and(tickEvent('every_minute')->expression)->toBe('* * * * *')->and(tickEvent('every_minute')->isRepeatable())->toBeFalse()
        ->and(tickEvent('every_15_minutes')->expression)->toBe('*/15 * * * *')
        ->and(tickEvent('hourly')->expression)->toBe('37 * * * *')->and(tickEvent('hourly')->isRepeatable())->toBeFalse()
        ->and(tickEvent('auto')->repeatSeconds)->toBe(5)
        ->and(tickEvent('every_second')->repeatSeconds)->toBe(5);                    // unknown: the default, automatic

    expect(AuctionTickSchedule::valid('hourly'))->toBe('hourly')->and(AuctionTickSchedule::valid('*/1 * * * *'))->toBe('auto')->and(AuctionTickSchedule::valid(null))->toBe('auto');
});

it('reads the owner’s choice, falls back to the configured default, and ignores a stored value it does not know', function () {
    $s = app(AuctionTickSchedule::class);
    expect($s->frequency())->toBe('auto');

    config(['platform.auctions.tick_frequency' => 'every_minute']);
    expect($s->frequency())->toBe('every_minute');                                  // the server's AUCTIONS_TICK_FREQUENCY, until the owner chooses

    setTickFrequency('hourly');
    expect($s->frequency())->toBe('hourly');                                        // the owner's choice wins

    setTickFrequency('every_second');                                              // a value no version knows (an old or hand-made row)
    expect($s->frequency())->toBe('every_minute');

    config(['platform.auctions.tick_frequency' => 'nonsense']);
    expect(AuctionTickSchedule::fallback())->toBe('auto');
});

it('reads the setting only for the commands that use the schedule, so other commands (and the image build) never touch the database', function () {
    setTickFrequency('hourly');
    $argv = $_SERVER['argv'];
    try {
        $_SERVER['argv'] = ['artisan', 'package:discover'];
        expect(AuctionTickSchedule::forScheduler())->toBe('auto');

        $_SERVER['argv'] = ['artisan', 'schedule:run'];
        expect(AuctionTickSchedule::forScheduler())->toBe('hourly');

        $_SERVER['argv'] = ['artisan', 'schedule:list'];
        expect(AuctionTickSchedule::forScheduler())->toBe('hourly');
    } finally {
        $_SERVER['argv'] = $argv;
    }
});

it('in automatic mode starts the job only when there is something to do', function () {
    $schedule = app(AuctionTickSchedule::class);
    $lots = app(LotService::class);

    $w = auctionWorld(['ends_at' => now()->addMinutes(10)]);                        // an open lot, ending in 10 minutes
    expect($lots->hasDueWork())->toBeFalse()->and($schedule->shouldRunNow())->toBeFalse()
        ->and(tickEvent('auto')->filtersPass(app()))->toBeFalse();

    $this->travel(11)->minutes();                                                   // it has ended: close it
    expect($lots->hasDueWork())->toBeTrue()->and(tickEvent('auto')->filtersPass(app()))->toBeTrue();
    $lots->tick();
    expect($w->lot->fresh()->status)->toBe('unsold')->and($lots->hasDueWork())->toBeFalse();

    $later = auctionWorld([], []);                                                  // a lot whose start time has come but which is not open yet
    $later->lot->forceFill(['status' => 'pending', 'starts_at' => now()->subSecond()])->save();
    expect($lots->hasDueWork())->toBeTrue();
    $lots->tick();
    expect($later->lot->fresh()->status)->toBe('open')->and($lots->hasDueWork())->toBeFalse();

    $sold = auctionWorld();                                                         // a winner past the payment deadline
    bid($sold, $sold->u1, '310.00');
    bid($sold, $sold->u2, '350.00');
    $this->travel(11)->minutes();
    $lots->tick();
    expect(AuctionWinner::where('auction_lot_id', $sold->lot->id)->count())->toBe(1);
    expect($lots->hasDueWork())->toBeFalse();
    $this->travel(49)->hours();
    expect($lots->hasDueWork())->toBeTrue();
    $lots->tick();
    expect(AuctionWinner::where('auction_lot_id', $sold->lot->id)->where('status', 'defaulted')->exists())->toBeTrue();
});

it('marks the task alive when automatic mode looked and found nothing, so the health card does not call it overdue', function () {
    expect(app(AuctionTickSchedule::class)->shouldRunNow())->toBeFalse();
    $row = DB::table('scheduler_heartbeats')->where('task', 'auctions:tick')->first();
    expect($row->last_status)->toBe('ok')->and($row->last_finished_at)->not->toBeNull()->and((int) $row->run_count)->toBe(0)->and((int) $row->every_minutes)->toBe(1);

    $tasks = collect(app(SystemHealth::class)->snapshot()['tasks'])->keyBy('task');
    expect($tasks['auctions:tick']['state'])->toBe('ok');

    // A look never hides a run in progress...
    DB::table('scheduler_heartbeats')->where('task', 'auctions:tick')->update(['last_status' => 'running', 'last_started_at' => now()->subMinute()]);
    SchedulerHeartbeat::flushState();
    SchedulerHeartbeat::idle('auctions:tick', 1);
    expect(DB::table('scheduler_heartbeats')->where('task', 'auctions:tick')->value('last_status'))->toBe('running');

    // ...but clears one left running by a process that died long ago.
    DB::table('scheduler_heartbeats')->where('task', 'auctions:tick')->update(['last_started_at' => now()->subMinutes(30)]);
    SchedulerHeartbeat::flushState();
    SchedulerHeartbeat::idle('auctions:tick', 1);
    expect(DB::table('scheduler_heartbeats')->where('task', 'auctions:tick')->value('last_status'))->toBe('ok');
});

it('judges an hourly job by the hour, not by the minute', function () {
    DB::table('scheduler_heartbeats')->insert(['task' => 'auctions:tick', 'last_started_at' => now()->subMinutes(50), 'last_finished_at' => now()->subMinutes(50),
        'last_status' => 'ok', 'every_minutes' => 60, 'run_count' => 3, 'created_at' => now(), 'updated_at' => now()]);
    $state = fn () => collect(app(SystemHealth::class)->snapshot()['tasks'])->keyBy('task')['auctions:tick']['state'];
    expect($state())->toBe('ok');

    DB::table('scheduler_heartbeats')->where('task', 'auctions:tick')->update(['last_finished_at' => now()->subMinutes(100)]);
    expect($state())->toBe('overdue');
});

it('lets the owner choose it in Settings > Auctions, in English and Arabic, and refuses anything else', function () {
    $owner = User::factory()->superAdmin()->create();
    Livewire::actingAs($owner)->test(SettingsIndex::class)->set('tab', 'auctions')
        ->assertSee('How often auctions are checked')->assertSee('Automatic: every 5 seconds, only when a lot is due (recommended)')->assertSee('Once an hour')
        ->assertSet('values.auctions.auctions__tick_frequency', 'auto')
        ->set('values.auctions.auctions__tick_frequency', 'hourly')->call('save')->assertHasNoErrors();
    expect(app(AuctionTickSchedule::class)->frequency())->toBe('hourly');

    Livewire::actingAs($owner)->test(SettingsIndex::class)->set('tab', 'auctions')
        ->set('values.auctions.auctions__tick_frequency', 'every_second')->call('save')->assertHasErrors();
    expect(app(AuctionTickSchedule::class)->frequency())->toBe('hourly');

    app()->setLocale('ar');
    Livewire::actingAs($owner)->test(SettingsIndex::class)->set('tab', 'auctions')
        ->assertSee('تكرار فحص المزادات')->assertSee('مرة كل ساعة')->assertDontSee('org_admin.');
});
