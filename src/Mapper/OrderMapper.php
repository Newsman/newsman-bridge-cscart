<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart\Mapper;

use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Remarketing\Order;

/**
 * Turns a CS-Cart order into the order object of the SDK:
 *
 *     $order = (new OrderMapper())->toOrder(fn_get_order_info($orderId));
 *     (new OrderSync($client))->saveOrder($listId, $order);
 *
 * What is copied: the order id, the email and names, the billing phone (else the phone of the
 * profile), one product per order line (product id, quantity, price), the shipping cost, the
 * discounts with the coupon codes, the total, the status and the date. CS-Cart keeps the
 * amounts of an order in the primary currency of the store, so that is the currency sent.
 * The same in CS-Cart and in Multi-Vendor.
 */
final class OrderMapper
{
    /** The order statuses CS-Cart ships with, and the word sent for each. */
    private const STATUS_WORDS = [
        'P' => 'payment',
        'C' => 'complete',
        'O' => 'pending',
        'F' => 'payment_error',
        'D' => 'canceled',
        'B' => 'pending',
        'I' => 'canceled',
        'N' => 'new',
    ];

    private ?string $currency;

    /**
     * @param string|null $currency The currency of the amounts; null for the primary currency of the store
     */
    public function __construct(?string $currency = null)
    {
        $this->currency = $currency;
    }

    /**
     * @param array<string, mixed> $order What fn_get_order_info() returned
     *
     * @throws InvalidArgumentException When the array is not an order
     */
    public function toOrder(array $order): Order
    {
        if (!isset($order['order_id']) || '' === (string) $order['order_id']) {
            throw new InvalidArgumentException('The CS-Cart order has no "order_id": pass what fn_get_order_info() returned.');
        }

        $phone = trim((string) ($order['b_phone'] ?? ''));
        $mapped = Order::create((string) $order['order_id'])
            ->customer(
                (string) ($order['email'] ?? ''),
                (string) ($order['firstname'] ?? ''),
                (string) ($order['lastname'] ?? ''),
                '' !== $phone ? $phone : trim((string) ($order['phone'] ?? ''))
            )
            ->shipping(round((float) ($order['shipping_cost'] ?? 0), 2))
            ->total(round((float) ($order['total'] ?? 0), 2), $this->currency ?? (defined('CART_PRIMARY_CURRENCY') ? (string) constant('CART_PRIMARY_CURRENCY') : ''));

        // "discount" is what the catalog promotions took off the products, "subtotal_discount"
        // what the cart promotions and coupons took off the order.
        $discount = abs((float) ($order['discount'] ?? 0)) + abs((float) ($order['subtotal_discount'] ?? 0));
        $codes = is_array($order['coupons'] ?? null) ? array_map('strval', array_keys($order['coupons'])) : [];
        if ($discount > 0 || [] !== $codes) {
            $mapped->discount(round($discount, 2), [] === $codes ? null : implode(',', $codes));
        }
        $status = $this->status((string) ($order['status'] ?? ''));
        if ('' !== $status) {
            $mapped->status($status);
        }
        if (!empty($order['timestamp'])) {
            // In the time zone PHP runs in, which CS-Cart sets to the one of the store.
            $mapped->createdAt(date('Y-m-d H:i:s', (int) $order['timestamp']));
        }

        foreach ((array) ($order['products'] ?? []) as $line) {
            $quantity = (int) ($line['amount'] ?? 0);
            if ($quantity <= 0 || !isset($line['product_id'])) {
                continue;
            }
            $mapped->addProduct((string) $line['product_id'], $quantity, round((float) ($line['price'] ?? 0), 2));
        }

        return $mapped;
    }

    private function status(string $code): string
    {
        if ('' === $code) {
            return '';
        }
        if (isset(self::STATUS_WORDS[$code])) {
            return self::STATUS_WORDS[$code];
        }

        // A status the store added: its name, in lower case with underscores.
        $name = '';
        if (function_exists('fn_get_simple_statuses')) {
            $names = (array) fn_get_simple_statuses('O');
            $name = (string) ($names[$code] ?? '');
        }
        $lower = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', $lower), '_');

        return '' !== $slug ? $slug : 'status_' . strtolower($code);
    }
}
