<?php

namespace Acindyan\Anpay\Resources;

use Acindyan\Anpay\Anpay;

/** For anpay's own plugins: update checks with single-use download links. */
final class Plugins
{
    public function __construct(private readonly Anpay $client) {}

    /**
     * The newest version of an anpay plugin for this business. With an update, `download_url`
     * works once and for a few minutes: call again for a new link each time you install.
     *
     * @return array{product: string, latest: ?array, update_available: bool, download_url: ?string, download_expires_at: ?string,
     *               pro: array{available: bool, active: bool, until: ?string, upgrade_url: ?string}}
     */
    public function updates(string $product, string $version, string $edition = 'free'): array
    {
        return $this->client->request('GET', 'v1/plugins/updates', null, null, ['product' => $product, 'version' => $version, 'edition' => $edition]);
    }
}
