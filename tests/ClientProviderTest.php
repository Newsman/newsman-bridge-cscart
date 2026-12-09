<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart\Tests;

use Newsman\Bridge\CsCart\ClientProvider;
use Newsman\Bridge\CsCart\CsCartLogger;
use Newsman\Bridge\CsCart\Proxy;
use Newsman\Sdk\Exception\ApiException;
use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Exception\NewsmanException;
use Newsman\Sdk\Testing\MockTransport;
use PHPUnit\Framework\TestCase;
use Tygh\Registry;
use Tygh\Settings;

final class ClientProviderTest extends TestCase
{
    protected function setUp(): void
    {
        Registry::$values = [];
        Settings::$values = [];
        Settings::$instances = [];
        $GLOBALS['newsman_cscart_log'] = [];
    }

    private function provider(?MockTransport $transport = null, ?object $logger = null): ClientProvider
    {
        return new ClientProvider('my_addon', 'user_id', 'api_key', 'my-addon/1.2.0', $logger, $transport ?? new MockTransport());
    }

    public function testTheClientOfTheCurrentStorefrontUsesTheLoadedSettings(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => ' 7 ', 'addons.my_addon.api_key' => "abc\n"];
        $transport = new MockTransport();
        $transport->queueResult([['list_id' => '1000', 'list_name' => 'Shop', 'list_type' => 'newsletter']]);

        $lists = $this->provider($transport)->get()->list()->all();

        self::assertSame('Shop', $lists[0]['list_name']);
        $request = $transport->getLastRequest();
        self::assertSame('Bearer 7-abc', $request->getHeaders()['Authorization']);
        self::assertStringContainsString('my-addon/1.2.0', $request->getHeaders()['User-Agent']);
        self::assertSame([], Settings::$instances);
    }

    public function testAnotherStorefrontIsReadWithItsOwnCompany(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => '7', 'addons.my_addon.api_key' => 'abc'];
        Settings::$values[2] = ['my_addon.user_id' => '9', 'my_addon.api_key' => 'xyz'];
        $provider = $this->provider();

        self::assertSame('9-xyz', $provider->get(2)->getConfig()->getToken());
        self::assertSame(['area' => 'A', 'company_id' => 12, 'storefront_id' => 2], Settings::$instances[0]);
        self::assertNotSame($provider->get(), $provider->get(2));
    }

    public function testStorefrontsWithTheSameAccountShareAClient(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => '7', 'addons.my_addon.api_key' => 'abc'];
        Settings::$values[1] = ['my_addon.user_id' => '7', 'my_addon.api_key' => 'abc'];
        $provider = $this->provider();

        self::assertSame($provider->get(), $provider->get(1));
    }

    public function testAStorefrontWithoutCredentialsIsNotConfigured(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => '7'];
        $provider = $this->provider();

        self::assertFalse($provider->isConfigured());
        self::assertFalse($provider->isConfigured(3), 'A setting that does not exist comes back as false.');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('NewsMAN is not configured for this storefront.');
        $provider->get();
    }

    public function testOneCatchCoversMalformedCredentialsAndApiErrors(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => 'seven', 'addons.my_addon.api_key' => 'abc'];
        $provider = $this->provider();
        self::assertTrue($provider->isConfigured());

        $this->expectException(NewsmanException::class);
        $provider->get();
    }

    public function testTheProxyOfTheStoreBecomesCurlOptions(): void
    {
        self::assertSame([], Proxy::curlOptions());

        Registry::$values = ['settings.General.proxy_host' => 'proxy.example', 'settings.General.proxy_port' => ''];
        self::assertSame([CURLOPT_PROXY => 'proxy.example:3128'], Proxy::curlOptions());

        Registry::$values = [
            'settings.General.proxy_host' => 'proxy.example',
            'settings.General.proxy_port' => '8080',
            'settings.General.proxy_user' => 'shop',
            'settings.General.proxy_password' => 'secret',
        ];
        self::assertSame([CURLOPT_PROXY => 'proxy.example:8080', CURLOPT_PROXYUSERPWD => 'shop:secret'], Proxy::curlOptions());
    }

    public function testFailedCallsAreWrittenToTheCsCartLogs(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => '7', 'addons.my_addon.api_key' => 'abc'];
        $transport = new MockTransport();
        $transport->queueResult([]);
        $transport->queueError(132, 'Invalid list');

        $client = $this->provider($transport, new CsCartLogger())->get();
        $client->list()->all();
        self::assertSame([], $GLOBALS['newsman_cscart_log'], 'A call that worked is a debug line, below the default level.');

        try {
            $client->segment()->all(1000);
            self::fail('The API error was expected.');
        } catch (ApiException $exception) {
            self::assertCount(1, $GLOBALS['newsman_cscart_log']);
            $entry = $GLOBALS['newsman_cscart_log'][0];
            self::assertSame(['general', 'runtime'], [$entry['type'], $entry['action']]);
            self::assertStringStartsWith('[warning] NewsMAN API call segment.all failed with code 132: Invalid list', $entry['message']);
            self::assertStringNotContainsString('abc', $entry['message']);
        }
    }

    public function testTheLoggerRefusesAnUnknownLevel(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CsCartLogger('loud');
    }
}
