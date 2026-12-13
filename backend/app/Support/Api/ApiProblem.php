<?php

namespace App\Support\Api;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A business-rule refusal with a stable machine code, e.g.
 * 409 item_unavailable. Rendered by ApiExceptionRenderer.
 */
final class ApiProblem extends HttpException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($status, $message);
    }
}
