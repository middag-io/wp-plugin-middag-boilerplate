<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Integration\RemoteCatalog;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The concrete transport: talks to the remote catalog through the HTTP port
 * the plugin's container injects, Symfony's `HttpClientInterface`. No
 * third-party SDK and no `new` of a client.
 *
 * The adapter binds the port to the framework's guarded client over
 * WordPress's HTTP API, so a request honours the site's proxy
 * (`WP_PROXY_*`) and filters, and a private or cloud metadata destination is
 * refused unless the site allows the host with
 * `http_request_host_is_external`.
 *
 * A discovered service: discovery aliases {@see RemoteCatalogClientInterface}
 * to it (its only implementation) and autowires the port and the
 * {@see RemoteCatalogConfigResolver}.
 *
 * Never throws: a transport, status or JSON failure degrades to an empty
 * result, honouring the {@see RemoteCatalogClientInterface} contract.
 */
final readonly class RemoteCatalogClient implements RemoteCatalogClientInterface
{
    private const float TIMEOUT_SECONDS = 20.0;

    public function __construct(
        private HttpClientInterface $http,
        private RemoteCatalogConfigResolver $config,
    ) {}

    public function isConfigured(): bool
    {
        return $this->config->isConfigured();
    }

    public function fetchWidgetNames(): array
    {
        if (!$this->config->isConfigured()) {
            return [];
        }

        $options = ['timeout' => self::TIMEOUT_SECONDS];
        $apiKey = $this->config->apiKey();
        if ($apiKey !== '') {
            $options['auth_bearer'] = $apiKey;
        }

        try {
            // toArray() throws on a status of 300 or more and on a body that
            // is not a JSON array.
            $rows = $this->http->request('GET', rtrim($this->config->baseUrl(), '/') . '/widgets', $options)->toArray();
        } catch (ExceptionInterface) {
            return [];
        }

        $names = [];
        foreach ($rows as $row) {
            if (\is_array($row) && isset($row['name']) && \is_string($row['name'])) {
                $names[] = $row['name'];
            }
        }

        return $names;
    }
}
