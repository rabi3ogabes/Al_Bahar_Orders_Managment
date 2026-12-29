<?php

namespace App\Domain\RunningLow\Services;

use App\Domain\Settings\Services\Settings;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * The "Running low?" reminder settings (dashboard: Settings > Running low). OFF until the owner switches it on.
 */
class RunningLowSettings
{
    public const DEFAULTS = [
        'running_low.enabled' => false,
        'running_low.min_gap_days' => 7,
        'running_low.lead_days' => 3,
        'running_low.quiet_start' => '22:00',
        'running_low.quiet_end' => '09:00',
    ];

    /** Products whose predicted date passed longer ago than this are not reminded about any more (the customer has moved on). */
    public const STALE_DAYS = 21;

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->get('running_low.enabled');
    }

    /** At most one reminder per customer in this many days. */
    public function minGapDays(): int
    {
        return max(1, (int) $this->get('running_low.min_gap_days'));
    }

    /** Remind this many days before the predicted run-out date. */
    public function leadDays(): int
    {
        return max(0, min(14, (int) $this->get('running_low.lead_days')));
    }

    /** True between the quiet start and end (Qatar time); the window may cross midnight. */
    public function quietAt(?CarbonImmutable $at = null): bool
    {
        $now = ($at ?? BusinessTime::now())->setTimezone(BusinessTime::zone())->format('H:i');
        $start = $this->time('running_low.quiet_start', '22:00');
        $end = $this->time('running_low.quiet_end', '09:00');
        if ($start === $end) {
            return false;
        }

        return $start < $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end);
    }

    public function forApi(): array
    {
        return ['enabled' => $this->enabled()];
    }

    /** @return array<string, array<string, mixed>> the settings page tab */
    public static function schema(): array
    {
        $int = fn (int $min, int $max) => ['required', 'integer', "min:{$min}", "max:{$max}"];
        $time = ['required', 'date_format:H:i'];
        $label = fn (string $k) => ['label' => "reminders.admin.setting.{$k}", 'hint' => "reminders.admin.setting_hint.{$k}"];

        return [
            'running_low.enabled' => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false] + $label('enabled'),
            'running_low.min_gap_days' => ['type' => 'int', 'rules' => $int(1, 60), 'default' => 7, 'suffix' => 'days'] + $label('min_gap_days'),
            'running_low.lead_days' => ['type' => 'int', 'rules' => $int(0, 14), 'default' => 3, 'suffix' => 'days'] + $label('lead_days'),
            'running_low.quiet_start' => ['type' => 'text', 'rules' => $time, 'default' => '22:00', 'dir' => 'ltr'] + $label('quiet_start'),
            'running_low.quiet_end' => ['type' => 'text', 'rules' => $time, 'default' => '09:00', 'dir' => 'ltr'] + $label('quiet_end'),
        ];
    }

    private function get(string $key): mixed
    {
        return $this->settings->get($key, self::DEFAULTS[$key]);
    }

    private function time(string $key, string $fallback): string
    {
        $v = (string) $this->get($key);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $fallback;
    }
}
