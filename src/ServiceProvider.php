<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart;

use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Http\TransportInterface;
use Pimple\Container;
use Pimple\ServiceProviderInterface;

/**
 * Puts the client provider of an add-on in the CS-Cart application container (Tygh::$app), the
 * way the add-ons of CS-Cart share their services.
 *
 *     // app/addons/my_addon/init.php
 *     Tygh::$app->register(new \Newsman\Bridge\CsCart\ServiceProvider('my_addon', 'my-addon/1.2.0'));
 *
 *     // Anywhere after that
 *     $client = Tygh::$app['addons.my_addon.newsman']->get();
 *
 * The provider is built the first time it is asked for, and once.
 */
final class ServiceProvider implements ServiceProviderInterface
{
    private string $addonId;

    private string $userAgentSuffix;

    private string $userIdSetting;

    private string $apiKeySetting;

    private ?string $logLevel;

    private ?TransportInterface $transport;

    /**
     * @param string      $addonId         The id of your add-on, as in its addon.xml
     * @param string      $userAgentSuffix Names your add-on in the calls, for example "my-addon/1.2.0"
     * @param string      $userIdSetting   The id of the add-on setting that holds the NewsMAN user id
     * @param string      $apiKeySetting   The id of the add-on setting that holds the NewsMAN API key
     * @param string|null $logLevel        The lowest level written to the CS-Cart logs ("warning":
     *                                     failed calls only; "debug": every call); null to log nothing
     */
    public function __construct(
        string $addonId,
        string $userAgentSuffix = 'cs-cart',
        string $userIdSetting = 'user_id',
        string $apiKeySetting = 'api_key',
        ?string $logLevel = 'warning',
        ?TransportInterface $transport = null
    ) {
        if ('' === $addonId) {
            throw new InvalidArgumentException('The id of the add-on cannot be empty.');
        }
        // An unknown level is refused now, not when the first call is logged.
        if (null !== $logLevel) {
            new CsCartLogger($logLevel);
        }

        $this->addonId = $addonId;
        $this->userAgentSuffix = $userAgentSuffix;
        $this->userIdSetting = $userIdSetting;
        $this->apiKeySetting = $apiKeySetting;
        $this->logLevel = $logLevel;
        $this->transport = $transport;
    }

    /**
     * The name of the provider in the container: "addons.<add-on id>.newsman".
     */
    public static function serviceId(string $addonId): string
    {
        return 'addons.' . $addonId . '.newsman';
    }

    public function register(Container $app): void
    {
        $addonId = $this->addonId;
        $userAgentSuffix = $this->userAgentSuffix;
        $userIdSetting = $this->userIdSetting;
        $apiKeySetting = $this->apiKeySetting;
        $logLevel = $this->logLevel;
        $transport = $this->transport;

        $app[self::serviceId($addonId)] = static function () use ($addonId, $userAgentSuffix, $userIdSetting, $apiKeySetting, $logLevel, $transport): ClientProvider {
            return new ClientProvider(
                $addonId,
                $userIdSetting,
                $apiKeySetting,
                $userAgentSuffix,
                null === $logLevel ? null : new CsCartLogger($logLevel),
                $transport
            );
        };
    }
}
