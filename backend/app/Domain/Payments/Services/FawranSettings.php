<?php

namespace App\Domain\Payments\Services;

use App\Domain\Settings\Services\Settings;
use App\Support\Money;

/**
 * The owner's Fawran settings (Dashboard > Payments > Fawran, keys payments.fawran.*, docs/api/FAWRAN.md). Every number has a factory default and a
 * hand-edited value that is not valid falls back to it, so a bad row can never stop checkout or the scheduler.
 *
 * Fawran is offered to customers only when it is switched on AND there is somewhere to send the money: an account name and at least one way to
 * reach the account of its type, as the banks' "New Fawran beneficiary" screen asks for it:
 *  - an individual account: the Fawran mobile number, the Fawran alias or the IBAN (one field in the bank app: "Mobile number/IBAN/Alias");
 *  - a corporate account: the CR, ER or CL number, or the IBAN (four tabs in the bank app: CR, ER, IBAN, CL).
 * The dashboard refuses to switch it on otherwise; {@see self::available()} checks it again at checkout. Values of the other type are kept (the
 * owner may switch back) but never shown.
 */
final class FawranSettings
{
    public const PREFIX = 'payments.fawran.';

    /** Every key of the section, with its type (the settings page writes exactly these). */
    public const KEYS = [
        'enabled' => 'bool', 'account_type' => 'type', 'alias_mobile' => 'mobile', 'alias' => 'alias', 'iban' => 'iban',
        'cr_number' => 'registration', 'er_number' => 'registration', 'cl_number' => 'registration', 'account_name' => 'text', 'bank_name' => 'text',
        'report_window_minutes' => 'int', 'require_receipt' => 'bool', 'retry_window_hours' => 'int', 'staff_alert_minutes' => 'int',
        'admin_alert_minutes' => 'int', 'min_order' => 'money', 'max_order' => 'money',
    ];

    /** Bounds of the numbers (a value outside them falls back to the default). */
    public const LIMITS = [
        'report_window_minutes' => [5, 1440, 30], 'retry_window_hours' => [1, 168, 24],
        'staff_alert_minutes' => [5, 1440, 30], 'admin_alert_minutes' => [10, 4320, 120],
    ];

    public const INDIVIDUAL = 'individual';

    public const CORPORATE = 'corporate';

    public const TYPES = [self::INDIVIDUAL, self::CORPORATE];

    /** The ways to reach the account, per type, in the order the bank app shows them. */
    public const METHODS = [
        self::INDIVIDUAL => ['mobile', 'alias', 'iban'],
        self::CORPORATE => ['cr', 'er', 'iban', 'cl'],
    ];

    public function __construct(private readonly Settings $settings) {}

    public function get(string $key): mixed
    {
        return $this->settings->get(self::PREFIX.$key);
    }

    public function switchedOn(): bool
    {
        return filter_var($this->get('enabled'), FILTER_VALIDATE_BOOL);
    }

    /** There is a name to pay and somewhere to send the money (a way to reach the account of its type). */
    public function configured(): bool
    {
        return $this->accountName() !== null && $this->methods() !== [];
    }

    /** Individual (the default) or corporate: which tab the customer opens in the bank app, and which details count. */
    public function accountType(): string
    {
        $v = (string) $this->get('account_type');

        return in_array($v, self::TYPES, true) ? $v : self::INDIVIDUAL;
    }

    /** Offered to customers: switched on and configured. */
    public function available(): bool
    {
        return $this->switchedOn() && $this->configured();
    }

    /** The 8-digit Qatar mobile registered for Fawran, or null. */
    public function aliasMobile(): ?string
    {
        return self::normalizeMobile((string) $this->get('alias_mobile'));
    }

    /** The IBAN in its compact form (QA58DOHB...), or null when not set or not valid. */
    public function iban(): ?string
    {
        $iban = self::normalizeIban((string) $this->get('iban'));

        return $iban !== '' && self::validIban($iban) ? $iban : null;
    }

    /** The Fawran alias (a short name registered with the bank instead of the number), or null when not set or not valid. */
    public function alias(): ?string
    {
        return self::normalizeAlias((string) $this->get('alias'));
    }

