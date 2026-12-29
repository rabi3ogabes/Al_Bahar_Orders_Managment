<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\Services\StaffPasswordReset;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * "Forgot password?" for the staff and driver apps: the same server flow as the dashboard (StaffPasswordReset).
 * 1. POST forgot {identifier}: a mobile number gets a 6-digit code, an e-mail address gets a link (it opens the dashboard's reset page).
 *    The answer is the same whether or not an active staff account uses it; `method` only repeats what kind of identifier was typed.
 * 2. POST verify {phone, code}: a right code gives a `reset_token` that allows one password change within `expires_in` seconds.
 * 3. POST reset {reset_token, password, password_confirmation}: the new password (the staff rule). Every session of the account ends;
 *    the app then signs in again as usual (two-factor included, when the account has it).
 *
 * @tags Admin · Auth
 */
class StaffPasswordResetController extends ApiController
{
    public function forgot(Request $request, StaffPasswordReset $reset): JsonResponse
    {
        $data = $request->validate(['identifier' => ['required', 'string', 'max:191']]);
        $parsed = StaffPasswordReset::parse($data['identifier']);
        if ($parsed === null) {
            throw ValidationException::withMessages(['identifier' => [__('password_reset.identifier_invalid')]]);
        }
        [$method, $value] = $parsed;
        $reset->request($method, $value, 'staff_app', $request->ip(), $request->userAgent());

        $shown = "\u{2066}".$value."\u{2069}";
        $message = $method === 'email'
            ? __('password_reset.email_sent', ['email' => $shown, 'minutes' => (int) config('auth.passwords.users.expire', 60)])
            : __('password_reset.code_sent', ['phone' => $shown, 'minutes' => (int) ceil(config('platform.otp.ttl_seconds') / 60)]);

        return response()->json(['data' => array_filter([
            'sent' => true,
            'method' => $method,
            'phone' => $method === 'phone' ? $value : null,
            'expires_in' => $method === 'phone' ? (int) config('platform.otp.ttl_seconds') : (int) config('auth.passwords.users.expire', 60) * 60,
            'resend_in' => $method === 'phone' ? (int) config('platform.otp.resend_cooldown_seconds') : null,
        ], fn ($v) => $v !== null), 'message' => $message]);
    }

    public function verify(Request $request, StaffPasswordReset $reset): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:32'], 'code' => ['required', 'string', 'regex:/^\d{6}$/']],
            ['code.regex' => __('password_reset.code_invalid')]);
        $parsed = StaffPasswordReset::parse($data['phone']);
        if ($parsed === null || $parsed[0] !== 'phone') {
            throw ValidationException::withMessages(['phone' => [__('errors.phone_invalid')]]);
        }
        $ticket = $reset->verifyCode($parsed[1], $data['code'], 'staff_app', $request->ip());

        return response()->json(['data' => ['reset_token' => $ticket, 'expires_in' => StaffPasswordReset::TICKET_TTL]]);
    }

    public function reset(Request $request, StaffPasswordReset $reset): JsonResponse
    {
        $data = $request->validate([
            'reset_token' => ['required', 'string', 'max:4000'],
            'password' => ['required', 'confirmed', StaffPasswordReset::passwordRule()],
        ]);
        $reset->resetWithTicket($data['reset_token'], $data['password'], 'staff_app');

        return response()->json(['data' => ['reset' => true], 'message' => __('password_reset.done')]);
    }
}
