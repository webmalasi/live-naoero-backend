<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Guests\GuestCheckouts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Continue as guest" in the app: a token for one checkout. The booking
 * itself goes through the same BookingController actions as for an
 * account, under /api/v1/guest/checkout/bookings with X-Guest-Token.
 */
class GuestCheckoutController extends ApiController
{
    public function start(Request $request, GuestCheckouts $guests): JsonResponse
    {
        $platform = $request->header('X-Client-Platform');

        return $this->json($guests->start($this->meta($request), is_string($platform) ? $platform : null), 201);
    }
}
