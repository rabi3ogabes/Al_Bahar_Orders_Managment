<?php

namespace App\Domain\Trust\Services;

/**
 * Settings > COD trust (docs/api/COD_TRUST.md). The words come from lang/*\/cod_trust.php; the factory defaults from config/platform.php (cod_trust).
 */
final class CodTrustSettings
{
    /** @return array<string, array<string, mixed>> */
    public static function schema(): array
    {
        $word = fn (string $field) => ['label' => 'cod_trust.settings.'.$field, 'hint' => 'cod_trust.settings_hint.'.$field, 'messages' => []];

        return [
            'cod_trust.enabled' => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false] + $word('enabled'),
            'cod_trust.refusals' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:1', 'max:20'], 'default' => 2] + $word('refusals'),
            'cod_trust.window_days' => ['type' => 'int', 'rules' => ['required', 'integer', 'min:7', 'max:730'], 'suffix' => 'days', 'default' => 90] + $word('window_days'),
            'cod_trust.count_unreachable' => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false] + $word('count_unreachable'),
            'cod_trust.count_no_shows' => ['type' => 'bool', 'rules' => ['boolean'], 'default' => false] + $word('count_no_shows'),
            'cod_trust.first_order_max' => ['type' => 'money', 'rules' => ['required', 'numeric', 'min:0', 'max:100000', 'regex:/^\d+(\.\d{1,2})?$/'], 'default' => '0.00'] + $word('first_order_max'),
        ];
    }
}
