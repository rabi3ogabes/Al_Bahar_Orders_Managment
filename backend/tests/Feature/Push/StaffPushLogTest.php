<?php

use App\Domain\Fulfillment\Events\DispatchUpdated;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Models\UserDevice;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Services\PushNotifier;
use App\Domain\Operations\Services\StaffAlerts;

require_once __DIR__.'/../Commerce/LiveOrderHelpers.php';

/*
| Branch and driver pushes are written to the notification log like the customers' are, one line per person and alert: "sent" when
| Google took it for a phone, "failed" with Google's reason, "skipped" (no_device) when the person has no phone that can receive.
| Found in the live test: these pushes left no trace, so nobody could tell whether the branch or the driver had been told.
*/

beforeEach(function () {
    $this->fcm = lopFcm();
    $this->w = commerceWorld();
});

function staffPhone(User $user, string $token): UserDevice
{
    return UserDevice::create(['user_id' => $user->id, 'platform' => 'android', 'app' => 'staff', 'push_token' => $token, 'locale' => 'en']);
}

function staffPushLog(User $user, string $event): ?NotificationLog
{
    return NotificationLog::where('user_id', $user->id)->where('event', $event)->where('channel', 'push')->latest('created_at')->first();
}

it('logs a branch alert that reached the phone as sent, linked to its inbox entry', function () {
    $staff = staffWithRole('order_manager', $this->w->a);
    staffPhone($staff, 'tok-desk');

    $reached = app(StaffAlerts::class)->send(collect([$staff]), 'staff.order_new', fn () => ['title' => 'New order AB1', 'body' => '1 item'], ['order_id' => null], '/orders');

    $log = staffPushLog($staff, 'staff.order_new');
    $inbox = Notification::where('user_id', $staff->id)->where('event', 'staff.order_new')->firstOrFail();
    expect($reached)->toBe(1)->and($log)->not->toBeNull()
        ->and($log->status)->toBe('sent')->and($log->provider)->toBe('fcm')->and($log->error)->toBeNull()->and($log->sent_at)->not->toBeNull()
        ->and($log->notification_id)->toBe($inbox->id)->and($log->response)->toEqual(['delivered_to' => 1, 'devices' => 1]);
});

it('logs a refused alert as failed with Google\'s reason and retires the phone Google no longer knows', function () {
    $staff = staffWithRole('order_manager', $this->w->a);
    $phone = staffPhone($staff, 'tok-old-install');
    $this->fcm['mode'] = 'gone';

    app(PushNotifier::class)->staffAlert($staff->id, ['en' => 'New order AB2'], ['en' => '1 item'], ['event' => 'staff.order_new']);

    $log = staffPushLog($staff, 'staff.order_new');
    expect($log->status)->toBe('failed')->and($log->error)->toBe('UNREGISTERED')->and($log->sent_at)->toBeNull()
        ->and($phone->fresh()->disabled_at)->not->toBeNull();
});

it('logs an alert for a person without a phone as skipped (no_device), so the dashboard shows who cannot be reached', function () {
    $staff = staffWithRole('order_manager', $this->w->a);

    app(PushNotifier::class)->staffAlert($staff->id, ['en' => 'New order AB3'], ['en' => '1 item'], ['event' => 'staff.order_new']);

    $log = staffPushLog($staff, 'staff.order_new');
    expect($log->status)->toBe('skipped')->and($log->error)->toBe('no_device')->and($log->recipient)->toBe('0 device(s)');
});

it('logs the driver\'s new job and the branch\'s ready and failed alerts under their own events', function () {
    $driver = User::factory()->staff()->create();
    $staff = staffWithRole('order_manager', $this->w->a);
    staffPhone($driver, 'tok-driver');
    staffPhone($staff, 'tok-staff');
    $push = fn (DispatchUpdated $e) => app(PushNotifier::class)->dispatchUpdated($e);

    $push(new DispatchUpdated($this->w->a->id, 'AB4', 'delivery', 'assigned', $driver->id));
    $push(new DispatchUpdated($this->w->a->id, 'AB4', 'order', 'ready'));
    $this->fcm['mode'] = 'down';
    $push(new DispatchUpdated($this->w->a->id, 'AB4', 'delivery', 'failed'));

    expect(staffPushLog($driver, 'staff.driver_assigned')->status)->toBe('sent')
        ->and(staffPushLog($staff, 'staff.order_ready')->status)->toBe('sent')
        ->and(staffPushLog($staff, 'staff.delivery_failed')->status)->toBe('failed')
        ->and(staffPushLog($staff, 'staff.delivery_failed')->error)->toBe('UNAVAILABLE');
});
