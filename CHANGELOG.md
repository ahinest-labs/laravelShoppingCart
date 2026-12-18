# Laravel Shopping Cart — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

This project follows [Semantic Versioning](https://semver.org/).

## 3.2.0 - 2026-12-18

### Added

- `JeleDev\Shoppingcart\PriceCalculator` exposes `taxRate()`, `tax()`, `priceWithTax()` and `calculate()` for [unit prices without a cart](README.md#unit-prices-without-a-cart). It uses the same unit calculations as `CartItem` without accessing sessions or the database. Line VAT and document settlement are unchanged.

## 3.1.1 - 2026-12-18

### Changed

- Updated both user guides with the verified compatibility matrix, the Laravel 10 installation limitation and examples of invoice totals and stored cart operations.
- Added PHP 8.5 for Illuminate 12 in the [main workflow](.github/workflows/tests.yml). The [legacy workflow](.github/workflows/tests-legacy.yml) targets Illuminate 10 on PHP 8.1–8.3, dropping the PHP 8.4 job. Both workflows check the PHP version, installed Illuminate components and platform requirements.
- The full PHPUnit suite passed locally on all 13 combinations in the [compatibility table](README.md#requirements-and-compatibility). The public dependency constraints are unchanged.

### Security

- CI audits resolved dependencies. Only the isolated Illuminate 10 tests allow `PKSA-4m8w-st5d-6d84` and `PKSA-f7y1-63y2-26n7` during resolution. Carbon 2.73.0 remains affected by both CPU exhaustion issues. The audit still reports them and unexpected advisories fail the job. The exceptions do not apply to consumers.

## 3.1.0 - 2026-12-15

### Added

- Laravel / Illuminate 13 support with PHP 8.3 or later. The package keeps its PHP `^8.1` requirement.
- GitHub Actions coverage for Laravel 13 on PHP 8.3, 8.4, and 8.5.

### Changed

- The [main workflow](.github/workflows/tests.yml) tests nine actively supported combinations of Laravel 11–13 on pushes and pull requests. A separate [legacy workflow](.github/workflows/tests-legacy.yml) targets the four Laravel 10 combinations (PHP 8.1–8.4) weekly and on demand.
- CI uses `actions/checkout@v7.0.1` and temporary Composer constraints. It keeps `illuminate/database` and `illuminate/config` in `require-dev` and checks the major version of every installed Illuminate component.

### Known limitation

Laravel 10 remains declared as a legacy target, but its tests are blocked during dependency resolution. It requires Carbon 2.x. Composer blocks all available 2.x releases through 2.73.0 due to `PKSA-4m8w-st5d-6d84` and `PKSA-f7y1-63y2-26n7`. Versions before 2.72.6 are also affected by `PKSA-csyb-yc4p-mnbs`.

## 3.0.1 - 2026-12-01

### Changed

- Renamed the Composer package from `edwinylil1/laravelshoppingcart` to `ahinest/laravelshoppingcart`. The new package declares the previous name in `replace`. No functional changes.

## 3.0.0 - 2026-09-18

### Breaking changes

**v3.0.0 - Fiscal Precision and Integrity**

The upgrade from 2.x is a major release because it changes public VAT semantics, accounting precision and discount value types.

#### Migration

Check how 2.x integrations calculate VAT.

```php
// Before: this would now multiply row VAT a second time.
$totalTax = $item->tax * $item->qty;
// In 3.x:
$totalTax = $item->tax;
```

`taxTotal` already corresponds to the row. Do not multiply it by quantity again. Review expected GENERAL/PNP/HKA totals, configured precision, and `cart.taxes`. Use `summary()` for fiscal settlement with costs and discounts.

`$discount['value']` may be a string when a numeric string was supplied. Do not assume `is_float($discount['value']) === true` or require float through strict type declarations without an explicit conversion. That conversion can lose precision. Retain the original value for exact monetary decisions.

The `shopping_cart` table is not part of the package's mandatory installation. It is only required for explicit persistence through `store()`, `restore()`, or `merge()`. `restore()` incorporates the stored snapshot into the active session and then deletes that persisted record. `merge()` incorporates its products and metadata without consuming the snapshot, so it can be used again later.

See the [2.x to 3.x upgrade guide](docs/adjustments.md#upgrading-from-2x-to-3x) before deploying.

### Added

- `FiscalCalculator` as the central internal authority for fiscal strategies and catalog validation.
- Configurable monetary precision from 0 to 4 decimals and v3 snapshots with explicit precision.
- `Money::compare()` for exact decimal comparisons of numeric strings, including scientific notation. Support for these values without losing digits in Money and discounts. Floats remain approximate and are normalized to 15 significant digits.
- Semantic validation of persisted costs, discounts, and observations, shared by session metadata and snapshots.
- Validation of `fixedUnits` through integer states reachable across successive precision changes within 0..4.
- Atomicity coverage for `restore()` and `merge()` when product, metadata, or snapshot validation fails.
- `git diff --check HEAD^ HEAD` checks committed Git changes.

### Changed

- `CartItem::tax` represents VAT for the entire row. `taxTotal` presents that same VAT. `unitTax` and `priceTax` retain per-unit semantics.
- GENERAL quantizes the complete `qty × price` base, calculates HALF_UP VAT per row, and sums by tax category.
- PNP calculates VAT on the complete unquantized base (`raw qty × price`), truncates per row, and sums individual taxes.
- HKA groups quantized bases by tax category, calculates grouped HALF_UP fiscal VAT, and reconciles individual taxes within each category. Positive differences go to the highest provisional VAT. Negative differences are subtracted in order without taking any row below zero. Ties use the largest base, then the lexicographically smallest `rowId`.
- `cart.format.decimals` controls monetary/fiscal arithmetic and presentation, not just formatting. Quantization, allocation, and reconciliation operate in integer minor units. Float inputs do not acquire arbitrary decimal precision.
- Fixed discounts retain `fixedUnits`. `discount.value` preserves the requested `int|float|numeric-string` type and exact strings. Precision changes rescale units without reconstructing lost information from `value`.
- V3 snapshots and metadata preserve scale. `restore()`/`merge()` validate integrity before incorporating data, and `merge()` simulates all quantity accumulations before mutating the session.
- The catalog requires exactly keys 0, 1, 2, and 3, nonempty names unique ignoring case and surrounding whitespace, and numeric, finite, nonnegative rates.

### Fixed

- Incorrect rejection of legitimate `fixedUnits` after successive rounding, such as `12345 → 1235 → 124` along 4 → 3 → 2. Historically impossible units remain rejected.
- Precision loss from converting discount numeric strings to floats, and artificial boundary crossings during monetary quantization.
- Acceptance of tiny negative numeric strings such as `-1e-9999` in prices, costs, and discounts, and percentages exactly above 100 that a float could not distinguish.
- Invalid quantity accumulations in `add()`, `addCartItem()`, `merge()`, and identity merges in `update()`, detected before modifying products or discounts or emitting success events.
- Acceptance of corrupt products or metadata by `restore()`/`merge()`, and partial mutations when the destination was invalid.
- Silent omission of lines with invalid tax categories. Incomplete catalogs and unknown aliquots in snapshots raise controlled exceptions.
- Negative individual taxes during HKA reconciliation, PNP recalculation on grouped bases, and GENERAL calculations using unit VAT multiplied by quantity.

### Compatibility

- Version 3.0.0 retained support for Laravel/Illuminate 10, 11 and 12 with PHP 8.1 as the package minimum. Laravel 11 and 12 require PHP 8.2 or later through their dependencies.
- Database persistence for the cart is optional. The active cart, its products, and adjustment metadata work through Laravel's configured session storage. The `shopping_cart` table is only required when using `store()`, `restore()`, or `merge()`.
- If the application uses `SESSION_DRIVER=database`, the session table required by Laravel is separate from the package's optional `shopping_cart` table.
- Valid legacy and v2 snapshots remain restorable. Version 2 retains its historical two-decimal precision, and historical rowIds are not regenerated during `restore()`.
- V3 snapshots include explicit precision and must not be consumed by older package versions.
- The catalog must contain exactly 0/1/2/3. Configurations removing categories or adding extra fiscal keys are no longer valid. `name` and `value` remain configurable within the stated rules.

## 2.0.1 - 2026-09-16

### Added

- Official compatibility with Laravel / Illuminate 12.
- Automated compatibility testing across supported PHP and Illuminate versions using GitHub Actions.

### Fixed

- Corrected the PHP and Illuminate compatibility constraints declared by the package.
- Removed obsolete Laravel 7, 8, and 9 compatibility declarations.
- Aligned runtime and development Illuminate dependencies with the versions actually supported by the package.

### Compatibility

The automated test matrix for 2.0.1 covered these combinations.

- Laravel / Illuminate 10
  - PHP 8.1
  - PHP 8.2
  - PHP 8.3
  - PHP 8.4
- Laravel / Illuminate 11
  - PHP 8.2
  - PHP 8.3
  - PHP 8.4
- Laravel / Illuminate 12
  - PHP 8.2
  - PHP 8.3
  - PHP 8.4

PHP 8.1 remains the minimum package requirement. Laravel / Illuminate 11 and 12 require PHP 8.2 or later.

## 2.0.0 - 2026-09-15

### Breaking changes

This is a major release because some existing behaviors may require changes in consuming applications.

#### Migration

Before upgrading from 1.x, review these integration points.

- Stop generating or persisting assumptions about calculated `rowId` hashes.
- Review code that uses `subtotal()`, as it now includes applied adjustments and ITEM costs.
- Use `summary()` when generating fiscal documents with costs or discounts.
- Do not add `totalCost()` to `total()` or subtract `totalDiscount()` from it.
- Review fiscal totals if the application depends on GENERAL, HKA, or PNP rounding behavior.

### Added

- Persistent ITEM and PRORATED additional costs.
- Tip support with structured observations.
- Line-level and document-level discounts.
- Fixed and percentage discount types.
- `Cart::summary()` as the source of the final fiscal settlement.
- Structured fiscal product lines and ITEM cost lines.
- Final taxable bases grouped by aliquot.
- Safe cart line resolution by `rowId` or unambiguous product code.
- `getByRowId()` and `getById()` lookup methods.
- Persistent adjustment metadata for costs, discounts, and observations.
- Versioned cart snapshots containing products and adjustment metadata.
- Exact proportional distribution of costs and discounts using integer cents.
- Extended fiscal driver test coverage.

### Changed

- Cart line identity now consists of product code/id, options, and aliquot.
- Generated `rowId` values now include the aliquot as part of line identity.
- `add()` accumulates quantity only when the complete line identity matches.
- `update()` is the recommended operation for modifying an existing cart line.
- `subtotal()` now represents the final adjusted base and includes ITEM costs.
- GENERAL calculates tax for each final fiscal line and then sums line taxes by aliquot.
- HKA groups final bases by aliquot before calculating tax.
- PNP truncates product line bases, groups them by aliquot, and truncates the resulting tax.
- ITEM costs participate in fiscal settlement according to the configured driver.
- PRORATED costs are incorporated into product bases before discounts and taxes.
- Stored carts now use a versioned structure containing both content and metadata.
- `destroy()` also removes adjustment metadata.

### Compatibility

- Applications must not generate, reconstruct, or predict `rowId` values.
- Product code lookup is supported only when the code identifies a single cart line. Ambiguous codes require `rowId`.
- Existing `addCost($name, $price)` calls without a mode retain their legacy behavior.
- The current version can restore legacy stored carts containing product collections only.
- Older package versions do not understand the new versioned snapshot structure.
- Applications generating invoices with adjustments should use `Cart::summary()` instead of rebuilding final bases from `Cart::content()`.
- `totalCost()` and `totalDiscount()` are informational components and must not be applied again to `Cart::total()`.
