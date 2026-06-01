<?php

namespace App\Services\Vault;

use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

class VaultException extends RuntimeException
{
    public static function fromResponse(string $operation, string $path, Response $response): self
    {
        return new self(sprintf(
            'Vault %s failed for path [%s]: HTTP %d %s',
            $operation,
            $path,
            $response->status(),
            trim($response->body()),
        ));
    }

    public static function connectionFailed(string $operation, string $path, Throwable $previous): self
    {
        return new self(sprintf(
            'Could not reach Vault while attempting to %s path [%s]: %s',
            $operation,
            $path,
            $previous->getMessage(),
        ), 0, $previous);
    }
}
