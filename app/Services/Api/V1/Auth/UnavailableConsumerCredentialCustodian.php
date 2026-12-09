<?php

namespace App\Services\Api\V1\Auth;

use App\Contracts\Api\V1\Auth\ConsumerCredentialCustodian;

final class UnavailableConsumerCredentialCustodian implements ConsumerCredentialCustodian
{
    public function store(string $consumerKey, string $plaintext, array $metadata): void
    {
        throw new \DomainException('EXTERNAL_CONSUMER_CUSTODY_UNAVAILABLE');
    }
}
