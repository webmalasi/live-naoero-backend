<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\Bookings\GuestBookingRequest;
use App\Services\Auth\RequestMeta;
use App\Services\Guests\GuestBookings;
use App\Services\Guests\GuestBookingView;
use Illuminate\Http\JsonResponse;

/** The website's /return-main: a booking shown to a guest who is not signed in. */
class GuestBookingController extends ApiController
{
    public function find(GuestBookingRequest $request, GuestBookings $bookings, GuestBookingView $view): JsonResponse
    {
        $input = $request->validated();
        // The log reads the original request; a form request is a copy.
        $record = request()->attributes;
        try {
            $booking = $bookings->find($input['searchType'], $input['referenceNumber'], $input['travelerSurname'], RequestMeta::clientKey($request));
        } finally {
            $record->set('guest.reason', $bookings->reason);
        }
        $record->set('guest.pnr', $booking['PnrInformation']['PnrCode'] ?? null);

        return $this->json($view->present($booking), 200, ['X-Robots-Tag' => 'noindex, nofollow', 'Pragma' => 'no-cache']);
    }
}
