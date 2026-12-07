<?php

declare(strict_types=1);

namespace Middag\WpBoilerplate\Tests\Unit\Integration\RemoteCatalog;

use Middag\Framework\Kernel\Contract\ConfigResolverInterface;
use Middag\WpBoilerplate\Integration\RemoteCatalog\RemoteCatalogClient;
use Middag\WpBoilerplate\Integration\RemoteCatalog\RemoteCatalogConfigResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Brain\Monkey\Functions\when;
use function Brain\Monkey\setUp;
use function Brain\Monkey\tearDown;

/**
 * The client against Symfony's MockHttpClient: the HTTP port is injected, so
 * no WordPress function stands in for the transport.
 */
#[CoversClass(RemoteCatalogClient::class)]
final class RemoteCatalogClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        setUp();

        when('get_option')->justReturn(false);
    }

    protected function tearDown(): void
    {
        tearDown();
        parent::tearDown();
    }

    public function testFetchWidgetNamesMapsTheResponseAndSendsABearerToken(): void
    {
        $response = new MockResponse('[{"name":"Alpha"},{"name":"Beta"},{"nope":"skip"}]', ['response_headers' => ['Content-Type' => 'application/json']]);
        $http = new MockHttpClient($response);

        self::assertSame(['Alpha', 'Beta'], $this->client($http, 'https://api.test/', 'tok')->fetchWidgetNames());
        self::assertSame('GET', $response->getRequestMethod());
        self::assertSame('https://api.test/widgets', $response->getRequestUrl());
        self::assertContains('Authorization: Bearer tok', $response->getRequestOptions()['headers']);
    }

    public function testSendsNoAuthorizationWithoutAnApiKey(): void
    {
        $response = new MockResponse('[]');

        $this->client(new MockHttpClient($response), 'https://api.test', '')->fetchWidgetNames();

        foreach ($response->getRequestOptions()['headers'] as $header) {
            self::assertStringStartsNotWith('Authorization:', $header);
        }
    }

    public function testReturnsEmptyOnANonSuccessfulResponse(): void
    {
        $http = new MockHttpClient(new MockResponse('[{"name":"Alpha"}]', ['http_code' => 503]));

        self::assertSame([], $this->client($http, 'https://api.test', 'tok')->fetchWidgetNames());
    }

    public function testNeverThrowsOnInvalidJson(): void
    {
        $http = new MockHttpClient(new MockResponse('not-json'));

        self::assertSame([], $this->client($http, 'https://api.test', 'tok')->fetchWidgetNames());
    }

    public function testNeverThrowsOnATransportFailure(): void
    {
        $http = new MockHttpClient(static fn (): never => throw new TransportException('refused'));

        self::assertSame([], $this->client($http, 'https://api.test', 'tok')->fetchWidgetNames());
    }

    public function testDoesNotCallTheApiWhenUnconfigured(): void
    {
        $http = new MockHttpClient([]);

        $client = $this->client($http, '', '');

        self::assertFalse($client->isConfigured());
        self::assertSame([], $client->fetchWidgetNames());
        self::assertSame(0, $http->getRequestsCount(), 'no HTTP request is made without a base URL');
    }

    private function client(MockHttpClient $http, string $baseUrl, string $apiKey): RemoteCatalogClient
    {
        $config = new readonly class($baseUrl, $apiKey) implements ConfigResolverInterface {
            public function __construct(
                private string $baseUrl,
                private string $apiKey,
            ) {}

            public function get(string $key, ?string $entitySlug = null, string $default = ''): string
            {
                return match ($key) {
                    'remotecatalog_baseurl' => $this->baseUrl,
                    'remotecatalog_apikey' => $this->apiKey,
                    default => $default,
                };
            }

            public function has(string $key, ?string $entitySlug = null): bool
            {
                return $this->get($key) !== '';
            }
        };

        return new RemoteCatalogClient($http, new RemoteCatalogConfigResolver($config));
    }
}
