<?php

namespace JeleDev\Shoppingcart;

/**
 * Consulta el IVA y el precio unitario con la configuración vigente de Laravel.
 *
 * No requiere productos, sesión ni persistencia. Los resultados son unitarios y
 * no incorporan ajustes, cantidades ni la reconciliación de Cart::summary().
 */
final class PriceCalculator
{
    /**
     * Devuelve el porcentaje configurado y conserva su tipo, incluso si es una cadena numérica.
     *
     * @param int|string|null $aliquot Clave del catálogo o null para cart.default_aliquot.
     * @return int|float|numeric-string
     * @throws \InvalidArgumentException Si el catálogo o la alícuota son inválidos.
     */
    public static function taxRate(mixed $aliquot = null): int|float|string
    {
        return FiscalCalculator::taxRate($aliquot ?? config('cart.default_aliquot'));
    }

    /**
     * Calcula el IVA de una unidad a la precisión configurada.
     *
     * @param int|float|numeric-string $price Precio original sin IVA.
     * @param int|string|null $aliquot Clave del catálogo o null para la predeterminada.
     * @throws \InvalidArgumentException Si el precio, la alícuota o la configuración son inválidos.
     */
    public static function tax(mixed $price, mixed $aliquot = null): int|float
    {
        return self::calculate($price, $aliquot)['tax'];
    }

    /**
     * Devuelve el precio original más el IVA unitario sin aplicar formato de presentación.
     *
     * @param int|float|numeric-string $price Precio original sin IVA.
     * @param int|string|null $aliquot Clave del catálogo o null para la predeterminada.
     * @throws \InvalidArgumentException Si el precio, la alícuota o la configuración son inválidos.
     */
    public static function priceWithTax(mixed $price, mixed $aliquot = null): float
    {
        return self::calculate($price, $aliquot)['price_tax'];
    }

    /**
     * Desglosa el precio unitario e identifica el driver efectivo y la precisión del IVA.
     *
     * @param int|float|numeric-string $price Precio finito no negativo dentro del rango de Money.
     * @param int|string|null $aliquot Clave del catálogo o null para la predeterminada.
     * @return array{price: float, aliquot: int|string, tax_rate: int|float|numeric-string,
     *     tax: int|float, price_tax: float, driver: string, decimals: int}
     * @throws \InvalidArgumentException Si fallan la validación monetaria o la fiscal.
     */
    public static function calculate(mixed $price, mixed $aliquot = null): array
    {
        $price = FiscalCalculator::unitPrice($price);
        $aliquot ??= config('cart.default_aliquot');
        $rate = FiscalCalculator::taxRate($aliquot);
        $driver = FiscalCalculator::unitDriver();
        $tax = FiscalCalculator::unitTax($price, $rate, $driver);

        return [
            'price' => $price,
            'aliquot' => $aliquot,
            'tax_rate' => $rate,
            'tax' => $tax,
            'price_tax' => FiscalCalculator::priceWithTax($price, $tax),
            'driver' => $driver,
            'decimals' => Money::decimals(),
        ];
    }
}
