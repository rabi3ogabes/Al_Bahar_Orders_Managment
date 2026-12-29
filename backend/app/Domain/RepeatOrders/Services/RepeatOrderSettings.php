<?php

namespace App\Domain\RepeatOrders\Services;

use App\Domain\RepeatOrders\Models\RepeatOrder;
use App\Domain\Settings\Services\Settings;

/**
 * The repeat-order settings (dashboard: Settings > Repeat orders). Everything is OFF until the owner switches it on.
 * The defaults live here (not in config) so one place says what they are; the settings page reads the same schema.
 */
class RepeatOrderSettings
{
    public const DEFAULTS = [
        'repeat_orders.enabled' => false,
        'repeat_orders.discount_percent' => 5,
        'repeat_orders.reminder_time' => '18:00',
        'repeat_orders.place_time' => '08:00',
        'repeat_orders.max_failures' => 2,
        'repeat_orders.price_change_percent' => 10,
        'repeat_orders.max_per_customer' => 5,
    ];

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->get('repeat_orders.enabled');
    }

    /** 0 = no subscribe & save discount. */
    public function discountPercent(): int
    {
        return max(0, min(30, (int) $this->get('repeat_orders.discount_percent')));
    }

    public function reminderTime(): string
    {
        return self::time((string) $this->get('repeat_orders.reminder_time'), '18:00');
    }

    public function placeTime(): string
    {
        return self::time((string) $this->get('repeat_orders.place_time'), '08:00');
    }

    public function maxFailures(): int
    {
        return max(1, (int) $this->get('repeat_orders.max_failures'));
    }

    public function priceChangePercent(): int
    {
        return max(1, (int) $this->get('repeat_orders.price_change_percent'));
    }

    public function maxPerCustomer(): int
    {
        return max(1, (int) $this->get('repeat_orders.max_per_customer'));
    }

    /** What the apps need to show the feature (public, cacheable). */
    public function forApi(): array
    {
        return ['enabled' => $this->enabled(), 'discount_percent' => $this->discountPercent(), 'frequencies' => RepeatOrder::FREQUENCIES,
            'windows' => RepeatOrder::WINDOWS, 'reminder_time' => $this->reminderTime(), 'place_time' => $this->placeTime(),
            'max_per_customer' => $this->maxPerCustomer()];
    }

    /**
     * The settings page tab (SettingsIndex::schema()).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        $int = fn (int $min, int $max) => ['required', 'integer', "min:{$min}", "max:{$max}"];
        $time = ['required', 'date_format:H:i'];
        $label = fn (string $k) => ['label' => "repeat_orders.admin.setting.{$k}", 'hint' => "repeat_orders.admin.setting_hint.{$k}"];

        return [
            'repeat_orders.enabled' => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false] + $label('enabled'),
            'repeat_orders.discount_percent' => ['type' => 'percent', 'rules' => $int(0, 30), 'default' => 5] + $label('discount_percent'),
            'repeat_orders.reminder_time' => ['type' => 'text', 'rules' => $time, 'default' => '18:00', 'dir' => 'ltr'] + $label('reminder_time'),
            'repeat_orders.place_time' => ['type' => 'text', 'rules' => $time, 'default' => '08:00', 'dir' => 'ltr'] + $label('place_time'),
            'repeat_orders.max_failures' => ['type' => 'int', 'rules' => $int(1, 5), 'default' => 2] + $label('max_failures'),
            'repeat_orders.price_change_percent' => ['type' => 'percent', 'rules' => $int(1, 100), 'default' => 10] + $label('price_change_percent'),
            'repeat_orders.max_per_customer' => ['type' => 'int', 'rules' => $int(1, 20), 'default' => 5] + $label('max_per_customer'),
        ];
    }

    private function get(string $key): mixed
    {
        return $this->settings->get($key, self::DEFAULTS[$key]);
    }

    private static function time(string $value, string $fallback): string
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $fallback;
    }
}
