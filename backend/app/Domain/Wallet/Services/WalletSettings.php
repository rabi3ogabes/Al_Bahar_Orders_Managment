<?php

namespace App\Domain\Wallet\Services;

/**
 * Settings > Wallet (docs/api/WALLET.md). The words come from lang/*\/wallet.php; the factory defaults from config/platform.php (wallet).
 */
final class WalletSettings
{
    /** @return array<string, array<string, mixed>> */
    public static function schema(): array
    {
        $word = fn (string $field) => ['label' => 'wallet.settings.'.$field, 'hint' => 'wallet.settings_hint.'.$field, 'messages' => []];

        return [
            'wallet.enabled' => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false] + $word('enabled'),
            'wallet.refund_destination' => ['type' => 'select', 'rules' => ['required', 'in:original,wallet'], 'options' => ['original', 'wallet'], 'option_prefix' => 'wallet.settings.destination_',
                'default' => 'original'] + $word('refund_destination'),
            'wallet.approval_above' => ['type' => 'money', 'rules' => ['required', 'numeric', 'min:0', 'max:100000', 'regex:/^\d+(\.\d{1,2})?$/'], 'default' => '500.00'] + $word('approval_above'),
            'wallet.expiry_days' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:0', 'max:3650'], 'suffix' => 'days', 'default' => 0] + $word('expiry_days'),
        ];
    }
}
