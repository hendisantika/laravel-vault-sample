<?php

namespace App\Services\Vault;

interface VaultAuthenticator
{
    /**
     * Return a usable Vault client token, authenticating and caching as needed.
     */
    public function token(): string;

    /**
     * Force re-authentication (e.g. after a 403) and return a fresh token.
     */
    public function refresh(): string;
}
