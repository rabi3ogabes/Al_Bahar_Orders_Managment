<?php

namespace App\Support;

/**
 * The Qatar "blue plate" on every building: zone, street and building number (docs/api/BLUE_PLATE.md). Stored on user_addresses as
 * zone_number / street_number / building_number, with the flat or floor in unit_number, and copied into an order's address snapshot.
 *
 *  - Input: Arabic-Indic (٠-٩) and Eastern Arabic (۰-۹) digits are accepted and turned into 0-9; spaces and leading zeros are dropped
 *    ("٠٤٥" is saved as "45"), so the delivery zone lookup and the drivers read one form.
 *  - Ranges: zone 1-99, street 1-999, building 1-9999. The unit is free text (flat, floor, office), at most 16 characters.
 *  - Output: `blue_plate` {zone, street, building, unit, text} for the apps, the dashboard and the invoice; null when the address has no plate.
 */
final class BluePlate
{
    /** The three plate numbers, with the highest number each can be. */
    public const LIMITS = ['zone_number' => 99, 'street_number' => 999, 'building_number' => 9999];

    public const UNIT_MAX = 16;

    private const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** Arabic digits to 0-9, without touching anything else. */
    public static function westernDigits(string $value): string
    {
        return strtr($value, self::DIGITS);
    }

    /**
     * One plate number as it is saved: Western digits, no spaces, no leading zeros. Anything that is not only digits is returned trimmed
     * (with Western digits) so validation can refuse it with a clear message; an empty value is null.
     */
    public static function number(mixed $value): ?string
    {
        if ($value === null || is_bool($value) || is_array($value)) {
            return null;
        }
        $v = preg_replace('/[\s\x{00A0}\x{200E}\x{200F}]+/u', '', self::westernDigits((string) $value)) ?? '';
        if ($v === '') {
            return null;
        }

        return ctype_digit($v) ? ((ltrim($v, '0') === '') ? '0' : ltrim($v, '0')) : $v;
    }

    /** The unit (flat, floor, office) as saved: Western digits, single spaces, trimmed. */
    public static function unit(mixed $value): ?string
    {
        if ($value === null || is_bool($value) || is_array($value)) {
            return null;
        }
        $v = trim(preg_replace('/\s+/u', ' ', self::westernDigits((string) $value)) ?? '');

        return $v === '' ? null : $v;
    }

    /**
     * The plate fields of a request, cleaned, for Request::merge(). Only the keys that were sent are returned, so a partial update
     * (PATCH) never adds a key the client did not send.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     */
    public static function clean(array $input): array
    {
        $out = [];
        foreach (array_keys(self::LIMITS) as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = self::number($input[$key]);
            }
        }
        if (array_key_exists('unit_number', $input)) {
            $out['unit_number'] = self::unit($input['unit_number']);
        }

        return $out;
    }

    /**
     * The validation rules of the plate, on top of the caller's own presence rules (required_with, sometimes…).
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        $out = [];
        foreach (self::LIMITS as $key => $max) {
            $out[$key] = ['regex:/^\d{1,'.strlen((string) $max).'}$/', 'integer', 'between:1,'.$max];
        }
        $out['unit_number'] = ['string', 'max:'.self::UNIT_MAX];

        return $out;
    }

    /** @return array<string, string> one clear message per plate number, in the request's language */
    public static function messages(): array
    {
        $out = [];
        foreach (self::LIMITS as $key => $max) {
            foreach (['regex', 'integer', 'between'] as $rule) {
                $out[$key.'.'.$rule] = __('blue_plate.invalid_'.self::short($key), ['max' => $max]);
            }
        }

        return $out;
    }

    /**
     * The plate of an address (a saved address or an order's snapshot): {zone, street, building, unit, text}, or null when it has none.
     * `text` is the one line a driver reads: "Zone 45 · Street 820 · Building 12 · Unit 3" (Arabic: "منطقة 45 · شارع 820 · مبنى 12 · وحدة 3").
     *
     * @param  array<string, mixed>|object|null  $address
     * @return array{zone: string|null, street: string|null, building: string|null, unit: string|null, text: string}|null
     */
    public static function of(array|object|null $address, ?string $locale = null): ?array
    {
        if ($address === null) {
            return null;
        }
        $get = fn (string $k): mixed => is_array($address) ? ($address[$k] ?? null) : ($address->{$k} ?? null);
        $plate = [
            'zone' => self::number($get('zone_number')), 'street' => self::number($get('street_number')),
            'building' => self::number($get('building_number')), 'unit' => self::unit($get('unit_number')),
        ];
        if ($plate['zone'] === null && $plate['street'] === null && $plate['building'] === null) {
            return null;
        }

        return $plate + ['text' => self::text($plate, $locale)];
    }

    /**
     * An address for an API answer with its `blue_plate` added (null when it has no plate). Null or an empty address stays as it was, so a
     * pickup order still has no address at all.
     *
     * @param  array<string, mixed>|null  $address
     * @return array<string, mixed>|null
     */
    public static function withPlate(?array $address, ?string $locale = null): ?array
    {
        if ($address === null || $address === []) {
            return $address;
        }

        return $address + ['blue_plate' => self::of($address, $locale)];
    }

    /** @param array{zone: string|null, street: string|null, building: string|null, unit?: string|null} $plate */
    public static function text(array $plate, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $parts = [];
        foreach (['zone' => $plate['zone'], 'street' => $plate['street'], 'building' => $plate['building'], 'unit' => $plate['unit'] ?? null] as $key => $value) {
            if ($value !== null && $value !== '') {
                $parts[] = __('blue_plate.'.$key, [], $locale).' '.$value;
            }
        }

        return implode(' · ', $parts);
    }

    private static function short(string $key): string
    {
        return match ($key) {
            'zone_number' => 'zone', 'street_number' => 'street', default => 'building',
        };
    }
}
