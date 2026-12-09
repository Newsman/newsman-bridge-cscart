<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart;

/**
 * Writes what the NewsMAN client logs to the CS-Cart logs (Administration > Logs, type
 * "General", action "Runtime"), through fn_log_event().
 *
 *     $provider = new ClientProvider('my_addon', 'user_id', 'api_key', 'my-addon/1.2.0', new CsCartLogger());
 *
 * CS-Cart drops the entry when runtime errors are switched off in Settings > Logging. The logs
 * are a database table: keep the default level unless you are looking for a problem. The client
 * never logs the API key or the parameters of a call.
 */
final class CsCartLogger
{
    private const LEVELS = [
        'debug' => 0,
        'info' => 1,
        'notice' => 2,
        'warning' => 3,
        'error' => 4,
        'critical' => 5,
        'alert' => 6,
        'emergency' => 7,
    ];

    private int $minLevel;

    /**
     * @param string $minLevel The lowest level that is written: "warning" keeps failed calls only,
     *                         "debug" writes every call
     */
    public function __construct(string $minLevel = 'warning')
    {
        if (!isset(self::LEVELS[$minLevel])) {
            throw new \InvalidArgumentException(sprintf('Unknown log level "%s".', $minLevel));
        }

        $this->minLevel = self::LEVELS[$minLevel];
    }

    /**
     * @param mixed                $level
     * @param mixed                $message
     * @param array<string, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $level = is_scalar($level) ? strtolower((string) $level) : '';
        if ((self::LEVELS[$level] ?? self::LEVELS['error']) < $this->minLevel) {
            return;
        }

        $message = is_scalar($message) || (is_object($message) && method_exists($message, '__toString')) ? (string) $message : '';
        $rest = [];
        foreach ($context as $key => $value) {
            $placeholder = '{' . $key . '}';
            if (false !== strpos($message, $placeholder) && (is_scalar($value) || null === $value)) {
                $message = str_replace($placeholder, (string) $value, $message);
            } elseif (is_scalar($value) || null === $value) {
                $rest[$key] = $value;
            }
        }

        $line = '[' . ('' === $level ? 'error' : $level) . '] ' . $message;
        if ([] !== $rest) {
            $line .= ' ' . json_encode($rest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        fn_log_event('general', 'runtime', ['message' => $line]);
    }
}
