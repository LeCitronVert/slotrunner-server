<?php

namespace App\Http;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** An error the game knows how to explain. The codes are part of the API: docs/API.md. */
final class ApiError extends HttpException
{
    public function __construct(public readonly string $errorCode, int $status = 400, array $headers = [])
    {
        parent::__construct($status, $errorCode, null, $headers);
    }
}
