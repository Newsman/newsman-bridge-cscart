# NewsMAN PHP SDK in CS-Cart

For authors of CS-Cart add-ons that call NewsMAN. Three things:

1. `Newsman\Bridge\CsCart\ClientProvider`: the API client of a storefront, built from the settings of
   your add-on (the ones declared in its `addon.xml`). Each storefront can have its own
   NewsMAN account.
2. `Newsman\Bridge\CsCart\Proxy`: the calls go through the proxy of the store (Settings > General),
   when one is set. The provider does this on its own.
3. `Newsman\Bridge\CsCart\CsCartLogger`: the failed calls of the client, written to Administration >
   Logs.

```sh
composer require newsman/newsman-sdk-php newsman/newsman-bridge-cscart
```

Ship `vendor/` inside your add-on and load `vendor/autoload.php` from its `init.php`.

```php
use Newsman\Bridge\CsCart\ClientProvider;
use Newsman\Bridge\CsCart\CsCartLogger;
use Newsman\Sdk\Exception\NewsmanException;

$provider = new ClientProvider(
    'my_addon',                             // the id of your add-on
    'user_id',                              // the names of its two settings
    'api_key',
    'my-addon/1.2.0',
    new CsCartLogger()
);

try {
    $provider->get()->subscriber()->saveSubscribe($listId, $email, $firstname, $lastname, $ip, null);
} catch (NewsmanException $exception) {
    // Never let a NewsMAN outage, or a storefront that is not configured, break the checkout.
}
```

- `get()` gives the client of the storefront of the current request (the settings CS-Cart
  already loaded). `get(2)` reads the settings of storefront 2, for work that crosses
  storefronts: a cron job, the admin panel. A storefront id that does not exist gets the value
  that is not tied to a storefront.
- `isConfigured()` / `isConfigured(2)` tell whether the storefront has both values, without a
  call to NewsMAN.
- `CsCartLogger` writes failed calls only, as type "General", action "Runtime". CS-Cart drops
  them when runtime errors are switched off in Settings > Logging. Pass `'debug'` to write every
  call, only while you look for a problem: the logs are a database table. The API key and the
  parameters of a call are never logged.
- To use the proxy with a client you build yourself:
  `new \Newsman\Sdk\Http\CurlTransport(\Newsman\Bridge\CsCart\Proxy::curlOptions())`.

## The provider as a service (dependency injection the CS-Cart way)

CS-Cart keeps shared objects in its application container, `Tygh::$app` (Pimple), and add-ons
add theirs with a service provider in `init.php`. This package has one ready:

```php
// app/addons/my_addon/init.php
require_once __DIR__ . '/vendor/autoload.php';

Tygh::$app->register(new \Newsman\Bridge\CsCart\ServiceProvider(
    'my_addon',                             // the id of your add-on
    'my-addon/1.2.0'                        // names it in the API calls
));

// Anywhere after that: controllers, hooks, schemas, your own classes
$client = Tygh::$app['addons.my_addon.newsman']->get();
```

- The service is named `addons.<add-on id>.newsman`, as CS-Cart names the services of its own
  add-ons, so two add-ons never share one. `ServiceProvider::serviceId('my_addon')` gives the
  name.
- The provider is built the first time it is asked for, and once.
- Further arguments, in order: the ids of the two settings (`user_id`, `api_key`), the lowest
  log level (`'warning'`; `null` to log nothing), a transport.
- What you get implements `Newsman\Sdk\ClientProviderInterface`: type a parameter with the
  interface in code that should also run outside CS-Cart.

Tested with CS-Cart 4.20 and 4.21 (several storefronts) and Multi-Vendor 4.22 (several
storefronts and vendors), PHP 8.2. The proxy options are built the way CS-Cart's own HTTP
client builds them.

In Multi-Vendor the account belongs to a storefront, as in CS-Cart, never to a vendor: the
vendors of a marketplace share the NewsMAN account of the storefront they sell on. Declare
the settings of your add-on with `edition_type="ROOT,STOREFRONT"` in `addon.xml` to let each
storefront have its own values, in both products.

## Orders and customers for NewsMAN

Two small classes copy CS-Cart's own arrays into what the SDK sends, so an add-on does not
write that code again. They are the same in CS-Cart and in Multi-Vendor.

```php
use Newsman\Bridge\CsCart\Mapper\OrderMapper;
use Newsman\Bridge\CsCart\Mapper\SubscriberMapper;
use Newsman\Sdk\Helper\OrderSync;

$order = (new OrderMapper())->toOrder(fn_get_order_info($orderId));   // Newsman\Sdk\Remarketing\Order
(new OrderSync($client))->saveOrder($listId, $order);

$row = (new SubscriberMapper())->toSubscriber(fn_get_user_info($userId));   // or an order: its buyer
// ['email' => ..., 'firstname' => ..., 'lastname' => ...]
```

- The order: order id, the email and names, the billing phone (else the phone of the
  profile), one product per order line (the product id, the quantity, the price), the
  shipping cost, the discounts (of the catalog and of the cart together) with the coupon
  codes, the total, the date.
- The currency is the primary currency of the store, the one CS-Cart keeps the amounts of an
  order in; `new OrderMapper('EUR')` names another.
- The status is a word, not the letter: `payment` (P), `complete` (C), `pending` (O, B),
  `payment_error` (F), `canceled` (D, I), `new` (N); a status the store added is sent as its
  name, in lower case with underscores.
- The result is the SDK's order object: change it before it is sent when your store needs
  something else (`$order->status('paid')`).
- The subscriber: the email and the names only. Add properties yourself.

Tested with CS-Cart 4.21 and Multi-Vendor 4.22.

## Good to know

- **Two add-ons that ship the SDK**: CS-Cart loads every add-on into one PHP process, so the
  first copy of the SDK that is loaded wins. If you distribute your add-on, prefix your copy
  with [PHP-Scoper](https://github.com/humbug/php-scoper); the recipe of the WordPress bridge
  (`newsman/newsman-bridge-wordpress`, `scoper.inc.php.dist`) shows how.
- **Bulk work** (customer, subscriber and order export): run it from a cron job with
  `Helper\SubscriberImporter` and `Helper\OrderSync`, not inside a storefront request.
- **PHP version**: the SDK and this package need PHP 7.4.

## Working on this package

```sh
composer update
composer check        # the coding standard, then the tests
composer cs:fix       # applies the coding standard
```

Until the packages are published, `composer.json` takes `newsman/newsman-sdk-php`
from their Git repositories (`repositories`, type `vcs`); these entries go away once the
packages are on Packagist.
