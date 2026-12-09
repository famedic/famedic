<?php

namespace App\Contracts\Api\V1\Auth;

interface ConsumerCredentialCustodian
{
    /**
     * Store the plaintext machine credential without returning or logging it.
     * Implementations must write directly to the approved secret manager.
     */
    public function store(string $consumerKey, string $plaintext, array $metadata): void;
}
