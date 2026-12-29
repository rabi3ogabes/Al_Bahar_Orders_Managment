<?php

namespace App\Domain\Ratings\Support;

use App\Domain\Settings\Services\Settings;

/**
 * The owner's switches for ratings after delivery (Settings > Notifications, "Ratings after delivery"). All have safe defaults, so nothing has to be
 * set for the feature to work: on, a rating of 2 stars or less needs a call, the question goes 60 minutes after the order arrived, one reminder after
 * 2 days, a rating is accepted for 14 days, no automatic apology.
 */
final class RatingSettings
{
    public const ENABLED = 'ratings.enabled';

    public const LOW = 'ratings.low_threshold';

    public const DELAY = 'ratings.prompt_delay_minutes';

    public const REMINDER = 'ratings.reminder_days';

    public const WINDOW = 'ratings.window_days';

    public const APOLOGY = 'ratings.auto_apology';

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::ENABLED, true);
    }

    /** A rating (of the order or of the driver) at or below this many stars opens a follow-up for the branch. */
    public function lowThreshold(): int
    {
        return self::clamp($this->settings->get(self::LOW, 2), 1, 4, 2);
    }

    /** Minutes after the order arrived before "How was your order?" is sent. */
    public function delayMinutes(): int
    {
        return self::clamp($this->settings->get(self::DELAY, 60), 0, 1440, 60);
    }

    /** Days after the question before the one reminder; 0 sends no reminder. */
    public function reminderDays(): int
    {
        return self::clamp($this->settings->get(self::REMINDER, 2), 0, 14, 2);
    }

    /** Days after the order arrived during which the customer can still rate it. */
    public function windowDays(): int
    {
        return self::clamp($this->settings->get(self::WINDOW, 14), 1, 60, 14);
    }

    /** Send the customer a short "we are sorry" message straight away when the rating is low (the branch still calls). */
    public function autoApology(): bool
    {
        return (bool) $this->settings->get(self::APOLOGY, false);
    }

    /**
     * The rows for Settings > Notifications.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        $int = fn (int $min, int $max) => ['required', 'integer', 'min:'.$min, 'max:'.$max];

        return [
            self::ENABLED => ['type' => 'bool', 'rules' => ['boolean'], 'default' => true, 'label' => 'ratings.setting.enabled', 'hint' => 'ratings.setting_hint.enabled', 'messages' => []],
            self::LOW => ['type' => 'int', 'rules' => $int(1, 4), 'default' => 2, 'label' => 'ratings.setting.low_threshold', 'hint' => 'ratings.setting_hint.low_threshold', 'messages' => []],
            self::DELAY => ['type' => 'int', 'rules' => $int(0, 1440), 'suffix' => 'min', 'default' => 60, 'label' => 'ratings.setting.prompt_delay_minutes',
                'hint' => 'ratings.setting_hint.prompt_delay_minutes', 'messages' => []],
            self::REMINDER => ['type' => 'int', 'rules' => $int(0, 14), 'suffix' => 'days', 'default' => 2, 'label' => 'ratings.setting.reminder_days',
                'hint' => 'ratings.setting_hint.reminder_days', 'messages' => []],
            self::WINDOW => ['type' => 'int', 'rules' => $int(1, 60), 'suffix' => 'days', 'default' => 14, 'label' => 'ratings.setting.window_days',
                'hint' => 'ratings.setting_hint.window_days', 'messages' => []],
            self::APOLOGY => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false, 'label' => 'ratings.setting.auto_apology', 'hint' => 'ratings.setting_hint.auto_apology', 'messages' => []],
        ];
    }

    private static function clamp(mixed $value, int $min, int $max, int $default): int
    {
        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }
}
