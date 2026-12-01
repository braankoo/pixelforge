<?php

namespace App\Pixelforge;

use Illuminate\Http\Client\Response;
use RuntimeException;

class PixelforgeApiException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error') ?? [];
        $retryAfter = $response->header('Retry-After');

        return new self(
            status: $response->status(),
            errorCode: $error['code'] ?? 'unknown_error',
            message: $error['message'] ?? $response->body(),
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    public function isTemporary(): bool
    {
        return in_array($this->errorCode, ['overloaded', 'rate_limit_exceeded', 'concurrency_limit_exceeded'], true)
            || $this->status >= 500;
    }
}
