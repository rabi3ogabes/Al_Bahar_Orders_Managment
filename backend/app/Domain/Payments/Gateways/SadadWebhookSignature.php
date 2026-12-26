<?php

namespace App\Domain\Payments\Gateways;

/**
 * Signature of SADAD's server-to-server webhook (a different scheme from the Web Checkout 2.1 checksum in SadadChecksum — never mix them):
 *   signature = sha256( secretKey + the payload's values, ordered alphabetically by key )
 *
 * The values are taken exactly as SADAD wrote them: for a JSON body, numbers keep their literal text ("198.00" stays "198.00", not 198).
 * Compared in constant time. The field names that may carry the signature are listed in FIELDS.
 *
 * ⚠ Confirm the exact field set and value formatting against SADAD's current developer documentation in the sandbox before go-live
 *   (docs/integrations/SADAD.md).
 */
final class SadadWebhookSignature
{
    public const FIELDS = ['signature', 'checksumhash', 'hash'];

    /** @param  array<string, mixed>  $data  the payload without its signature field */
    public static function make(array $data, string $secret): string
    {
        ksort($data, SORT_STRING);

        return hash('sha256', $secret.implode('', array_map([self::class, 'text'], array_values($data))));
    }

    /**
     * @param  array<string, mixed>  $data  the payload as Laravel parsed it, signature field removed
     * @param  string|null  $rawJson  the request body when it is JSON (its number literals are read as written)
     */
    public static function verify(array $data, string $secret, string $signature, ?string $rawJson = null): bool
    {
        $signature = strtolower(trim($signature));
        if ($signature === '' || $secret === '') {
            return false;
        }
        $candidates = [$data];
        if ($rawJson !== null && ($literal = self::literalJson($rawJson)) !== null) {
            foreach (self::FIELDS as $f) {
                unset($literal[$f]);
            }
            $candidates[] = $literal;
        }
        foreach ($candidates as $candidate) {
            if (hash_equals(self::make($candidate, $secret), $signature)) {
                return true;
            }
        }

        return false;
    }

    private static function text(mixed $v): string
    {
        return match (true) {
            is_array($v) => (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            is_bool($v) => $v ? 'true' : 'false',
            $v === null => '',
            default => (string) $v,
        };
    }

    /** @return array<string, mixed>|null the JSON object with every number literal kept as its original text */
    private static function literalJson(string $raw): ?array
    {
        $quoted = preg_replace('/(?<=[:\[,])(\s*)(-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)(?=\s*[,}\]])/', '$1"$2"', $raw);
        $decoded = is_string($quoted) ? json_decode($quoted, true) : null;

        return is_array($decoded) ? $decoded : null;
    }
}
