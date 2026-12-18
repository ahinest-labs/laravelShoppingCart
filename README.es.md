# Laravel Shopping Cart

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

[![CI](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests.yml)
[![Última versión estable](https://img.shields.io/packagist/v/ahinest/laravelshoppingcart)](https://packagist.org/packages/ahinest/laravelshoppingcart)
[![Descargas totales](https://img.shields.io/packagist/dt/ahinest/laravelshoppingcart)](https://packagist.org/packages/ahinest/laravelshoppingcart)
[![Licencia MIT](https://img.shields.io/packagist/l/ahinest/laravelshoppingcart)](https://github.com/ahinest-labs/laravelShoppingCart/blob/main/LICENSE)

## Guía de uso

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Shopping Cart guarda productos y ajustes en la sesión de Laravel. Calcula el IVA por alícuota y proporciona los importes finales para facturar.

## Características

- Calcular [precios unitarios e IVA sin carrito](#precios-unitarios-sin-carrito) para catálogos y API.
- Gestionar cantidades, variantes de producto y carritos independientes. Buscar líneas por `rowId` o código de producto inequívoco.
- Aplicar costos ITEM y PRORATED, propinas, descuentos de línea y de documento, y observaciones estructuradas.
- Calcular el IVA con GENERAL, HKA o PNP a una precisión de 0 a 4 decimales. Usar `content()` para los productos originales y `summary()` para las bases ajustadas de la factura.
- Guardar, restaurar o fusionar carritos en base de datos de forma opcional.

La [guía de ajustes y migración](docs/adjustments.es.md) detalla la API, el orden de cálculo, las reglas de redondeo y los cambios de compatibilidad.

[Instalación](#instalación) · [Configuración](#configuración) · [Uso](#uso) · [API](#api) · [Instancias](#instancias) · [Base de datos](#base-de-datos) · [Colecciones](#colecciones) · [Modelos](#modelos) · [Excepciones](#excepciones) · [Eventos](#eventos) · [Pruebas](#pruebas)

## Requisitos y compatibilidad

El paquete requiere PHP `^8.1` e `illuminate/collections`, `illuminate/support`, `illuminate/session` e `illuminate/events`. Las operaciones del carrito requieren sesión. `PriceCalculator` solo necesita la configuración del paquete. El mínimo efectivo de PHP depende de la versión de Laravel.

| Laravel / Illuminate | PHP mínimo | PHP verificado localmente con PHPUnit |
| --- | --- | --- |
| 10.x (legacy) | 8.1 | 8.1, 8.2, 8.3 |
| 11.x | 8.2 | 8.2, 8.3, 8.4 |
| 12.x | 8.2 | 8.2, 8.3, 8.4, 8.5 |
| 13.x | 8.3 | 8.3, 8.4, 8.5 |

La suite completa pasó en entornos PHP aislados con las versiones de Illuminate indicadas. El [flujo principal](.github/workflows/tests.yml) cubre las ramas 11.x a 13.x en cada push y pull request. La compatibilidad con Laravel 13 comienza en Laravel Shopping Cart 3.1.0.

**Laravel 10.x es una rama legacy.** El [flujo legacy independiente](.github/workflows/tests-legacy.yml) se ejecuta semanalmente y de forma manual. Illuminate 10 requiere Carbon 2.x. Las pruebas pasaron con Carbon 2.73.0 al permitir `PKSA-4m8w-st5d-6d84` y `PKSA-f7y1-63y2-26n7` durante la resolución de dependencias en ese entorno aislado. Ambos [avisos de Carbon](CHANGELOG.es.md#limitación-conocida) siguen visibles en `composer audit --locked`.

**Superar las pruebas no significa que Laravel 10 esté libre de vulnerabilidades.** Las excepciones se limitan a las pruebas legacy. El paquete distribuido y la configuración de los consumidores permanecen intactos. Composer aún puede bloquear una instalación normal con Laravel 10.

## Instalación

```bash
composer require ahinest/laravelshoppingcart
```

También se puede añadir el siguiente requisito a `composer.json` y resolverlo con Composer.

```json
{
    "require": {
        "ahinest/laravelshoppingcart": "^3.1"
    }
}
```

Si la aplicación usa `PriceCalculator`, exige como mínimo la versión 3.2.0 dentro de la serie 3.x.

```bash
composer require ahinest/laravelshoppingcart:^3.2
```

Laravel descubre automáticamente `JeleDev\Shoppingcart\ShoppingcartServiceProvider` y el alias `Cart`. Si se desactiva el descubrimiento, registrar el proveedor manualmente e importar la fachada como se indica en [Uso](#uso).

**Actualización desde 2.x.** Revisar el [historial](CHANGELOG.es.md) y la [guía de actualización](docs/adjustments.es.md#actualización-desde-2x-a-3x). La versión 3 cambia el significado del IVA de línea y el alcance de la precisión monetaria.

## Configuración

Laravel almacena el carrito activo en la sesión que determina `SESSION_DRIVER` (por ejemplo, `file`, `redis` o `database`). Con `SESSION_DRIVER=database`, Laravel necesita su propia tabla de sesiones. La tabla independiente `shopping_cart` es opcional y solo se requiere para la [persistencia en base de datos](#base-de-datos) con `store()`, `restore()` o `merge()`.

Para personalizar los valores predeterminados, publicar `config/cart.php`.

```bash
php artisan vendor:publish --provider="JeleDev\Shoppingcart\ShoppingcartServiceProvider" --tag="config"
```

Activar `cart.destroy_on_logout` para borrar todas las instancias al cerrar sesión. El valor predeterminado es `false`. El punto decimal (`.`) y el separador de miles (vacío por defecto) de `cart.format` solo afectan la presentación.

### Alícuotas

Si se omite la alícuota del producto o se pasa `null`, se usa `cart.default_aliquot`. Estas son las entradas predeterminadas del arreglo de configuración.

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

El catálogo fiscal venezolano exige exactamente las claves **0, 1, 2 y 3**. Los nombres y las tasas son configurables. Cada `name` debe ser una cadena no vacía al recortar espacios y única al ignorar mayúsculas y espacios exteriores. Cada `value` debe ser numérico, finito y no negativo. Los productos y costos ITEM con una alícuota desconocida provocan `InvalidArgumentException`.

### Estrategias fiscales y precisión

Para la facturación en Venezuela, `cart.driver` admite GENERAL, HKA (The Factory HKA) y PNP (Desarrollos PNP). HKA es el predeterminado. `cart.format.decimals` controla los cálculos monetarios, el IVA y la presentación. Admite un entero de **0 a 4** y su valor predeterminado es **2**. Los siguientes cálculos usan dos decimales e IVA del 16 %.

| Driver | Base del producto | Cálculo del IVA |
| --- | --- | --- |
| GENERAL | HALF_UP a la precisión configurada | HALF_UP del IVA por línea fiscal final y suma por alícuota |
| HKA | HALF_UP a la precisión configurada | Agrupa las bases por alícuota, redondea el IVA del grupo con HALF_UP y reconcilia el IVA individual |
| PNP | Truncada para subtotal. Conserva cantidad × precio sin cuantizar para IVA | Trunca IVA por línea fiscal y luego suma los importes individuales |

**GENERAL** redondea la línea completa. Una cantidad de 2 a 10.23 da una base de 20.46 e IVA de 3.2736 → **3.27**. Multiplicar el IVA unitario redondeado por la cantidad daría 1.64 × 2 = 3.28. Dos líneas distintas de 0.03 producen 0.00 + 0.00 en GENERAL, mientras que HKA calcula `(0.03 + 0.03) × 16 % → 0.01`.

**PNP** trunca el IVA de cada línea. Dos líneas de 0.04 producen cada una `truncar(0.04 × 16 %) = 0.00`, para un IVA total de **0.00**. Agrupar antes daría 0.01. Para 3 × 0.023, el IVA sobre la base sin cuantizar de 0.069 es **0.01**, mientras que la base del subtotal es 0.06. PNP nunca calcula el IVA sobre bases agrupadas.

**HKA** reconcilia el IVA provisional de los productos por alícuota. La línea A (3 × 0.34) tiene base 1.02 e IVA provisional 0.16. La línea B (1 × 0.89) tiene IVA provisional 0.14. El IVA agrupado es `1.91 × 16 % → 0.31`, por lo que **A.tax = 0.17 y B.tax = 0.14**.

HKA ordena las líneas originales por IVA provisional descendente, base cuantizada descendente y `rowId` lexicográfico ascendente. La primera recibe toda la diferencia positiva. La diferencia negativa se resta en ese orden sin bajar ninguna línea de cero. La reconciliación es independiente de los ajustes del documento.

### IVA de línea y totales de factura

**`CartItem::tax` es el IVA de toda la línea original.** Esto incluye `toArray()`, `toJson()` y `json_encode(Cart::content())`. `taxTotal` formatea el mismo importe. `total` suma el IVA de línea a la base cuantizada. `price` y `unitTax` son unitarios, al igual que `priceTax = price + unitTax`. No volver a multiplicar `item.tax` por cantidad.

`content()`, `get()`, `getById()` y `getByRowId()` conservan los objetos originales y aportan contexto fiscal sin guardar sobrescrituras del IVA. Un `CartItem` aislado solo tiene IVA HKA provisional. Consultarlo mediante `Cart` para reconciliarlo con la colección vigente.

Todos los drivers agrupan `summary()['bases']` por alícuota. Bases iguales pueden producir distintos `summary()['taxes']`. Los nombres provienen de `cart.taxes`. PNP aplica los costos PRORATED y descuentos asignados a la base sin cuantizar antes de truncar el IVA. Cada costo ITEM es otra línea fiscal. GENERAL redondea su IVA, PNP lo trunca y HKA incorpora su base al grupo. Los costos se registran con HALF_UP a la precisión configurada. La propina y los costos legacy quedan fuera del cálculo del IVA.

`Money` usa unidades menores enteras, con 100 por unidad monetaria a precisión 2 y 1000 a precisión 3. Los campos históricos `cents`, `Money::cents()` y `allocations` usan la escala configurada. Los metadatos de sesión y snapshots v3 guardan la precisión. Los enteros monetarios legacy y v2 usan precisión 2 antes de la conversión, de modo que `cents = 123` histórico representa **1.23**. A precisión 3 equivale a 1230 unidades menores. Leer 123 directamente a esa escala daría 0.123 por error. Al reducir la precisión se redondea cada operación almacenada con HALF_UP.

Consultar la [guía de ajustes](docs/adjustments.es.md) para las fórmulas, la conversión de precisión y los límites de reconciliación HKA.

## Uso

En una petición de Laravel con sesión activa, comenzar con un carrito vacío y la configuración predeterminada. Importar la fachada una vez para los ejemplos del carrito.

```php
use JeleDev\Shoppingcart\Facades\Cart;

$item = Cart::add('P001', 'Martillo', 2, 10.23, 0);
$rowId = $item->rowId;
$summary = Cart::summary();

echo Cart::total(); // 23.73
```

El subtotal es 20.46 y el IVA es 3.27. Cada sección comienza un ejemplo nuevo. Usar `$item->rowId` del resultado de `add()` para buscar una línea. Los ejemplos con códigos de producto suponen una sola línea coincidente.

### Precios unitarios sin carrito

`JeleDev\Shoppingcart\PriceCalculator` está disponible desde v3.2.0. Lee la configuración vigente de Laravel. No crea productos, objetos `CartItem` ni instancias del carrito. Tampoco accede a sesiones, consulta la base de datos ni emite eventos del carrito.

#### Catálogo

Usar el precio unitario original sin IVA. El segundo argumento opcional es una clave de `cart.taxes` (0–3). Si se omite o se pasa `null`, se usa `cart.default_aliquot`. Con la configuración predeterminada, un precio de 100 produce estos valores.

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

El precio admite enteros, flotantes y cadenas numéricas. Los precios inválidos, negativos, no finitos o fuera de rango, las claves desconocidas, los catálogos inválidos y la precisión monetaria inválida provocan `InvalidArgumentException`. El límite del precio sin IVA es 1 000 000 000. `taxRate()` y `tax_rate` conservan el tipo del porcentaje configurado. Los importes son números sin formato.

`driver` indica la estrategia unitaria efectiva. GENERAL y HKA redondean el IVA unitario con HALF_UP. PNP lo trunca. Si `cart.driver` es desconocido, el cálculo unitario usa GENERAL y la liquidación fiscal del carrito usa HKA. `decimals` refleja `cart.format.decimals` (0–4).

#### Formato del precio con IVA

Usa `number_format()` al mostrar el precio. Con la configuración predeterminada, `$gross` conserva el valor numérico `1160.143` y `$display` contiene la cadena `"1160.14"`. Con coma decimal y punto de miles, la misma cantidad se muestra como `"1.160,14"`.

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

#### Precio unitario y total de factura

`price` conserva el precio unitario original como flotante, igual que `CartItem::price`. Solo se cuantiza el IVA. `tax` coincide con `CartItem::unitTax` y `price_tax` con la propiedad numérica `CartItem::priceTax`. La suma puede tener más decimales que el IVA. Al 16 % con dos decimales, GENERAL calcula un IVA unitario de 0.01 sobre 0.03125 y un precio con IVA de 0.04125. Una línea de una unidad tiene una base redondeada de 0.03 y un IVA de línea de 0.00.

Para dos unidades a 10.23, GENERAL calcula 1.64 de IVA por unidad y 3.27 para toda la línea. Usar `CartItem::tax` para el IVA de la línea original y `Cart::summary()` para el documento final, incluidos los ajustes y las reglas de agrupación del driver. Multiplicar el IVA unitario por la cantidad daría 3.28.

#### API Resource

Pasar los atributos `price` y `aliquot` ya cargados del producto para exponer el desglose completo.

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

#### Modelo Eloquent

Un accesor permite consultar el precio con IVA mediante `$product->price_with_tax`. Con `price = 100` y `aliquot = 2`, la tasa reducida predeterminada da 108.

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

## Personalización

Implementar `JeleDev\Shoppingcart\Contracts\Buyable` para proporcionar identificador, descripción y precio. El trait opcional `JeleDev\Shoppingcart\CanBeBought` lee propiedades declaradas para la descripción y el precio. Los atributos dinámicos de Eloquent requieren una implementación explícita. Al crear la línea se pasan opciones como arreglo y se usa la alícuota predeterminada. Al actualizar se pasa `CartItemOptions` y se conserva la alícuota actual. Para aportar una clave estable de almacenamiento, implementar `JeleDev\Shoppingcart\Contracts\InstanceIdentifier::getInstanceIdentifier()`.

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

`Cart::add()` devuelve un `CartItem`. Recibe el código o ID del producto, nombre, cantidad positiva, precio unitario sin IVA, alícuota y opciones. Si se omite la alícuota, se usa `cart.default_aliquot`. Una alícuota explícita debe existir en `cart.taxes` (claves 0, 1, 2 y 3).

**Identidad de línea = código o ID del producto + opciones + alícuota.** Participan todas las opciones, incluidas `image`, `color`, `size`, `presentation` y `variant`. Los campos `name`, `price` y `qty` no afectan la identidad.

```php
Cart::add('P001', 'Martillo', 1, 10.00, 0, ['image' => '/img/martillo.jpg']);
$item = Cart::add('P001', 'Martillo', 2, 10.00, 0, ['image' => '/img/martillo.jpg']);
// Una línea P001 con qty = 3 y options.image = /img/martillo.jpg
```

Repetir `add()` con la misma identidad acumula la cantidad. Cambiar una opción o la alícuota crea otra línea, como en esta llamada sin imagen.

```php
Cart::add('P001', 'Martillo', 1, 10.00, 0, []);
// Línea distinta de P001 con ['image' => '/img/martillo.jpg'].
```

Cuando la identidad coincide, `add()` aplica el último nombre, precio y demás atributos a la cantidad acumulada. Para editar la línea existente, usar `update()`.

La variante con arreglo requiere `id`, `name`, `qty` y `price`. Las claves `aliquot` y `options` son opcionales.

```php
Cart::add(['id' => 'P002', 'name' => 'Alicate', 'qty' => 1, 'price' => 12.00]);
```

### update

`Cart::update()` acepta un `rowId` o un código que identifique una sola línea. Permite cambiar cantidad, nombre, precio, alícuota, opciones o atributos aportados por un `Buyable`.

Para los botones `+` y `−`, pasar la cantidad deseada. Para aumentarla en una unidad, elegir una de estas alternativas.

```php
$item = Cart::get($rowId);
Cart::update($rowId, $item->qty + 1);
```

Cuando P001 identifica una sola línea, también se puede usar el código.

```php
$item = Cart::get('P001');
Cart::update('P001', $item->qty + 1);
```

`update()` conserva los valores omitidos. Tras crear la línea se puede cambiar la cantidad sin volver a llamar a `add()` ni reenviar nombre, precio, alícuota, opciones o imagen.

```php
$item = Cart::add(
    'P001',
    'Martillo',
    1,
    10.00,
    0,
    ['image' => '/img/martillo.jpg']
);

// Posteriormente, desde el carrito:
Cart::update($item->rowId, 2);
// Solo cambia qty. La línea conserva id, name, price, aliquot y options.image.
```

Llamar a `Cart::add('P001', 'Martillo', 1, 10.00, 0, [])` crearía otra línea porque `[]` difiere de `['image' => '/img/martillo.jpg']`.

Para otros cambios se admite un arreglo parcial o un `$product` que implemente `Buyable`.

```php
$item = Cart::update($rowId, ['name' => 'Nuevo nombre', 'price' => 11.00]);
$item = Cart::update($item->rowId, $product); // $product implementa Buyable
```

Cambiar las opciones o la alícuota puede cambiar el `rowId`. Conservar el identificador del objeto devuelto. Si ya existe la identidad de destino, las cantidades se suman. Una cantidad de cero o menos elimina la línea.

### content

`content()` devuelve una colección de Laravel con los objetos `CartItem` de la instancia activa. Encadenar `instance()` para cambiar de carrito antes de leer la colección.

```php
Cart::content();
Cart::instance('wishlist')->content();
```

### get

`get()`, `update()` y `remove()` aceptan un `rowId` o un código de producto que identifique una sola línea.

```php
Cart::get('P001');
Cart::update('P001', 2);
Cart::remove('P001');
```

Si P001 tiene variantes roja y azul o varias combinaciones de opciones y alícuotas, los tres métodos lanzan `AmbiguousItemException` al recibir ese código. Usar el `rowId` específico obtenido del `CartItem` o de `content()`. La aplicación nunca debe calcularlo ni predecirlo.

```php
$item = Cart::get($rowId);
```

La búsqueda intenta primero el `rowId` exacto y después el código. Si no existe
la línea, lanza `InvalidRowIDException`. La [guía de identidad](docs/adjustments.es.md#api-pública)
detalla las búsquedas explícitas `getByRowId()` y `getById()`.

### search

`search()` filtra la colección mediante una función. Este ejemplo busca todos los productos llamados `tubo`.

```php
$matches = Cart::search(function ($cartItem, $rowId) {
    return $cartItem->name === 'tubo';
});
```

### total

`total()` devuelve el importe formateado a pagar, incluidos IVA, costos, descuentos y propina. `totalCost()` y `totalDiscount()` ya están incluidos. El formato numérico se configura en `cart.format`.

```php
Cart::total();
```

Al inyectar `JeleDev\Shoppingcart\Cart $cart`, las propiedades `$cart->total`, `$cart->tax` y `$cart->subtotal` también exponen los resultados de los métodos correspondientes.

### tax

`tax()` devuelve el IVA por alícuota sobre las bases finales de productos y costos ITEM, incluidos prorrateos y descuentos. Excluye la propina y los costos legacy.

```php
Cart::tax();
```

Ejemplo de salida JSON con HKA, la alícuota 1 renombrada a `CUSTOM NAME` y una única base LUXURY de 6.48 al 31 %.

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

Los importes de IVA son numéricos. `cart.format.decimals` determina la precisión. Los separadores solo afectan la presentación.

### subtotal

`subtotal()` formatea las bases finales de productos y costos ITEM después de prorrateos y descuentos. Excluye IVA, propina y costos legacy.

```php
Cart::subtotal();
```

### count

`count()` suma las cantidades. Dos tubos y un televisor cuentan como tres unidades.

```php
Cart::count();
```

### addCost

Los costos persisten por instancia, incluso mediante `store()` y `restore()`. La llamada de dos argumentos añade un recargo legacy sin IVA, por ejemplo una comisión de transacción. Usar `prorated` para repartir un flete o `item` y una alícuota para una línea fiscal independiente. El nombre reservado `tip` no admite modalidad ni alícuota.

```php
$name = 'transaction';
$price = 2.50;
Cart::addCost($name, $price);
Cart::addCost('freight', 10, 'prorated');
Cart::addCost('installation', 20, 'item', 0);
Cart::addCost('tip', 5);
```

### getCost

Después de `addCost()`, `getCost()` devuelve la suma formateada por nombre o cero formateado si no hay coincidencias. `costDetails()` devuelve las operaciones estructuradas correspondientes.

```php
$name = 'transaction';
Cart::getCost($name);
Cart::costDetails($name);
```

### summary

`summary()` devuelve el desglose final de la factura. Las bases de los productos ya incluyen prorrateos y descuentos. Cada costo PRORATED se reparte sobre las bases originales positivas de los productos. Se aplican primero los descuentos de línea y luego los de documento, en orden de registro dentro de cada grupo. Cada descuento se limita a la base elegible restante. El reparto usa el método del mayor resto y desempata por orden lexicográfico ascendente de `rowId`. Los costos ITEM se incorporan después de los descuentos y antes del IVA.

```php
$item = Cart::add('P003', 'Kit', 1, 100, 0);
Cart::addDiscountToItem($item->rowId, 'percentage', 10, 'Promo');
Cart::addDiscount('fixed', '5.00', 'Coupon');
Cart::addObservation('Order 42');
$summary = Cart::summary();
$notes = Cart::observations();
```

Con el carrito vacío y la configuración predeterminada, la base pasa de 100 a 90 y luego a 85. El IVA es 13.60 y el total es 98.60. `observations()` combina notas manuales con registros automáticos de propina y descuentos.

### remove

Eliminar una línea y sus descuentos por `rowId`. También se puede usar un código de producto único. Un código ambiguo provoca `AmbiguousItemException`.

```php
Cart::remove($rowId);
```

Llamada equivalente con un código de producto único.

```php
Cart::remove('P001');
```

### destroy

`destroy()` elimina productos y metadatos de ajustes de la instancia activa. Las demás instancias y los snapshots almacenados se conservan.

```php
Cart::destroy();
```

### Instancias

`instance()` selecciona el carrito activo hasta el siguiente cambio en el mismo objeto. La instancia predeterminada es `shopping_cart`, por lo que `Cart::content()` equivale inicialmente a `Cart::instance('shopping_cart')->content()`.

```php
Cart::instance('Instance name');
Cart::instance('shopping')->add('code', 'Product 1', 1, 9.99);
Cart::content();

Cart::instance('wishlist')->add('code', 'Product 2', 1, 19.95, 1, ['image' => '/img/product.jpg']);
Cart::content();

Cart::instance('shopping')->content();
Cart::instance('wishlist')->count();
```

### Base de datos

> **La persistencia en base de datos es opcional.** El carrito activo, los ajustes y las observaciones funcionan mediante la sesión de Laravel.

[Configuración de base de datos](#configuración-de-base-de-datos) · [Guardar el carrito](#guardar-el-carrito) · [Restaurar el carrito](#restaurar-el-carrito) · [Fusionar un carrito almacenado](#fusionar-un-carrito-almacenado)

| Función | Sesión de Laravel | Tabla `shopping_cart` |
| --- | --- | --- |
| Carrito activo | Requerida | No requerida |
| Productos | Sí | No requerida |
| Costos y descuentos | Sí | No requerida |
| Observaciones | Sí | No requerida |
| `summary()` / totales / impuestos | Sí | No requerida |
| `store()` | Sí | Requerida |
| `restore()` | Sí | Requerida |
| `merge()` de carrito persistido | Sí | Requerida |

#### Configuración de base de datos

La conexión predeterminada proviene de `DB_CONNECTION` y usa `mysql` como alternativa. Publicar la configuración para personalizar `cart.database.connection` o `cart.database.table` en `config/cart.php`.

```bash
php artisan vendor:publish --provider="JeleDev\Shoppingcart\ShoppingcartServiceProvider" --tag="config"
```

Solo para carritos persistidos, publicar la migración en `database/migrations`. Crea `shopping_cart` en la conexión predeterminada. Si se personalizó el nombre de la tabla o la conexión, revisarlos antes de migrar.

```bash
php artisan vendor:publish --provider="JeleDev\Shoppingcart\ShoppingcartServiceProvider" --tag="migrations"
```

```bash
php artisan migrate
```

#### Guardar el carrito

`store($identifier)` guarda productos, metadatos y precisión en un snapshot v3. Usar una clave estable, como el ID o nombre de usuario. La combinación de identificador e instancia debe ser única. Estas llamadas guardan la instancia predeterminada y una instancia con nombre.

```php
Cart::instance('shopping_cart');
Cart::store('username');
Cart::instance('custom name')->store('code');
```

#### Restaurar el carrito

`restore($identifier)` busca el registro de la instancia activa, superpone productos por `rowId`, añade los metadatos y elimina el registro almacenado al finalizar. Si falta, el carrito queda intacto. Se admiten colecciones legacy y snapshots v2 válidos. Las versiones antiguas no pueden leer snapshots v3.

```php
Cart::instance('shopping_cart');
Cart::restore('username');
Cart::instance('custom name')->restore('code');
```

#### Fusionar un carrito almacenado

Usar `merge()` sobre un snapshot existente para conservarlo al incorporarlo. La instancia activa es el destino. El tercer argumento selecciona el origen almacenado (por defecto `shopping_cart`). Pasar `false` como segundo argumento para omitir los eventos de adición por producto.

```php
Cart::instance('shopping_cart');
Cart::merge('username');
Cart::instance('custom name')->merge('code', true, 'custom name');
```

`merge()` devuelve `false` si falta el snapshot. Si existe, suma cantidades de identidades coincidentes, reasigna descuentos de línea, añade metadatos y devuelve `true`. Repetir la operación vuelve a sumar cantidades y ajustes. Tanto `restore()` como `merge()` validan los datos entrantes y activos antes de aplicar cambios.

### Colecciones

La colección de Laravel que devuelve `content()` admite todos los métodos de colección. Se pueden contar líneas distintas o agrupar variantes por ID de producto.

```php
Cart::content()->count();
Cart::content()->groupBy('id');
```

### Modelos

Al pasar un modelo `Buyable` a `add()`, se asocia automáticamente. Para asociarlo manualmente, elegir una de las siguientes alternativas. El ejemplo supone que existe un modelo `App\Models\Product` con un registro cuya clave es `code`. La propiedad `model` invoca `find()` con el ID del producto.

```php
use App\Models\Product;

$cartItem = Cart::add('code', 'Product name', 1, 9.99);
Cart::associate($cartItem->rowId, Product::class);

// Alternativas
// $cartItem->associate(Product::class);
// Cart::add('code', 'Product name', 1, 9.99)->associate(Product::class);

foreach (Cart::content() as $row) {
    $product = $row->model;
    if ($product !== null) {
        echo e($row->qty . ' × ' . $product->name . ' — ' . $product->description);
    }
}
```

### Excepciones

| Excepción | Causa |
| --- | --- |
| `CartAlreadyStoredException` | `store()` encuentra el mismo identificador e instancia. |
| `InvalidRowIDException` | La línea solicitada no existe en el carrito activo. |
| `UnknownModelException` | `Cart::associate()` recibe un nombre de clase inexistente. |
| `AmbiguousItemException` | Varias líneas comparten código de producto. Usar `rowId`. |
| `InvalidArgumentException` | Entrada, alícuota, precisión o datos del snapshot inválidos. |
| `DomainException` | Base negativa o reparto de un importe positivo sin base positiva. |

### Eventos

| Evento | Momento | Parámetro |
| --- | --- | --- |
| `cart.adding` | Antes de insertar mediante `addCartItem()` | `CartItem` entrante |
| `cart.added` | Al agregar la línea | `CartItem` agregado |
| `cart.updated` | Al actualizar la línea | `CartItem` actualizado |
| `cart.removed` | Al eliminar la línea | `CartItem` eliminado |
| `cart.stored` | Al guardar el snapshot | — |
| `cart.restored` | Al restaurar el snapshot en sesión | — |
| `cart.merged` | Al fusionar el carrito almacenado con la instancia activa | — |

## Arquitectura

`ShoppingcartServiceProvider` vincula `cart` con `Cart` en el contenedor de Laravel. La fachada resuelve este vínculo. `Cart` coordina sesiones, eventos y persistencia. `CartItem` y `CartItemOptions` representan productos y opciones. `CartAdjustments` prepara la liquidación con `Money` para las unidades monetarias y `FiscalCalculator` para el IVA.

## Pruebas

En una copia limpia del repositorio, instalar las dependencias de desarrollo con una versión de PHP de la matriz activa y `pdo_sqlite` habilitado. PHPUnit `^10.5` usa `phpunit.xml` y SQLite en memoria para las pruebas de persistencia.

```bash
composer install
composer test
```

Consultar las [ejecuciones principales](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests.yml) y las [ejecuciones legacy](https://github.com/ahinest-labs/laravelShoppingCart/actions/workflows/tests-legacy.yml) por separado.

## Seguridad

Autorizar en la aplicación el acceso a cada carrito guardado. Conservar los snapshots serializados en almacenamiento de confianza y evitar datos serializados enviados por clientes. Comunicar problemas de seguridad en privado al [mantenedor](mailto:devvillegas@proton.me).

## Contribuir

Crear un fork del repositorio y enviar los cambios mediante un pull request en GitHub. Para hacer seguimiento, [escribir a EVillegas](mailto:devvillegas@proton.me).

### Donaciones

- PayPal · `devvillegas@proton.me`
- Binance Pay · `359233003`

## Historial de cambios

[Historial de versiones](CHANGELOG.es.md)

## Licencia

[MIT](LICENSE)