    /** The CR (commercial registration) number of a corporate account, or null. */
    public function crNumber(): ?string
    {
        return self::normalizeRegistration((string) $this->get('cr_number'), 'CR');
    }

    /** The ER number of a corporate account, or null. */
    public function erNumber(): ?string
    {
        return self::normalizeRegistration((string) $this->get('er_number'), 'ER');
    }

    /** The CL number of a corporate account, or null. */
    public function clNumber(): ?string
    {
        return self::normalizeRegistration((string) $this->get('cl_number'), 'CL');
    }

    public function accountName(): ?string
    {
        $v = trim((string) $this->get('account_name'));

        return $v === '' ? null : $v;
    }

    public function bankName(): ?string
    {
        $v = trim((string) $this->get('bank_name'));

        return $v === '' ? null : $v;
    }

    public function reportWindowMinutes(): int
    {
        return $this->number('report_window_minutes');
    }

    public function retryWindowHours(): int
    {
        return $this->number('retry_window_hours');
    }

    public function staffAlertMinutes(): int
    {
        return $this->number('staff_alert_minutes');
    }

    /** Never sooner than the staff alert: the admins hear about it after the branch had its chance. */
    public function adminAlertMinutes(): int
    {
        return max($this->number('admin_alert_minutes'), $this->staffAlertMinutes());
    }

    public function requireReceipt(): bool
    {
        $v = $this->get('require_receipt');

        return $v === null ? true : filter_var($v, FILTER_VALIDATE_BOOL);
    }

    public function minOrder(): ?Money
    {
        return $this->money('min_order');
    }

    public function maxOrder(): ?Money
    {
        return $this->money('max_order');
    }

    /**
     * Where the customer sends the money, as shown in the apps and on the order page. `methods` is the list the apps show: each way to reach the
     * account with its label, the value shown and the value copied, and the steps in the bank app (localised). `alias_mobile` and `iban` stay for
     * apps older than the list (a corporate account has no mobile number: null).
     *
     * @return array{alias_mobile: ?string, iban: ?string, account_name: ?string, bank_name: ?string, account_type: string, methods: list<array{type: string, label: string, value: string, copy: string, steps: list<string>}>}
     */
    public function payTo(): array
    {
        $type = $this->accountType();
        $mobile = $type === self::INDIVIDUAL ? $this->aliasMobile() : null;
        $iban = $this->iban();

        return [
            'alias_mobile' => $mobile !== null ? self::displayMobile($mobile) : null,
            'iban' => $iban !== null ? self::groupIban($iban) : null,
            'account_name' => $this->accountName(),
            'bank_name' => $this->bankName(),
            'account_type' => $type,
            'methods' => $this->methods(),
        ];
    }

    /**
     * The ways to reach the account of its type that are filled in and valid, in the bank app's order.
     *
     * @return list<array{type: string, label: string, value: string, copy: string, steps: list<string>}>
     */
    public function methods(): array
    {
        $type = $this->accountType();

        return self::describe($type, [
            'mobile' => $this->aliasMobile(), 'alias' => $this->alias(), 'iban' => $this->iban(),
            'cr' => $this->crNumber(), 'er' => $this->erNumber(), 'cl' => $this->clNumber(),
        ]);
    }

    /**
     * The customer's list from values already normalised (the settings, or the dashboard form before it is saved).
     *
     * @param  array<string, ?string>  $values  by method: mobile, alias, iban, cr, er, cl
     * @return list<array{type: string, label: string, value: string, copy: string, steps: list<string>}>
     */
    public static function describe(string $type, array $values): array
    {
        $type = in_array($type, self::TYPES, true) ? $type : self::INDIVIDUAL;
        $out = [];
        foreach (self::METHODS[$type] as $method) {
            $v = $values[$method] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            [$shown, $copy] = match ($method) {
                'mobile' => [self::displayMobile($v), $v],
                'iban' => [self::groupIban($v), self::normalizeIban($v)],
                default => [$v, $v],
            };
            $out[] = [
                'type' => $method,
                'label' => __('fawran.method.'.$method),
                'value' => $shown,
                'copy' => $copy,
                'steps' => [__('fawran.bank_step.fawran'), __('fawran.bank_step.new_beneficiary'), __('fawran.bank_step.'.$type),
                    $type === self::INDIVIDUAL ? __('fawran.bank_step.individual_field') : __('fawran.bank_step.tab_'.$method)],
            ];
        }

        return $out;
    }

