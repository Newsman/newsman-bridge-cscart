<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart;

use Tygh\Registry;

/**
 * The proxy of the store (Settings > General > Proxy server) as options for the SDK's cURL
 * transport, set the way CS-Cart's own HTTP client sets them.
 *
 *     $transport = new \Newsman\Sdk\Http\CurlTransport(\Newsman\Bridge\CsCart\Proxy::curlOptions());
 */
final class Proxy
{
    /**
     * @return array<int, mixed> Empty when the store has no proxy
     */
    public static function curlOptions(): array
    {
        $host = self::setting('proxy_host');
        if ('' === $host) {
            return [];
        }

        $port = self::setting('proxy_port');
        $options = [CURLOPT_PROXY => $host . ':' . ('' === $port ? '3128' : $port)];

        $user = self::setting('proxy_user');
        if ('' !== $user) {
            $password = self::setting('proxy_password');
            $options[CURLOPT_PROXYUSERPWD] = $user . ('' === $password ? '' : ':' . $password);
        }

        return $options;
    }

    private static function setting(string $name): string
    {
        $value = Registry::get('settings.General.' . $name);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
