<?php

namespace App\Http\Controllers\Api\V1\Engagement;

use App\Domain\Notifications\Services\WhatsAppUpdates;
use App\Http\Controllers\Api\V1\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Order updates on WhatsApp" for the signed-in customer (docs/api/WHATSAPP_UPDATES.md): whether the store offers it (`available`), the
 * customer's answer with when and where they gave it, and the masked number the updates go to. Saying no always works, also while the
 * feature is off; saying yes needs the feature on and a mobile number on the account.
 *
 * @tags Account · Notifications
 */
class WhatsAppUpdatesController extends ApiController
{
    public function show(WhatsAppUpdates $updates): JsonResponse
    {
        return response()->json(['data' => $updates->summary($this->user())])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, WhatsAppUpdates $updates): JsonResponse
    {
        $data = $request->validate([
            'opted_in' => ['required', 'boolean'],
            'source' => ['required', 'string', Rule::in(WhatsAppUpdates::SOURCES)],
        ]);
        $updates->setConsent($this->user(), (bool) $data['opted_in'], $data['source']);

        return response()->json(['data' => $updates->summary($this->user())])->header('Cache-Control', 'private, no-store');
    }
}
