<?php

declare(strict_types=1);

namespace Newsman\Bridge\CsCart\Mapper;

use Newsman\Sdk\Exception\InvalidArgumentException;

/**
 * Turns a person of the store into the subscriber the SDK sends: the array
 * Helper\SubscriberImporter takes, also the values of subscriber.saveSubscribe.
 *
 *     $rows[] = (new SubscriberMapper())->toSubscriber(fn_get_user_info($userId));
 *     $rows[] = (new SubscriberMapper())->toSubscriber(fn_get_order_info($orderId));   // the buyer, also a guest
 *
 * Only the email and the names are copied. Add properties yourself:
 * $row + ['phone' => $user['phone']].
 */
final class SubscriberMapper
{
    /**
     * @param array<string, mixed> $row A user (fn_get_user_info(), a row of the users table) or an order
     *
     * @return array{email: string, firstname: string, lastname: string}
     *
     * @throws InvalidArgumentException When the row has no email
     */
    public function toSubscriber(array $row): array
    {
        $email = trim((string) ($row['email'] ?? ''));
        if ('' === $email) {
            throw new InvalidArgumentException('The CS-Cart row has no "email": pass a user or an order.');
        }

        return [
            'email' => $email,
            'firstname' => trim((string) ($row['firstname'] ?? '')),
            'lastname' => trim((string) ($row['lastname'] ?? '')),
        ];
    }
}
