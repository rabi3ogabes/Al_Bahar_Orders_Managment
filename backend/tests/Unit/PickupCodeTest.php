<?php

use App\Domain\Fulfillment\Services\PickupCode;
use Illuminate\Support\Str;

/*
| The short code under the customer's pickup QR: derived, never stored, six characters without look-alikes, shown as "K7M-4QX".
*/

it('derives the same code from the same pass every time, and pins the algorithm', function () {
    $issued = new DateTimeImmutable('@1767225600');
    $id = '0f8fad5b-d9cb-469f-a165-70867728950e';

    expect(PickupCode::derive($id, $issued, 'base64:test-key'))->toBe(PickupCode::derive($id, $issued, 'base64:test-key'))
        // A fixed vector: changing the derivation would change every code customers already see, so it must be a deliberate decision.
        ->and(PickupCode::derive($id, $issued, 'base64:test-key'))->toBe('AZU8WE')
        // The same second in another time zone is the same pass.
        ->and(PickupCode::derive($id, $issued->setTimezone(new DateTimeZone('Asia/Qatar')), 'base64:test-key'))->toBe('AZU8WE');
});

it('gives another code to another pass: a new issue time, another reservation, another app key', function () {
    $issued = new DateTimeImmutable('@1767225600');
    $id = '0f8fad5b-d9cb-469f-a165-70867728950e';
    $code = PickupCode::derive($id, $issued, 'base64:test-key');

    expect(PickupCode::derive($id, $issued->modify('+1 second'), 'base64:test-key'))->not->toBe($code)
        ->and(PickupCode::derive('7c9e6679-7425-40de-944b-e07fc1f90ae7', $issued, 'base64:test-key'))->not->toBe($code)
        ->and(PickupCode::derive($id, $issued, 'base64:other-key'))->not->toBe($code);
});

it('uses only the unambiguous alphabet, always six characters, and every character of it', function () {
    expect(PickupCode::ALPHABET)->toBe('23456789ABCDEFGHJKMNPQRSTUVWXYZ')->and(PickupCode::LENGTH)->toBe(6)
        ->and(PickupCode::ALPHABET)->not->toContain('0')->not->toContain('1')->not->toContain('O')->not->toContain('I')->not->toContain('L');

    $issued = new DateTimeImmutable('2026-12-29 10:00:00');
    $seen = [];
    foreach (range(1, 2000) as $i) {
        $code = PickupCode::derive((string) Str::uuid(), $issued->modify("+{$i} seconds"), 'base64:test-key');
        expect($code)->toMatch('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{6}$/');
        foreach (str_split($code) as $c) {
            $seen[$c] = true;
        }
    }
    expect(count($seen))->toBe(31);
});

it('shows the code in two groups of three', function () {
    expect(PickupCode::format('K7M4QX'))->toBe('K7M-4QX');
});

it('reads what staff type: any case, spaces and dashes, Arabic digits', function () {
    foreach (['K7M-4QX', 'k7m-4qx', ' K7M 4QX ', 'k7m4qx', 'K7M–4QX', 'K-7-M-4-Q-X', 'K٧M-٤QX', 'K۷M ۴QX'] as $typed) {
        expect(PickupCode::normalize($typed))->toBe('K7M4QX', $typed);
    }
    // Shaped like a code but with a look-alike outside the alphabet: still read as a code (it just matches no pass).
    expect(PickupCode::normalize('K0M-4QX'))->toBe('K0M4QX');
});

it('leaves anything that is not shaped like a code to the QR check', function () {
    foreach (['', 'K7M-4Q', 'K7M-4QXY', 'ABPK1.'.str_repeat('a', 43), str_repeat('a', 43), 'K7M-4Q!', 'AB-12345'] as $typed) {
        expect(PickupCode::normalize($typed))->toBeNull($typed);
    }
});
