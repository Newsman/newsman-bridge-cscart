<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart\Tests;

use Newsman\Bridge\CsCart\Mapper\OrderMapper;
use Newsman\Bridge\CsCart\Mapper\SubscriberMapper;
use Newsman\Sdk\Exception\InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * The mappers against an array in the shape fn_get_order_info() returns.
 */
final class MapperTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function orderInfo(): array
    {
        return [
            'order_id' => '1042',
            'email' => 'john@x.ro',
            'firstname' => 'John',
            'lastname' => 'Doe',
            'phone' => '0700000000',
            'b_phone' => '0723123456',
            'status' => 'P',
            'timestamp' => (string) mktime(14, 30, 0, 12, 6, 2026),
            'discount' => '4.00',
            'subtotal_discount' => '6.00',
            'shipping_cost' => '15.00',
            'total' => '99.97',
            'coupons' => ['WELCOME' => [12], 'VIP' => [13]],
            'products' => [
                '111' => ['product_id' => '23', 'amount' => '3', 'price' => '24.99'],
                '222' => ['product_id' => '40', 'amount' => '1', 'price' => '20.00'],
            ],
        ];
    }

    public function testAnOrderIsCopiedWithItsProductsAndAmounts(): void
    {
        self::assertSame([
            'order_no' => '1042',
            'email' => 'john@x.ro',
            'firstname' => 'John',
            'lastname' => 'Doe',
            'phone' => '0723123456',
            'discount' => 10.0,
            'discount_code' => 'WELCOME,VIP',
            'status' => 'payment',
            'created_at' => '2026-12-06 14:30:00',
            'shipping' => 15.0,
            'fees' => 0,
            'total' => 99.97,
            'currency' => 'RON',
            'products' => [
                ['id' => '23', 'quantity' => 3, 'price' => 24.99, 'variation_code' => ''],
                ['id' => '40', 'quantity' => 1, 'price' => 20.0, 'variation_code' => ''],
            ],
        ], (new OrderMapper('RON'))->toOrder(self::orderInfo())->toArray());
    }

    public function testThePhoneOfTheProfileIsUsedWithoutABillingPhoneAndAnUnknownStatusKeepsItsLetter(): void
    {
        $details = (new OrderMapper('EUR'))->toOrder(['b_phone' => '', 'status' => 'Y', 'discount' => 0, 'subtotal_discount' => 0, 'coupons' => []] + self::orderInfo())->toDetails();

        self::assertSame('0700000000', $details['phone']);
        self::assertSame('status_y', $details['status']);
        self::assertArrayNotHasKey('discount', $details);
    }

    public function testAnArrayThatIsNotAnOrderIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new OrderMapper('RON'))->toOrder(['email' => 'john@x.ro']);
    }

    public function testAUserOrAnOrderAsASubscriber(): void
    {
        $mapper = new SubscriberMapper();

        self::assertSame(['email' => 'john@x.ro', 'firstname' => 'John', 'lastname' => 'Doe'], $mapper->toSubscriber(self::orderInfo()));
        self::assertSame(['email' => 'ana@x.ro', 'firstname' => 'Ana', 'lastname' => ''], $mapper->toSubscriber(['user_id' => '7', 'email' => ' ana@x.ro ', 'firstname' => 'Ana']));
    }

    public function testARowWithoutAnEmailIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SubscriberMapper())->toSubscriber(['firstname' => 'Ana']);
    }
}
