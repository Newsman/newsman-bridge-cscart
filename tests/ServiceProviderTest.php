<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart\Tests;

use Newsman\Bridge\CsCart\ClientProvider;
use Newsman\Bridge\CsCart\ServiceProvider;
use Newsman\Sdk\ClientProviderInterface;
use Newsman\Sdk\Exception\ApiException;
use Newsman\Sdk\Exception\NewsmanException;
use Newsman\Sdk\Testing\MockTransport;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use Tygh\Registry;
use Tygh\Settings;

final class ServiceProviderTest extends TestCase
{
    protected function setUp(): void
    {
        Registry::$values = ['addons.my_addon.user_id' => '7', 'addons.my_addon.api_key' => 'abc'];
        Settings::$values = [];
        Settings::$instances = [];
        $GLOBALS['newsman_cscart_log'] = [];
    }

    public function testTheContainerGivesOneProviderForTheAddon(): void
    {
        $app = new Container();
        $app->register(new ServiceProvider('my_addon', 'my-addon/1.2.0', 'user_id', 'api_key', 'warning', new MockTransport()));

        self::assertSame('addons.my_addon.newsman', ServiceProvider::serviceId('my_addon'));
        $provider = $app['addons.my_addon.newsman'];

        self::assertInstanceOf(ClientProvider::class, $provider);
        self::assertInstanceOf(ClientProviderInterface::class, $provider);
        self::assertSame($provider, $app['addons.my_addon.newsman']);
        self::assertSame('7-abc', $provider->get()->getConfig()->getToken());
        self::assertStringContainsString('my-addon/1.2.0', $provider->get()->getConfig()->getUserAgent());
    }

    public function testTwoAddonsKeepTheirOwnProviders(): void
    {
        Registry::$values['addons.other_addon.newsman_user'] = '9';
        Registry::$values['addons.other_addon.newsman_key'] = 'xyz';

        $app = new Container();
        $app->register(new ServiceProvider('my_addon', 'my-addon/1.2.0', 'user_id', 'api_key', null, new MockTransport()));
        $app->register(new ServiceProvider('other_addon', 'other/2.0', 'newsman_user', 'newsman_key', null, new MockTransport()));

        self::assertSame('7-abc', $app['addons.my_addon.newsman']->get()->getConfig()->getToken());
        self::assertSame('9-xyz', $app['addons.other_addon.newsman']->get()->getConfig()->getToken());
    }

    public function testFailedCallsGoToTheCsCartLogUnlessSwitchedOff(): void
    {
        foreach (['warning' => 1, null => 0] as $level => $expected) {
            $GLOBALS['newsman_cscart_log'] = [];
            $transport = new MockTransport();
            $transport->queueError(132, 'Invalid list');
            $app = new Container();
            $app->register(new ServiceProvider('my_addon', 'my-addon/1.2.0', 'user_id', 'api_key', '' === $level ? null : $level, $transport));

            try {
                $app['addons.my_addon.newsman']->get()->segment()->all(1000);
                self::fail('The API error was expected.');
            } catch (ApiException $exception) {
                self::assertCount($expected, $GLOBALS['newsman_cscart_log']);
            }
        }
    }

    public function testAnUnknownLogLevelAndAnEmptyAddonAreRefusedAtOnce(): void
    {
        try {
            new ServiceProvider('my_addon', 'my-addon/1.2.0', 'user_id', 'api_key', 'loud');
            self::fail('An unknown log level was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('loud', $exception->getMessage());
        }

        $this->expectException(NewsmanException::class);
        new ServiceProvider('');
    }
}
