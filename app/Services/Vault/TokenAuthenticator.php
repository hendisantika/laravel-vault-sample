<?php

namespace App\Services\Vault;

/**
 * Authenticates using a static, pre-issued Vault token.
 */
class TokenAuthenticator implements VaultAuthenticator
{
    public function __construct(private string $token) {}

    public function token(): string
    {
        return $this->token;
    }

    public function refresh(): string
    {
        // A static token cannot be renewed; return it as-is.
        return $this->token;
    }
}
