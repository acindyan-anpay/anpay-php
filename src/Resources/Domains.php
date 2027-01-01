<?php

namespace Acindyan\Anpay\Resources;

use Acindyan\Anpay\Anpay;

/**
 * Domain proof (the business's Verification › 4. Domains). Serve `proof` at `path` on each
 * domain (https://<domain>/.well-known/anpay-verify.txt), then call check(): anpay fetches it.
 */
final class Domains
{
    public function __construct(private readonly Anpay $client) {}

    /**
     * The code to serve and the state of this site's domains.
     *
     * @return array{proof: string, path: string, domains: list<array{domain: string, verified: bool, method: ?string, checked_at: ?string, error: ?string}>}
     */
    public function verification(): array
    {
        return $this->client->request('GET', 'v1/domains');
    }

    /**
     * Asks anpay to check this site's domains that aren't verified yet (or only $domain).
     *
     * @return array{proof: string, path: string, domains: list<array{domain: string, verified: bool, method: ?string, checked_at: ?string, error: ?string}>}
     */
    public function check(?string $domain = null): array
    {
        return $this->client->request('POST', 'v1/domains/check', $domain === null ? [] : ['domain' => $domain]);
    }
}
