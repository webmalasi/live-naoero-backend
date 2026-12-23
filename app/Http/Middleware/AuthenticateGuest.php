<?php

namespace App\Http\Middleware;

use App\Services\Guests\GuestCheckouts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves X-Guest-Token to its guest checkout and sets the request
 * attribute "customer" to the guest's customers row, so the booking
 * controllers run unchanged.
 */
class AuthenticateGuest
{
    public function __construct(private readonly GuestCheckouts $guests) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('customer', $this->guests->resolve($request->header('X-Guest-Token')));

        return $next($request);
    }
}