    // ── Formats ─────────────────────────────────────────────────────────────────────────────────────────────────────

    /** "+974 5555 1234", "0097455551234", "5555-1234" → "55551234"; null when it is not a Qatar mobile number (8 digits starting 3, 5, 6 or 7). */
    public static function normalizeMobile(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', self::westernDigits($value)) ?? '';
        if (str_starts_with($digits, '00974')) {
            $digits = substr($digits, 5);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '974')) {
            $digits = substr($digits, 3);
        }

        return preg_match('/^[3567]\d{7}$/', $digits) ? $digits : null;
    }

    /**
     * A Fawran alias as typed: spaces around it dropped, Arabic digits as western ones; null when empty or not an alias (3 to 40 letters, digits,
     * dots, dashes, underscores or @, no spaces).
     */
    public static function normalizeAlias(string $value): ?string
    {
        $v = trim(self::westernDigits($value));

        return preg_match('/^[\p{L}\p{N}._@\-]{3,40}$/u', $v) ? $v : null;
    }

    /**
     * A CR, ER or CL number as typed: spaces out, upper case, Arabic digits as western ones, and the bank app's own prefix ("CR-") dropped, since
     * the customer pastes only the number after it. Null when empty or not such a number (letters, digits, "-" or "/", at most 25, with a digit).
     */
    public static function normalizeRegistration(string $value, string $prefix): ?string
    {
        $v = strtoupper(preg_replace('/\s+/u', '', self::westernDigits($value)) ?? '');
        if (str_starts_with($v, $prefix.'-') || str_starts_with($v, $prefix.':')) {
            $v = substr($v, strlen($prefix) + 1);
        }

        return preg_match('/^[A-Z0-9][A-Z0-9\-\/]{0,24}$/', $v) && preg_match('/\d/', $v) ? $v : null;
    }

    public static function displayMobile(string $digits): string
    {
        return '+974 '.substr($digits, 0, 4).' '.substr($digits, 4);
    }

    /** Spaces and dashes out, upper case, Arabic digits as western ones. */
    public static function normalizeIban(string $value): string
    {
        return strtoupper(preg_replace('/[\s\-]+/u', '', self::westernDigits($value)) ?? '');
    }

    /** A Qatar IBAN: QA, 2 check digits, 4 letters (the bank), 21 letters or digits, and the ISO 13616 check (mod 97) holds. */
    public static function validIban(string $iban): bool
    {
        $iban = self::normalizeIban($iban);
        if (! preg_match('/^QA\d{2}[A-Z]{4}[A-Z0-9]{21}$/', $iban)) {
            return false;
        }
        $moved = substr($iban, 4).substr($iban, 0, 4);
        $numeric = '';
        foreach (str_split($moved) as $c) {
            $numeric .= ctype_alpha($c) ? (string) (ord($c) - 55) : $c;
        }
        $rest = 0;
        foreach (str_split($numeric, 7) as $chunk) {
            // The rest so far (two digits at most) in front of seven more digits: nine digits, well inside an integer.
            $rest = ((int) ($rest.$chunk)) % 97;
        }

        return $rest === 1;
    }

    /** QA58DOHB00001234567890ABCDEFG → "QA58 DOHB 0000 1234 5678 90AB CDEF G". */
    public static function groupIban(string $iban): string
    {
        return trim(chunk_split(self::normalizeIban($iban), 4, ' '));
    }

    public static function westernDigits(string $value): string
    {
        return strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }

    private function number(string $key): int
    {
        [$min, $max, $default] = self::LIMITS[$key];
        $v = $this->get($key);
        if (! is_numeric($v) || (int) $v < $min || (int) $v > $max) {
            return $default;
        }

        return (int) $v;
    }

    private function money(string $key): ?Money
    {
        $v = $this->get($key);
        if ($v === null || $v === '' || ! is_numeric($v) || (float) $v <= 0) {
            return null;
        }

        return Money::of(number_format((float) $v, 2, '.', ''));
    }
}
