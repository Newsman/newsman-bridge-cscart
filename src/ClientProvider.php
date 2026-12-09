<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart;

use Newsman\Sdk\Client;
use Newsman\Sdk\ClientProviderInterface;
use Newsman\Sdk\Config;
use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Http\CurlTransport;
use Newsman\Sdk\Http\TransportInterface;
use Tygh\Registry;
use Tygh\Settings;

/**
 * Gives the NewsMAN API client of a storefront, built from the settings of a CS-Cart add-on
 * (the ones declared in its addon.xml).
 *
 *     $provider = new \Newsman\Bridge\CsCart\ClientProvider('my_addon');
 *     $lists = $provider->get()->list()->all();
 *
 * The calls go through the proxy of the store (Settings > General), when one is set.
 */
final class ClientProvider implements ClientProviderInterface
{
    private string $addonId;

    private string $userIdSetting;

    private string $apiKeySetting;

    private string $userAgentSuffix;

    private ?object $logger;

    private ?TransportInterface $transport;

    /** @var array<string, Client> */
    private array $clients = [];

    /** @var array<int, int> Storefront id => company id */
    private array $companies = [];

    /**
     * @param string      $addonId         The id of your add-on (the directory name under app/addons)
     * @param string      $userIdSetting   The add-on setting that holds the NewsMAN user id
     * @param string      $apiKeySetting   The add-on setting that holds the NewsMAN API key
     * @param string      $userAgentSuffix Names your add-on in the calls, for example "my-addon/1.2.0"
     * @param object|null $logger          Any object with a log($level, $message, array $context) method,
     *                                     for example a CsCartLogger
     * @param TransportInterface|null $transport Null for cURL through the proxy of the store
     */
    public function __construct(
        string $addonId,
        string $userIdSetting = 'user_id',
        string $apiKeySetting = 'api_key',
        string $userAgentSuffix = 'cs-cart',
        ?object $logger = null,
        ?TransportInterface $transport = null
    ) {
        $this->addonId = $addonId;
        $this->userIdSetting = $userIdSetting;
        $this->apiKeySetting = $apiKeySetting;
        $this->userAgentSuffix = $userAgentSuffix;
        $this->logger = $logger;
        $this->transport = $transport;
    }

    /**
     * Whether the storefront has both the user id and the API key.
     *
     * @param int|null $storefrontId Null for the storefront of the current request
     */
    public function isConfigured($storefrontId = null): bool
    {
        $storefrontId = self::storefrontId($storefrontId);

        return '' !== $this->setting($this->userIdSetting, $storefrontId) && '' !== $this->setting($this->apiKeySetting, $storefrontId);
    }

    /**
     * @param int|null $storefrontId Null for the storefront of the current request (the settings
     *                               CS-Cart already loaded); a storefront id reads the settings of
     *                               that storefront
     *
     * @throws InvalidArgumentException When the storefront has no NewsMAN credentials, or they are
     *                                  malformed. It is a NewsmanException, so one catch covers it
     *                                  and the API errors.
     */
    public function get($storefrontId = null): Client
    {
        $storefrontId = self::storefrontId($storefrontId);
        $userId = $this->setting($this->userIdSetting, $storefrontId);
        $apiKey = $this->setting($this->apiKeySetting, $storefrontId);
        if ('' === $userId || '' === $apiKey) {
            throw new InvalidArgumentException('NewsMAN is not configured for this storefront.');
        }

        // Storefronts that share an account share a client.
        $cacheKey = hash('sha256', $userId . '-' . $apiKey);
        if (!isset($this->clients[$cacheKey])) {
            if (null === $this->transport) {
                $this->transport = new CurlTransport(Proxy::curlOptions());
            }
            $this->clients[$cacheKey] = new Client(
                Config::fromCredentials($userId, $apiKey)->withUserAgentSuffix($this->userAgentSuffix),
                $this->transport,
                $this->logger
            );
        }

        return $this->clients[$cacheKey];
    }

    /**
     * @param mixed $storefrontId
     */
    private static function storefrontId($storefrontId): ?int
    {
        if (null === $storefrontId || is_int($storefrontId)) {
            return $storefrontId;
        }
        if (is_string($storefrontId) && ctype_digit($storefrontId)) {
            return (int) $storefrontId;
        }

        throw new InvalidArgumentException('The storefront must be given as a storefront id (a whole number), or null for the storefront of the request.');
    }

    private function setting(string $name, ?int $storefrontId): string
    {
        if (null === $storefrontId) {
            $value = Registry::get('addons.' . $this->addonId . '.' . $name);

            return is_scalar($value) ? trim((string) $value) : '';
        }

        if (!isset($this->companies[$storefrontId])) {
            $this->companies[$storefrontId] = (int) db_get_field(
                'SELECT company_id FROM ?:storefronts_companies WHERE storefront_id = ?i LIMIT 1',
                $storefrontId
            );
        }
        $companyId = $this->companies[$storefrontId];

        // The instance must be made for that storefront: a company id given to getValue() alone
        // is ignored when the settings of the request belong to another company.
        $value = Settings::instance([
            'area' => 'A',
            'company_id' => $companyId,
            'storefront_id' => $storefrontId,
        ])->getValue($name, $this->addonId, $companyId, $storefrontId);

        return is_scalar($value) && false !== $value ? trim((string) $value) : '';
    }
}
