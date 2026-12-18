# Laravel Shopping Cart — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

El proyecto sigue el [versionado semántico](https://semver.org/).

## 3.2.0 - 2026-12-18

### Novedades

- `JeleDev\Shoppingcart\PriceCalculator` ofrece `taxRate()`, `tax()`, `priceWithTax()` y `calculate()` para calcular [precios unitarios sin carrito](README.es.md#precios-unitarios-sin-carrito). Comparte el cálculo unitario de `CartItem` sin acceder a sesiones ni a la base de datos. Se conservan el IVA de línea y la liquidación del documento.

## 3.1.1 - 2026-12-18

### Cambios

- Se actualizaron ambas guías con la matriz de compatibilidad verificada, la limitación de instalación en Laravel 10 y ejemplos de totales de factura y operaciones con carritos almacenados.
- Se añadió PHP 8.5 para Illuminate 12 en el [flujo principal](.github/workflows/tests.yml). El [flujo legacy](.github/workflows/tests-legacy.yml) cubre Illuminate 10 con PHP 8.1–8.3 y retira la fila de PHP 8.4. Ambos flujos comprueban la versión de PHP, los componentes Illuminate instalados y los requisitos de plataforma.
- La suite completa de PHPUnit pasó localmente en las 13 combinaciones de la [tabla de compatibilidad](README.es.md#requisitos-y-compatibilidad). Se conservan las restricciones públicas de dependencias.

### Seguridad

- CI audita las dependencias resueltas. Solo las pruebas aisladas de Illuminate 10 permiten `PKSA-4m8w-st5d-6d84` y `PKSA-f7y1-63y2-26n7` durante la resolución. Carbon 2.73.0 sigue afectado por ambos problemas de consumo excesivo de CPU. La auditoría mantiene visibles los dos avisos y cualquier aviso imprevisto hace fallar el trabajo. Las excepciones no se aplican a los consumidores.

## 3.1.0 - 2026-12-15

### Novedades

- Compatibilidad con Laravel / Illuminate 13 desde PHP 8.3. El paquete conserva el requisito de PHP `^8.1`.
- Cobertura en GitHub Actions para Laravel 13 con PHP 8.3, 8.4 y 8.5.

### Cambios

- El [flujo principal](.github/workflows/tests.yml) prueba las nueve combinaciones con compatibilidad activa de Laravel 11 a 13 en cada push y pull request. Un [flujo legacy independiente](.github/workflows/tests-legacy.yml) contempla las cuatro combinaciones de Laravel 10 (PHP 8.1–8.4) semanalmente y de forma manual.
- CI usa `actions/checkout@v7.0.1` y restricciones temporales de Composer. Mantiene `illuminate/database` e `illuminate/config` en `require-dev` y verifica la versión mayor de cada componente Illuminate instalado.

### Limitación conocida

El paquete mantiene la compatibilidad legacy declarada con Laravel 10, pero la resolución de dependencias bloquea sus pruebas. Laravel 10 requiere Carbon 2.x. Composer bloquea todas las versiones 2.x disponibles hasta la 2.73.0 por `PKSA-4m8w-st5d-6d84` y `PKSA-f7y1-63y2-26n7`. Las versiones anteriores a 2.72.6 también están afectadas por `PKSA-csyb-yc4p-mnbs`.

## 3.0.1 - 2026-12-01

### Cambios

- El paquete Composer cambió de nombre de `edwinylil1/laravelshoppingcart` a `ahinest/laravelshoppingcart`. El nuevo paquete declara el nombre anterior en `replace`. Sin cambios funcionales.

## 3.0.0 - 2026-09-18

### Cambios incompatibles

**v3.0.0 - Fiscal Precision and Integrity**

La actualización desde 2.x requiere una versión mayor por los cambios incompatibles en la semántica pública del IVA, la precisión contable y los tipos de los valores de descuento.

#### Migración

Revisar cómo calculan el IVA las integraciones con 2.x.

```php
// Antes: ahora multiplicaría el IVA de la fila una segunda vez.
$totalTax = $item->tax * $item->qty;
// En 3.x:
$totalTax = $item->tax;
```

`taxTotal` ya corresponde a la fila. No volver a multiplicarlo por cantidad. Revisar los totales esperados GENERAL/PNP/HKA, la precisión configurada y `cart.taxes`. Usar `summary()` para liquidación fiscal con costos y descuentos.

`$discount['value']` puede ser string si se suministró una cadena numérica. No asumir `is_float($discount['value']) === true` ni exigir float mediante tipos estrictos sin conversión explícita. Esa conversión puede perder precisión. Conservar el valor original para decisiones monetarias exactas.

La tabla `shopping_cart` no forma parte de la instalación obligatoria del paquete. Solo se necesita para la persistencia explícita mediante `store()`, `restore()` o `merge()`. `restore()` incorpora el snapshot almacenado a la sesión activa y después elimina ese registro persistido. `merge()` incorpora sus productos y metadatos sin consumir el snapshot, por lo que puede volver a utilizarse posteriormente.

Consultar la [guía de actualización de 2.x a 3.x](docs/adjustments.es.md#actualización-desde-2x-a-3x) antes de desplegar.

### Novedades

- `FiscalCalculator` como autoridad central interna para las estrategias fiscales y la validación del catálogo.
- Precisión monetaria configurable de 0 a 4 decimales y snapshots v3 con precisión explícita.
- `Money::compare()` para comparaciones decimales exactas de numeric-string, incluida notación científica. Soporte de estos valores sin pérdida de dígitos en Money y descuentos. Los floats siguen siendo aproximados y se normalizan a 15 cifras significativas.
- Validación semántica de costos, descuentos y observaciones persistidos, compartida por sesión y snapshots.
- Validación de `fixedUnits` mediante estados enteros alcanzables a través de cambios sucesivos de precisión 0..4.
- Cobertura de atomicidad de `restore()` y `merge()` ante fallos de validación de productos, metadatos y snapshots.
- `git diff --check HEAD^ HEAD` revisa cambios confirmados en Git.

### Cambios

- `CartItem::tax` representa el IVA de la fila completa. `taxTotal` presenta ese mismo IVA. `unitTax` y `priceTax` conservan semántica unitaria.
- GENERAL cuantiza la base completa `qty × price`, calcula IVA HALF_UP por fila y suma por alícuota.
- PNP calcula IVA sobre la base completa sin cuantizar (`raw qty × price`), trunca por fila y suma los impuestos individuales.
- HKA agrupa bases cuantizadas por alícuota, calcula IVA fiscal HALF_UP y reconcilia impuestos individuales dentro de cada alícuota. El residuo positivo va al mayor IVA provisional. El negativo se resta en orden sin bajar ninguna fila de cero. Los empates se resuelven por mayor base y luego por menor `rowId` lexicográfico.
- `cart.format.decimals` controla aritmética monetaria/fiscal y presentación, no solo formato. Cuantización, reparto y reconciliación operan en unidades menores enteras. Las entradas float no adquieren precisión decimal arbitraria.
- Los descuentos fijos conservan `fixedUnits`. `discount.value` conserva el tipo solicitado `int|float|numeric-string` y los strings exactos. Los cambios de precisión reescalan unidades sin reconstruir información perdida desde `value`.
- Snapshots v3 y metadatos conservan la escala. `restore()`/`merge()` validan integridad antes de incorporar datos, y `merge()` simula las acumulaciones completas antes de mutar sesión.
- El catálogo exige exactamente las claves 0, 1, 2 y 3, nombres no vacíos y únicos ignorando mayúsculas y espacios exteriores, y tasas numéricas, finitas y no negativas.

### Correcciones

- Rechazo incorrecto de `fixedUnits` legítimos tras redondeos sucesivos, como `12345 → 1235 → 124` en la ruta 4 → 3 → 2. Se siguen rechazando unidades históricamente imposibles.
- Pérdida de precisión al convertir numeric-string de descuentos a float y cruces artificiales de frontera al cuantizar importes.
- Aceptación de numeric-string negativos diminutos como `-1e-9999` en precios, costos y descuentos, y de porcentajes exactamente superiores a 100 que un float no distinguía.
- Acumulaciones de cantidades inválidas en `add()`, `addCartItem()`, `merge()` y fusiones de `update()`, detectadas antes de modificar productos, descuentos o emitir eventos de éxito.
- Aceptación de productos o metadatos corruptos por `restore()`/`merge()`, y mutaciones parciales cuando el destino era inválido.
- Omisión silenciosa de líneas con alícuotas inválidas. Los catálogos incompletos y alícuotas desconocidas en snapshots provocan excepciones controladas.
- Impuestos individuales negativos durante reconciliación HKA, recálculo PNP sobre bases agrupadas y cálculo GENERAL mediante IVA unitario multiplicado por cantidad.

### Compatibilidad

- La versión 3.0.0 mantuvo la compatibilidad con Laravel/Illuminate 10, 11 y 12 y PHP mínimo 8.1. Laravel 11 y 12 requieren PHP 8.2 o posterior según sus dependencias.
- La persistencia del carrito en base de datos es opcional. El carrito activo, sus productos y los metadatos de ajustes funcionan mediante la sesión configurada de Laravel. La tabla `shopping_cart` solo es necesaria al utilizar `store()`, `restore()` o `merge()`.
- Si la aplicación utiliza `SESSION_DRIVER=database`, la tabla de sesiones requerida por Laravel es independiente de la tabla opcional `shopping_cart` del paquete.
- Los snapshots legacy y v2 válidos siguen pudiendo restaurarse. La versión 2 conserva su precisión histórica de dos decimales y los rowId históricos no se regeneran durante `restore()`.
- Los snapshots v3 incorporan precisión explícita y no deben ser consumidos por versiones antiguas del paquete.
- El catálogo debe contener exactamente 0/1/2/3. Configuraciones que eliminen categorías o agreguen claves fiscales adicionales ya no son válidas. `name` y `value` siguen siendo configurables dentro de las reglas indicadas.

## 2.0.1 - 2026-09-16

### Novedades

- Compatibilidad oficial con Laravel / Illuminate 12.
- Pruebas automatizadas de compatibilidad para las versiones soportadas de PHP e Illuminate mediante GitHub Actions.

### Correcciones

- Corregidas las restricciones de compatibilidad de PHP e Illuminate declaradas por el paquete.
- Eliminadas las declaraciones obsoletas de compatibilidad con Laravel 7, 8 y 9.
- Alineadas las dependencias Illuminate de ejecución y desarrollo con las versiones realmente soportadas por el paquete.

### Compatibilidad

La matriz de pruebas automáticas de 2.0.1 cubría estas combinaciones.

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

PHP 8.1 se mantiene como requisito mínimo del paquete. Laravel / Illuminate 11 y 12 requieren PHP 8.2 o superior.

## 2.0.0 - 2026-09-15

### Cambios incompatibles

Esta es una versión mayor porque algunos comportamientos existentes pueden requerir cambios en las aplicaciones consumidoras.

#### Migración

Antes de actualizar desde 1.x, revisar los siguientes puntos.

- Deje de generar o depender de hashes `rowId` calculados por la aplicación.
- Revise el código que utiliza `subtotal()`, ya que ahora incluye los ajustes aplicados y costos ITEM.
- Utilice `summary()` para generar documentos fiscales que contengan costos o descuentos.
- No sume `totalCost()` a `total()` ni reste `totalDiscount()` de éste.
- Revise los totales fiscales si la aplicación depende del comportamiento de redondeo de GENERAL, HKA o PNP.

### Novedades

- Costos adicionales persistentes en modalidades ITEM y PRORATED.
- Soporte de propinas con observaciones estructuradas.
- Descuentos por línea y descuentos generales del documento.
- Descuentos de tipo fijo y porcentual.
- `Cart::summary()` como fuente de la liquidación fiscal final.
- Líneas fiscales estructuradas para productos y costos ITEM.
- Bases fiscales finales agrupadas por alícuota.
- Resolución segura de líneas mediante `rowId` o código de producto inequívoco.
- Métodos de búsqueda `getByRowId()` y `getById()`.
- Persistencia de metadatos de ajustes para costos, descuentos y observaciones.
- Snapshots versionados que contienen productos y metadatos de ajustes.
- Distribución proporcional exacta de costos y descuentos utilizando centavos enteros.
- Cobertura ampliada de pruebas para los drivers fiscales.

### Cambios

- La identidad de una línea ahora está formada por código/id del producto, opciones y alícuota.
- Los nuevos valores de `rowId` incluyen la alícuota como parte de la identidad.
- `add()` acumula cantidad solamente cuando coincide la identidad completa de la línea.
- `update()` es la operación recomendada para modificar una línea existente.
- `subtotal()` ahora representa la base final ajustada e incluye costos ITEM.
- GENERAL calcula el impuesto de cada línea fiscal final y posteriormente suma los impuestos por alícuota.
- HKA agrupa las bases finales por alícuota antes de calcular el impuesto.
- PNP trunca las bases de las líneas de productos, las agrupa por alícuota y trunca el impuesto resultante.
- Los costos ITEM participan en la liquidación fiscal según el driver configurado.
- Los costos PRORATED se incorporan a las bases de los productos antes de descuentos e impuestos.
- Los carritos almacenados utilizan ahora una estructura versionada que contiene contenido y metadatos.
- `destroy()` elimina también los metadatos de ajustes.

### Compatibilidad

- Las aplicaciones no deben generar, reconstruir ni predecir valores de `rowId`.
- La búsqueda mediante código de producto solo puede utilizarse cuando el código identifica una única línea. Los códigos ambiguos requieren `rowId`.
- Las llamadas existentes a `addCost($name, $price)` sin modalidad conservan su comportamiento legacy.
- La versión actual puede restaurar carritos antiguos que contengan únicamente colecciones de productos.
- Las versiones anteriores del paquete no entienden la nueva estructura versionada de snapshots.
- Las aplicaciones que generen facturas con ajustes deben utilizar `Cart::summary()` en lugar de reconstruir las bases finales desde `Cart::content()`.
- `totalCost()` y `totalDiscount()` son componentes informativos y no deben volver a aplicarse sobre `Cart::total()`.
