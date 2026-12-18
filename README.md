# Laravel Shopping Cart

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

[![CI](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests.yml)
[![Latest stable version](https://img.shields.io/packagist/v/ahinest/laravelshoppingcart)](https://packagist.org/packages/ahinest/laravelshoppingcart)
[![Total downloads](https://img.shields.io/packagist/dt/ahinest/laravelshoppingcart)](https://packagist.org/packages/ahinest/laravelshoppingcart)
[![MIT license](https://img.shields.io/packagist/l/ahinest/laravelshoppingcart)](https://github.com/ahinest-labs/laravelShoppingCart/blob/main/LICENSE)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Shopping Cart stores products and adjustments in the Laravel session. It calculates VAT for each tax category and provides the final amounts for invoicing.

## Features

- Calculate [unit prices and VAT without a cart](#unit-prices-without-a-cart) for catalogs and APIs.
- Manage quantities, product variants and multiple independent carts. Look up a line by `rowId` or a unique product code.
- Apply ITEM and PRORATED costs, tips, line and document discounts, and structured observations.
- Calculate VAT with GENERAL, HKA or PNP at a precision of 0 to 4 decimals. Use `content()` for original products and `summary()` for adjusted invoice bases.
- Optionally store, restore or merge carts in a database.

See the [adjustments and migration guide](docs/adjustments.md) for the full API, calculation order, rounding rules and compatibility changes.

[Installation](#installation) · [Configuration](#configuration) · [Usage](#usage) · [API](#api) · [Instances](#instances) · [Database](#database) · [Collections](#collections) · [Models](#models) · [Exceptions](#exceptions) · [Events](#events) · [Testing](#testing)

## Requirements and compatibility

The package requires PHP `^8.1` and `illuminate/collections`, `illuminate/support`, `illuminate/session` and `illuminate/events`. Cart operations require a session. `PriceCalculator` only needs the package configuration. The minimum PHP version depends on the Laravel release.

| Laravel / Illuminate | Minimum PHP | PHP verified locally with PHPUnit |
| --- | --- | --- |
| 10.x (legacy) | 8.1 | 8.1, 8.2, 8.3 |
| 11.x | 8.2 | 8.2, 8.3, 8.4 |
| 12.x | 8.2 | 8.2, 8.3, 8.4, 8.5 |
| 13.x | 8.3 | 8.3, 8.4, 8.5 |

The full suite passed in isolated PHP environments against the listed Illuminate versions. The [main workflow](.github/workflows/tests.yml) covers 11.x–13.x on pushes and pull requests. Laravel 13 support starts with Laravel Shopping Cart 3.1.0.

**Laravel 10.x is a legacy target.** The separate [legacy workflow](.github/workflows/tests-legacy.yml) runs weekly and on demand. Illuminate 10 requires Carbon 2.x. Tests passed with Carbon 2.73.0 by allowing `PKSA-4m8w-st5d-6d84` and `PKSA-f7y1-63y2-26n7` during dependency resolution in that isolated environment. Both [Carbon advisories](CHANGELOG.md#known-limitation) remain visible in `composer audit --locked`.

**Passing tests do not make Laravel 10 free of vulnerabilities.** The exceptions apply only to legacy tests. They do not change the distributed package or consumer settings. Composer can still block a normal Laravel 10 installation.

## Installation

```bash
composer require ahinest/laravelshoppingcart
```

Alternatively, add the following requirement to `composer.json` and resolve it with Composer.

```json
{
    "require": {
        "ahinest/laravelshoppingcart": "^3.1"
    }
}
```

If your application uses `PriceCalculator`, require version 3.2.0 or later in the 3.x series.

```bash
composer require ahinest/laravelshoppingcart:^3.2
```

Laravel discovers `JeleDev\Shoppingcart\ShoppingcartServiceProvider` and the `Cart` alias automatically. If discovery is disabled, register the provider manually and import the facade as shown under [Usage](#usage).

**Upgrading from 2.x.** Review the [changelog](CHANGELOG.md) and the [upgrade guide](docs/adjustments.md#upgrading-from-2x-to-3x). Version 3 changes the meaning of line VAT and the role of monetary precision.

## Configuration

Laravel stores the active cart in the session selected by `SESSION_DRIVER` (for example, `file`, `redis` or `database`). With `SESSION_DRIVER=database`, Laravel needs its own sessions table. The separate `shopping_cart` table is optional and only needed for [database persistence](#database) with `store()`, `restore()` or `merge()`.

To customize the defaults, publish `config/cart.php`.

```bash
php artisan vendor:publish --provider="JeleDev\Shoppingcart\ShoppingcartServiceProvider" --tag="config"
```

Set `cart.destroy_on_logout` to `true` to clear all cart instances on logout. The default is `false`. The decimal point (`.`) and thousands separator (empty by default) in `cart.format` only affect presentation.

### Tax categories

Products with an omitted or `null` tax category use `cart.default_aliquot`. These are the default entries in the configuration array.

```php
return [
    'default_aliquot' => 0,
    'taxes' => [
        '0' => [
            'name' => 'GENERAL',
            'value' => 16.00
        ],
        '1' => [
            'name' => 'EXEMPT',
            'value' => 0.00
        ],
        '2' => [
            'name' => 'REDUCED',
            'value' => 8.00
        ],
        '3' => [
            'name' => 'LUXURY',
            'value' => 31.00
        ]
    ]
];
```

The Venezuelan fiscal catalog requires exactly the keys **0, 1, 2 and 3**. You can customize the names and rates. Each `name` must be a nonempty string after trimming and unique regardless of case or surrounding whitespace. Each `value` must be numeric, finite and nonnegative. Products and ITEM costs with an unknown category raise `InvalidArgumentException`.

### Fiscal drivers and precision

For Venezuelan invoices, `cart.driver` supports GENERAL, HKA (The Factory HKA) and PNP (Desarrollos PNP). HKA is the default. `cart.format.decimals` controls monetary calculations, VAT and presentation. It accepts an integer from **0 to 4** and defaults to **2**. The following calculations use two decimals and 16% VAT.

| Driver | Product base | VAT calculation |
| --- | --- | --- |
| GENERAL | HALF_UP at configured precision | HALF_UP VAT for each final fiscal line, then sum by tax category |
| HKA | HALF_UP at configured precision | Sum bases by tax category, then HALF_UP VAT and reconcile original item taxes |
| PNP | Truncated for subtotal, retaining raw quantity × price for VAT | Truncate VAT for each fiscal line, then sum the individual amounts |

**GENERAL** rounds the whole line. A quantity of 2 at 10.23 gives a base of 20.46 and VAT of 3.2736 → **3.27**. Multiplying rounded unit VAT by quantity would give 1.64 × 2 = 3.28. Two distinct lines of 0.03 yield 0.00 + 0.00 under GENERAL, while HKA calculates `(0.03 + 0.03) × 16% → 0.01`.

**PNP** truncates VAT on each line. Two lines of 0.04 each give `truncate(0.04 × 16%) = 0.00`, for **0.00** total VAT. Grouping first would give 0.01. For 3 × 0.023, VAT on the raw base of 0.069 is **0.01**, while the subtotal base is 0.06. PNP never calculates VAT on grouped bases.

**HKA** reconciles provisional product VAT separately for each category. Line A (3 × 0.34) has a base of 1.02 and provisional VAT of 0.16. Line B (1 × 0.89) has provisional VAT of 0.14. Grouped VAT is `1.91 × 16% → 0.31`, so **A.tax = 0.17 and B.tax = 0.14**.

HKA sorts original lines by descending provisional VAT, then descending quantized base, then lexicographically ascending `rowId`. The first line receives the entire positive difference. A negative difference is deducted in order, stopping each line at zero. Reconciliation is independent of document adjustments.

### Line VAT and invoice totals

**`CartItem::tax` is VAT for the entire original line.** This includes `toArray()`, `toJson()` and `json_encode(Cart::content())`. `taxTotal` formats the same amount. `total` adds line VAT to the quantized base. `price` and `unitTax` are per unit, as is `priceTax = price + unitTax`. Do not multiply `item.tax` by quantity again.

`content()`, `get()`, `getById()` and `getByRowId()` retain the original objects and supply fiscal context without persisting tax overrides. An isolated `CartItem` only has provisional HKA tax. Retrieve it through `Cart` for reconciliation against the current collection.

All drivers group `summary()['bases']` by tax category. Identical bases can produce different `summary()['taxes']`. Tax names come from `cart.taxes`. PNP applies allocated PRORATED costs and discounts to the raw product base before truncating VAT. Each ITEM cost is a separate fiscal line. GENERAL rounds its VAT, PNP truncates it and HKA includes its base in the group. Costs are recorded with HALF_UP at the configured precision. Tips and legacy costs do not generate VAT.

`Money` uses integer minor units, with 100 per currency unit at precision 2 and 1000 at precision 3. The historical `cents` fields, `Money::cents()` and `allocations` use the configured scale. Session metadata and v3 snapshots record precision. Legacy and v2 monetary integers use precision 2 before conversion, so historical `cents = 123` represents **1.23**. At precision 3 the converted value is 1230 minor units. Reading 123 directly at that scale would incorrectly yield 0.123. Reducing precision rounds each stored operation HALF_UP.

See the [adjustments guide](docs/adjustments.md) for formulas, precision conversion and HKA reconciliation limits.

## Usage

In a Laravel request with an active session, start with an empty cart and the default configuration. Import the facade once for the cart examples.

```php
use JeleDev\Shoppingcart\Facades\Cart;

$item = Cart::add('P001', 'Hammer', 2, 10.23, 0);
$rowId = $item->rowId;
$summary = Cart::summary();

echo Cart::total(); // 23.73
```

The subtotal is 20.46 and VAT is 3.27. Each section starts a new example. Use `$item->rowId` from `add()` for line lookups. Examples using product codes assume a single matching line.

### Unit prices without a cart

`JeleDev\Shoppingcart\PriceCalculator` has been available since v3.2.0. It reads the current Laravel configuration. It does not create a product, `CartItem` or cart instance, access sessions, query the database or dispatch cart events.

#### Catalog

Use the original unit price before VAT. The optional second argument is a key in `cart.taxes` (0–3). Omitting it or passing `null` selects `cart.default_aliquot`. With the default configuration, a price of 100 yields the following values.

```php
use JeleDev\Shoppingcart\PriceCalculator;

$rate = PriceCalculator::taxRate();                  // 16
$tax = PriceCalculator::tax('100.00', 0);            // 16
$gross = PriceCalculator::priceWithTax(100, null);    // 116
$pricing = PriceCalculator::calculate(100, 0);
```

```json
{
    "price": 100,
    "aliquot": 0,
    "tax_rate": 16,
    "tax": 16,
    "price_tax": 116,
    "driver": "HKA",
    "decimals": 2
}
```

Prices may be integers, floats or numeric strings. Invalid, negative, nonfinite or out-of-range prices, unknown keys, invalid catalogs and invalid monetary precision raise `InvalidArgumentException`. The price limit is 1,000,000,000 before VAT. `taxRate()` and `tax_rate` preserve the configured percentage's type. Monetary amounts are numbers without formatting.

`driver` reports the effective unit strategy. GENERAL and HKA round unit VAT using HALF_UP. PNP truncates it. An unknown `cart.driver` falls back to GENERAL for units and HKA for the cart's fiscal settlement. `decimals` reflects `cart.format.decimals` (0–4).

#### Formatting the price with VAT

Use `number_format()` when displaying the price. With the default settings, `$gross` retains the numeric value `1160.143` and `$display` holds the string `"1160.14"`. With a decimal comma and a period as the thousands separator, the same amount appears as `"1.160,14"`.

```php
use JeleDev\Shoppingcart\PriceCalculator;

$gross = PriceCalculator::priceWithTax('1000.123', 0);
$display = number_format(
    $gross,
    config('cart.format.decimals'),
    config('cart.format.decimal_point'),
    config('cart.format.thousand_separator')
);
```

#### Unit price versus invoice total

`price` retains the original unit price as a float, just like `CartItem::price`. Only the VAT is quantized. `tax` matches `CartItem::unitTax` and `price_tax` matches the numeric `CartItem::priceTax` property. The sum can have more decimal places than the VAT. At 16% with two decimals, GENERAL gives unit VAT of 0.01 on 0.03125 and a gross unit price of 0.04125. A line of quantity one has a rounded base of 0.03 and line VAT of 0.00.

For two units at 10.23, GENERAL gives 1.64 VAT per unit and 3.27 on the whole line. Use `CartItem::tax` for original line VAT and `Cart::summary()` for the final document, including adjustments and the driver's grouping rules. Multiplying unit VAT by quantity would give 3.28.

#### API Resource

Pass the product's already loaded `price` and `aliquot` attributes to expose the full breakdown.

```php
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use JeleDev\Shoppingcart\PriceCalculator;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'pricing' => PriceCalculator::calculate($this->price, $this->aliquot),
        ];
    }
}
```

#### Eloquent model

An accessor can expose the gross price as `$product->price_with_tax`. With `price = 100` and `aliquot = 2`, the default reduced rate gives 108.

```php
use Illuminate\Database\Eloquent\Model;
use JeleDev\Shoppingcart\PriceCalculator;

class Product extends Model
{
    public function getPriceWithTaxAttribute(): float
    {
        return PriceCalculator::priceWithTax($this->price, $this->aliquot);
    }
}
```

## Customization

Implement `JeleDev\Shoppingcart\Contracts\Buyable` to supply a product identifier, description and price. The optional `JeleDev\Shoppingcart\CanBeBought` trait reads declared properties for description and price. Dynamic Eloquent attributes require an explicit implementation. Creation passes options as an array and uses the default tax category. Updates pass `CartItemOptions` and preserve the current category. To supply a stable storage key, implement `JeleDev\Shoppingcart\Contracts\InstanceIdentifier::getInstanceIdentifier()`.

## API

- [Cart::add()](#add)
- [Cart::update()](#update)
- [Cart::content()](#content)
- [Cart::get()](#get)
- [Cart::search()](#search)
- [Cart::total()](#total)
- [Cart::tax()](#tax)
- [Cart::subtotal()](#subtotal)
- [Cart::count()](#count)
- [Cart::addCost()](#addcost)
- [Cart::getCost()](#getcost)
- [Cart::summary()](#summary)
- [Cart::remove()](#remove)
- [Cart::destroy()](#destroy)

### add

`Cart::add()` returns a `CartItem`. Pass the product code or ID, name, positive quantity, unit price before VAT, tax category and options. Omitting the category uses `cart.default_aliquot`. An explicit category must exist in `cart.taxes` (keys 0, 1, 2 and 3).

**Line identity = product code or ID + options + tax category.** Every option participates, including `image`, `color`, `size`, `presentation` and `variant`. The fields `name`, `price` and `qty` do not affect identity.

```php
Cart::add('P001', 'Hammer', 1, 10.00, 0, ['image' => '/img/hammer.jpg']);
$item = Cart::add('P001', 'Hammer', 2, 10.00, 0, ['image' => '/img/hammer.jpg']);
// One P001 line with qty = 3 and options.image = /img/hammer.jpg
```

Adding the same identity again accumulates quantity. Changing any option or the tax category creates a separate line, as in this call without the image.

```php
Cart::add('P001', 'Hammer', 1, 10.00, 0, []);
// A separate line from P001 with ['image' => '/img/hammer.jpg'].
```

When the identity matches, `add()` uses the latest name, price and other attributes for the combined quantity. Use `update()` to edit the existing line.

The array form requires `id`, `name`, `qty` and `price`. The `aliquot` and `options` keys are optional.

```php
Cart::add(['id' => 'P002', 'name' => 'Pliers', 'qty' => 1, 'price' => 12.00]);
```

### update

`Cart::update()` accepts a `rowId` or a product code matching one line. It can change quantity, name, price, category, options or attributes supplied by a `Buyable`.

For the `+` and `−` buttons, pass the desired quantity. To increase it by one, choose one of these alternatives.

```php
$item = Cart::get($rowId);
Cart::update($rowId, $item->qty + 1);
```

When P001 identifies a single line, the product code also works.

```php
$item = Cart::get('P001');
Cart::update('P001', $item->qty + 1);
```

`update()` preserves omitted values. After creating the line, change the quantity without calling `add()` again or resending the name, price, category, options or image.

```php
$item = Cart::add('P001', 'Hammer', 1, 10.00, 0, ['image' => '/img/hammer.jpg']);
Cart::update($item->rowId, 2);
// Only qty changes. The line keeps id, name, price, aliquot and options.image.
```

Calling `Cart::add('P001', 'Hammer', 1, 10.00, 0, [])` would create a different line because `[]` differs from `['image' => '/img/hammer.jpg']`.

For other changes, pass a partial array or a `$product` implementing `Buyable`.

```php
$item = Cart::update($rowId, ['name' => 'New name', 'price' => 11.00]);
$item = Cart::update($item->rowId, $product); // $product implements Buyable
```

Changing options or tax category can change `rowId`. Keep the identifier of the returned item. If the destination identity exists, quantities merge. A quantity of zero or less removes the line.

### content

`content()` returns a Laravel collection of `CartItem` objects for the active instance. Chain `instance()` to switch carts before reading the collection.

```php
Cart::content();
Cart::instance('wishlist')->content();
```

### get

`get()`, `update()` and `remove()` accept a `rowId` or a product code that identifies exactly one line.

```php
Cart::get('P001');
Cart::update('P001', 2);
Cart::remove('P001');
```

If P001 has red and blue variants or several combinations of options and tax categories, all three methods throw `AmbiguousItemException` for that code. Instead, use the specific `rowId` from the returned `CartItem` or `content()`. Never calculate or predict it in the application.

```php
$item = Cart::get($rowId);
```

Lookup checks the exact `rowId` first, then the product code. A missing line throws
`InvalidRowIDException`. See the [identity guide](docs/adjustments.md#public-api)
for explicit `getByRowId()` and `getById()` lookup.

### search

`search()` filters the collection by a callback. This example finds all products named `tube`.

```php
$matches = Cart::search(function ($cartItem, $rowId) {
    return $cartItem->name === 'tube';
});
```

### total

`total()` returns the formatted amount payable, including VAT, costs, discounts and tips. `totalCost()` and `totalDiscount()` are already included. Configure number formatting in `cart.format`.

```php
Cart::total();
```

With an injected `JeleDev\Shoppingcart\Cart $cart`, the properties `$cart->total`, `$cart->tax` and `$cart->subtotal` also expose the corresponding method results.

### tax

`tax()` returns VAT by category on final product and ITEM bases, including prorated costs and discounts. Tips and legacy costs are excluded.

```php
Cart::tax();
```

Example JSON output for HKA with category 1 renamed `CUSTOM NAME` and a single LUXURY base of 6.48 at 31%.

```json
{
    "GENERAL": {
        "IVA": 16,
        "value": 0
    },
    "CUSTOM NAME": {
        "IVA": 0,
        "value": 0
    },
    "REDUCED": {
        "IVA": 8,
        "value": 0
    },
    "LUXURY": {
        "IVA": 31,
        "value": 2.01
    }
}
```

VAT amounts are numeric. `cart.format.decimals` determines precision. Separators affect presentation only.

### subtotal

`subtotal()` formats the final product and ITEM bases after prorated costs and discounts. It excludes VAT, tips and legacy costs.

```php
Cart::subtotal();
```

### count

`count()` sums quantities. Two tubes and one television count as three units.

```php
Cart::count();
```

### addCost

Costs persist per instance, including through `store()` and `restore()`. The two-argument form adds a legacy surcharge without VAT, for example a transaction fee. Specify `prorated` for allocated freight or `item` and a category for a separate fiscal line. The reserved name `tip` takes neither mode nor category.

```php
$name = 'transaction';
$price = 2.50;
Cart::addCost($name, $price);
Cart::addCost('freight', 10, 'prorated');
Cart::addCost('installation', 20, 'item', 0);
Cart::addCost('tip', 5);
```

### getCost

After `addCost()`, `getCost()` returns the formatted sum for a name, or formatted zero if absent. `costDetails()` returns the matching structured operations.

```php
$name = 'transaction';
Cart::getCost($name);
Cart::costDetails($name);
```

### summary

`summary()` returns the final invoice breakdown. Its product bases already include prorated costs and discounts. Each PRORATED cost is allocated over positive original product bases. Line discounts apply first, then document discounts, in registration order within each group. Each discount is capped at the remaining eligible base. Allocation uses the largest remainder method, breaking ties by `rowId` in ascending lexicographic order. ITEM costs enter after discounts and before VAT.

```php
$item = Cart::add('P003', 'Kit', 1, 100, 0);
Cart::addDiscountToItem($item->rowId, 'percentage', 10, 'Promo');
Cart::addDiscount('fixed', '5.00', 'Coupon');
Cart::addObservation('Order 42');
$summary = Cart::summary();
$notes = Cart::observations();
```

On an empty cart with default settings, the base falls from 100 to 90 and then to 85. VAT is 13.60 and the total is 98.60. `observations()` combines manual notes with automatic tip and discount entries.

### remove

Remove a line and its discounts by `rowId`. Alternatively, use a unique product code. An ambiguous code raises `AmbiguousItemException`.

```php
Cart::remove($rowId);
```

Equivalent call for a unique product code.

```php
Cart::remove('P001');
```

### destroy

`destroy()` clears products and adjustment metadata for the active instance. Other instances and stored snapshots remain available.

```php
Cart::destroy();
```

### Instances

`instance()` switches the active cart until the next switch on the same cart object. The default instance is `shopping_cart`, so `Cart::content()` initially corresponds to `Cart::instance('shopping_cart')->content()`.

```php
Cart::instance('Instance name');
Cart::instance('shopping')->add('code', 'Product 1', 1, 9.99);
Cart::content();

Cart::instance('wishlist')->add('code', 'Product 2', 1, 19.95, 1, ['image' => '/img/product.jpg']);
Cart::content();

Cart::instance('shopping')->content();
Cart::instance('wishlist')->count();
```

### Database

> **Database persistence is optional.** The active cart, adjustments and observations work entirely through Laravel sessions.

[Database configuration](#database-configuration) · [Storing the cart](#storing-the-cart) · [Restoring the cart](#restoring-the-cart) · [Merging a stored cart](#merging-a-stored-cart)

| Feature | Laravel session | `shopping_cart` table |
| --- | --- | --- |
| Active cart | Required | Not required |
| Products | Yes | Not required |
| Costs and discounts | Yes | Not required |
| Observations | Yes | Not required |
| `summary()` / totals / taxes | Yes | Not required |
| `store()` | Yes | Required |
| `restore()` | Yes | Required |
| `merge()` persisted cart | Yes | Required |

#### Database configuration

The default connection comes from `DB_CONNECTION` and falls back to `mysql`. Publish the configuration to customize `cart.database.connection` or `cart.database.table` in `config/cart.php`.

```bash
php artisan vendor:publish --provider="JeleDev\Shoppingcart\ShoppingcartServiceProvider" --tag="config"
```

Only for persisted carts, publish the migration to `database/migrations`. It creates `shopping_cart` on the default connection. Check the table name and connection before migrating if you customized them.

```bash
php artisan vendor:publish --provider="JeleDev\Shoppingcart\ShoppingcartServiceProvider" --tag="migrations"
```

```bash
php artisan migrate
```

#### Storing the cart

`store($identifier)` saves products, metadata and precision as a v3 snapshot. Use a stable key such as a user ID or username. The identifier and instance must be unique together. The following calls store the default instance and a named instance.

```php
Cart::instance('shopping_cart');
Cart::store('username');
Cart::instance('custom name')->store('code');
```

#### Restoring the cart

`restore($identifier)` looks up the active instance, overlays products by `rowId`, appends metadata and deletes the stored record on success. A missing record leaves the cart unchanged. Valid legacy product collections and v2 snapshots remain readable. Older versions cannot read v3 snapshots.

```php
Cart::instance('shopping_cart');
Cart::restore('username');
Cart::instance('custom name')->restore('code');
```

#### Merging a stored cart

`merge()` keeps the stored snapshot available for reuse. The active instance is the destination. The third argument selects the stored source (default `shopping_cart`). Pass `false` as the second argument to suppress per-product add events.

```php
Cart::instance('shopping_cart');
Cart::merge('username');
Cart::instance('custom name')->merge('code', true, 'custom name');
```

`merge()` returns `false` if the snapshot is missing. Otherwise it combines quantities for matching identities, remaps line discounts, appends metadata and returns `true`. Repeating the operation adds quantities and adjustments again. Both `restore()` and `merge()` validate incoming and active data before applying changes.

### Collections

The Laravel collection returned by `content()` supports all collection methods. Count distinct lines or group variants by product ID.

```php
Cart::content()->count();
Cart::content()->groupBy('id');
```

### Models

Passing a `Buyable` model to `add()` associates it automatically. For manual association, use one of the following alternatives. The example assumes an `App\Models\Product` model with a record keyed by `code`. The `model` property calls `find()` with the product ID.

```php
use App\Models\Product;

$cartItem = Cart::add('code', 'Product name', 1, 9.99);
Cart::associate($cartItem->rowId, Product::class);

// Alternatives
// $cartItem->associate(Product::class);
// Cart::add('code', 'Product name', 1, 9.99)->associate(Product::class);

foreach (Cart::content() as $row) {
    $product = $row->model;
    if ($product !== null) {
        echo e($row->qty . ' × ' . $product->name . ' — ' . $product->description);
    }
}
```

### Exceptions

| Exception | Cause |
| --- | --- |
| `CartAlreadyStoredException` | `store()` finds the same identifier and instance. |
| `InvalidRowIDException` | The requested line does not exist in the active cart. |
| `UnknownModelException` | `Cart::associate()` receives a nonexistent class name. |
| `AmbiguousItemException` | Several lines share a product code. Use `rowId`. |
| `InvalidArgumentException` | Invalid input, tax category, precision or snapshot data. |
| `DomainException` | Negative product base or positive allocation without a positive base. |

### Events

| Event | Trigger | Argument |
| --- | --- | --- |
| `cart.adding` | Before insertion through `addCartItem()` | Incoming `CartItem` |
| `cart.added` | Line added | Added `CartItem` |
| `cart.updated` | Line updated | Updated `CartItem` |
| `cart.removed` | Line removed | Removed `CartItem` |
| `cart.stored` | Snapshot stored | — |
| `cart.restored` | Snapshot restored to the session | — |
| `cart.merged` | Stored cart merged into the active instance | — |

## Architecture

`ShoppingcartServiceProvider` binds `cart` to `Cart` in the Laravel container. The facade resolves this binding. `Cart` coordinates sessions, events and persistence. `CartItem` and `CartItemOptions` represent products and options. `CartAdjustments` builds the settlement using `Money` for monetary units and `FiscalCalculator` for VAT.

## Testing

From a clean checkout, install development dependencies with a PHP version from the active matrix and `pdo_sqlite` enabled. PHPUnit `^10.5` uses `phpunit.xml` and in-memory SQLite for persistence tests.

```bash
composer install
composer test
```

Review the [main runs](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests.yml) and [legacy runs](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests-legacy.yml) separately.

## Security

Authorize access to each stored cart in the application. Keep serialized snapshots in trusted storage and never accept serialized cart data from clients. Report security issues privately to the [maintainer](mailto:devvillegas@proton.me).

## Contributing

Fork the repository and submit changes through a GitHub pull request. For follow-up, [email EVillegas](mailto:devvillegas@proton.me).

### Donations

- PayPal · `devvillegas@proton.me`
- Binance Pay · `359233003`

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
