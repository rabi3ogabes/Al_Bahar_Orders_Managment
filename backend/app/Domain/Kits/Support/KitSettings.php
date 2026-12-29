<?php

namespace App\Domain\Kits\Support;

use App\Domain\Settings\Services\Settings;

/**
 * The dashboard switches of ready-made kits (Settings > Checkout). On by default: nothing shows until a kit is created and switched on.
 */
final class KitSettings
{
    public const ENABLED = 'kits.enabled';

    public const MAX_PER_CART = 'kits.max_per_line';

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get(self::ENABLED, true);
    }

    /** The most kits of one kind in one cart line (1–20, default 10). */
    public function maxPerLine(): int
    {
        return max(1, min(20, (int) $this->settings->get(self::MAX_PER_CART, 10)));
    }

    /**
     * The rows of Settings > Checkout (SettingsIndex spreads them in; the words live in lang/*\/kits.php).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        return [
            self::ENABLED => ['type' => 'bool', 'rules' => ['boolean'], 'default' => true, 'label' => 'kits.setting.enabled', 'hint' => 'kits.setting_hint.enabled', 'messages' => []],
            self::MAX_PER_CART => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1', 'max:20'], 'default' => 10, 'label' => 'kits.setting.max_per_line',
                'hint' => 'kits.setting_hint.max_per_line', 'messages' => []],
        ];
    }
}
