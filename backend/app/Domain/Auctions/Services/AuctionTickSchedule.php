<?php

namespace App\Domain\Auctions\Services;

use App\Domain\Reports\Services\SchedulerHeartbeat;
use App\Domain\Settings\Services\Settings;
use Illuminate\Console\Scheduling\Event;
use Throwable;

/**
 * How often the scheduler runs auctions:tick, the job that opens a lot when its start time comes, closes it when it ends and applies the
 * unpaid-winner policy once a winner's payment deadline passes. It is a setting (Settings > Auctions, `auctions.tick_frequency`), so the
 * owner can trade promptness for server load without a release:
 *
 *  - auto (the default): every 5 seconds the scheduler asks whether there is anything to do (a lot to open or close, a winner past the
 *    deadline) and starts the job only then. As prompt as every 5 seconds and almost free while no auction is running: the question is
 *    three small queries inside the scheduler, while every run of the job starts a whole PHP process.
 *  - every_5_seconds: the job runs every 5 seconds, whether or not there is anything to do.
 *  - every_minute, every_15_minutes, hourly (at minute 37, away from the top of the hour where jobs pile up): less load, but a lot can open,
 *    and its winner be settled, up to that long after its time. Bidding itself always stops at the end time: a late close never lets a
 *    late bid in (BidEngine checks the time on every bid).
 *
 * The timing is the event's own cron expression, so `schedule:list` shows it and the System health card expects the task at that interval.
 */
final class AuctionTickSchedule
{
    public const KEY = 'auctions.tick_frequency';

    public const AUTO = 'auto';

    public const EVERY_5_SECONDS = 'every_5_seconds';

    public const EVERY_MINUTE = 'every_minute';

    public const EVERY_15_MINUTES = 'every_15_minutes';

    public const HOURLY = 'hourly';

    public const FREQUENCIES = [self::AUTO, self::EVERY_5_SECONDS, self::EVERY_MINUTE, self::EVERY_15_MINUTES, self::HOURLY];

    public const HOURLY_MINUTE = 37;

    /** The artisan commands that use the schedule: only they read the setting (see forScheduler()). */
    private const SCHEDULE_COMMANDS = ['schedule:run', 'schedule:work', 'schedule:list', 'schedule:test'];

    public function __construct(private readonly Settings $settings, private readonly LotService $lots) {}

    /** The frequency the owner chose; anything unknown reads as the default. */
    public function frequency(): string
    {
        return self::valid($this->settings->get(self::KEY));
    }

    public static function valid(mixed $value): string
    {
        return in_array($value, self::FREQUENCIES, true) ? $value : self::fallback();
    }

    /** The frequency in config (`AUCTIONS_TICK_FREQUENCY`), used until the owner chooses one and whenever the setting cannot be read. */
    public static function fallback(): string
    {
        $configured = config('platform.auctions.tick_frequency');

        return in_array($configured, self::FREQUENCIES, true) ? $configured : self::AUTO;
    }

    /**
     * The frequency for routes/console.php. That file is loaded by every artisan command, including the ones that run while the Docker image is
     * built, with no database: only the commands that use the schedule read the setting; every other command (and a database that cannot be
     * read) gets the configured fallback. The scheduler starts a fresh `schedule:run` every minute, so a change in the dashboard applies within
     * a minute.
     */
    public static function forScheduler(): string
    {
        if (! app()->runningConsoleCommand(self::SCHEDULE_COMMANDS)) {
            return self::fallback();
        }
        try {
            return app(self::class)->frequency();
        } catch (Throwable) {
            return self::fallback();
        }
    }

    /** Gives the auctions:tick event the timing of $frequency. */
    public static function configure(Event $event, string $frequency): Event
    {
        return match (self::valid($frequency)) {
            self::EVERY_5_SECONDS => $event->everyFiveSeconds(),
            self::EVERY_MINUTE => $event->everyMinute(),
            self::EVERY_15_MINUTES => $event->everyFifteenMinutes(),
            self::HOURLY => $event->hourlyAt(self::HOURLY_MINUTE),
            default => $event->everyFiveSeconds()->when(fn () => app(self::class)->shouldRunNow()),
        };
    }

    /**
     * Automatic mode, asked every 5 seconds: run the job only when it has something to do. When it has nothing, the task still leaves a
     * heartbeat (the scheduler looked), so the health card does not call it overdue during days without auctions. If the question itself
     * fails (the database is down), the job runs: it then fails visibly instead of the auctions going quiet.
     */
    public function shouldRunNow(): bool
    {
        try {
            if ($this->lots->hasDueWork()) {
                return true;
            }
        } catch (Throwable $e) {
            report($e);

            return true;
        }
        SchedulerHeartbeat::idle('auctions:tick', 1);

        return false;
    }
}
