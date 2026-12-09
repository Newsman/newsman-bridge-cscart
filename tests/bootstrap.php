<?php

declare(strict_types=1);

/*
 * Stand-ins for what the bridge calls in CS-Cart: Tygh\Registry::get(), Tygh\Settings,
 * db_get_field() and fn_log_event(). A test fills Registry::$values and Settings::$values and
 * reads $GLOBALS['newsman_cscart_log'].
 */

namespace Tygh {
    final class Registry
    {
        /** @var array<string, mixed> */
        public static array $values = [];

        /**
         * @return mixed
         */
        public static function get(string $key)
        {
            return self::$values[$key] ?? null;
        }
    }

    final class Settings
    {
        /** @var array<int, array<string, mixed>> Add-on settings by storefront id */
        public static array $values = [];

        /** @var list<array<string, mixed>> The parameters every instance was asked with */
        public static array $instances = [];

        /**
         * @param array<string, mixed> $params
         */
        public static function instance(array $params = []): self
        {
            self::$instances[] = $params;

            return new self();
        }

        /**
         * @return mixed
         */
        public function getValue(string $name, string $section, ?int $companyId = null, ?int $storefrontId = null)
        {
            return self::$values[(int) $storefrontId][$section . '.' . $name] ?? false;
        }
    }
}

namespace {
    require dirname(__DIR__) . '/vendor/autoload.php';

    /**
     * @return mixed
     */
    function db_get_field(string $query, int $storefrontId)
    {
        // Storefront 2 belongs to company 12, the others to company 1.
        return 2 === $storefrontId ? '12' : '1';
    }

    /**
     * @param array<string, mixed> $data
     */
    function fn_log_event(string $type, string $action, array $data = []): bool
    {
        $GLOBALS['newsman_cscart_log'][] = ['type' => $type, 'action' => $action, 'message' => $data['message'] ?? null];

        return true;
    }
}
