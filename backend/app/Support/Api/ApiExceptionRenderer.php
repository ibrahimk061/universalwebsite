<?php

namespace App\Support\Api;

use App\Http\Middleware\AssignRequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders any exception on an API route as:
 * { "error": { "code", "message", "fields"?, "request_id" } }
 *
 * Stack traces and internal messages are never included for 5xx errors.
 */
final class ApiExceptionRenderer
{
    private const CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        419 => 'session_expired',
        422 => 'validation_failed',
        429 => 'rate_limited',
    ];

    public static function render(Throwable $e, Request $request): JsonResponse
    {
        $status = self::status($e);
        $error = [
            'code' => self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'error'),
            'message' => self::message($e, $status),
        ];

        if ($e instanceof ValidationException) {
            $error['fields'] = $e->errors();
        }
        if ($e instanceof ApiProblem) {
            $error['code'] = $e->errorCode;
            if ($e->details !== []) {
                $error['details'] = $e->details;
            }
        }

        $error['request_id'] = $request->attributes->get(AssignRequestId::ATTRIBUTE);

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return new JsonResponse(['error' => $error], $status, $headers);
    }

    private static function status(Throwable $e): int
    {
        return match (true) {
            $e instanceof ValidationException => 422,
            $e instanceof AuthenticationException => 401,
            $e instanceof AuthorizationException => 403,
            $e instanceof ModelNotFoundException => 404,
            $e instanceof ThrottleRequestsException => 429,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
    }

    private static function message(Throwable $e, int $status): string
    {
        if ($status >= 500) {
            return 'Something went wrong. Please try again.';
        }

        return match ($status) {
            401 => 'Please sign in to continue.',
            403 => 'You are not allowed to do this.',
            404 => 'The requested resource was not found.',
            422 => 'The given data was invalid.',
            429 => 'Too many requests. Please wait and try again.',
            default => $e->getMessage() !== '' ? $e->getMessage() : 'The request could not be completed.',
        };
    }
}
