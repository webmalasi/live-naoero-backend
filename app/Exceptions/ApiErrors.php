<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * The status, stable code and user-safe message for an error in the website
 * or app API. Framework wording that names classes, routes or queries is
 * replaced; messages our own code wrote with abort() are kept.
 */
class ApiErrors
{
    /** @var array<int, array{0: string, 1: string}> */
    private const DEFAULTS = [
        400 => ['invalid_request', 'The request could not be understood. Please check and try again.'],
        401 => ['unauthenticated', 'Please sign in to continue.'],
        403 => ['forbidden', 'You do not have permission to do this.'],
        404 => ['not_found', 'Not found.'],
        405 => ['method_not_allowed', 'This method is not allowed here.'],
        409 => ['conflict', 'This changed while you were working on it. Please refresh and try again.'],
        413 => ['payload_too_large', 'What you sent is too large.'],
        419 => ['session_expired', 'Your session has expired. Please refresh the page and try again.'],
        422 => ['invalid_request', 'Please check the details you entered.'],
        429 => ['too_many_requests', 'Too many requests. Please wait a moment and try again.'],
        500 => ['internal_error', 'Something went wrong. Please try again.'],
        502 => ['bad_gateway', 'A service we rely on returned an error. Please try again shortly.'],
        503 => ['service_unavailable', 'This service is temporarily unavailable. Please try again shortly.'],
        504 => ['gateway_timeout', 'A service we rely on took too long to answer. Please try again shortly.'],
    ];

    /**
     * @return array{0: int, 1: string, 2: string} status, code, message
     */
    public static function describe(Throwable $e, bool $forApp): array
    {
        if ($e instanceof ValidationException) {
            // The app's contract is 400 with the first problem; the website reads 422 with every field.
            return $forApp
                ? [400, 'invalid_request', $e->validator->errors()->first()]
                : [422, 'invalid_request', $e->validator->errors()->first() ?: self::DEFAULTS[422][1]];
        }
        if ($e instanceof AuthenticationException) {
            return [401, ...self::DEFAULTS[401]];
        }
        if ($e instanceof ConnectionException) {
            return [504, ...self::DEFAULTS[504]];
        }
        if ($e instanceof RequestException) {
            return [502, ...self::DEFAULTS[502]];
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            [$code, $fallback] = self::DEFAULTS[$status] ?? ($status >= 500 ? self::DEFAULTS[500] : ['http_error', 'The request failed.']);

            return [$status, $code, self::ownMessage($e) ?? $fallback];
        }

        return [500, ...self::DEFAULTS[500]];
    }

    /** A message written by our own code (abort(404, '...')), never the framework's. */
    private static function ownMessage(HttpExceptionInterface $e): ?string
    {
        $message = trim($e->getMessage());
        if ($message === '' || $e->getStatusCode() >= 500 || $e instanceof MethodNotAllowedHttpException) {
            return null;
        }
        if ($e instanceof NotFoundHttpException && ($e->getPrevious() !== null || preg_match('/^(No query results|The route )/', $message))) {
            return null;
        }
        if (in_array($message, ['Too Many Attempts.', 'CSRF token mismatch.', 'Unauthenticated.', 'This action is unauthorized.', 'Forbidden', 'Not Found'], true)) {
            return null;
        }

        return $message;
    }
}
