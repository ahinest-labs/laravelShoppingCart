<?php

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\DatabaseManager;
use Illuminate\Events\Dispatcher;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\SessionManager;
use JeleDev\Shoppingcart\Cart;
use JeleDev\Shoppingcart\CartItem;
use JeleDev\Shoppingcart\PriceCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Comprueba la API sin carrito y contrasta los importes unitarios con la liquidación real. */
final class PriceCalculatorTest extends TestCase
{
    private Container $previous;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $app = new Container();
        Container::setInstance($app);
        $app->instance('config', new Repository(['cart' => require __DIR__ . '/../config/cart.php']));
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    public function testOnlyConfigurationIsResolvedWithoutSessionDatabaseOrEvents(): void
    {
        $before = config('cart');
        app()->beforeResolving(static function ($service): void {
            if ($service !== 'config') {
                self::fail("Acceso inesperado al servicio $service");
            }
        });

        self::assertSame(16.0, PriceCalculator::taxRate());
        self::assertSame(1.64, PriceCalculator::tax('10.23'));
        self::assertEqualsWithDelta(11.87, PriceCalculator::priceWithTax('10.23'), 1e-12);
        self::assertSame([
            'price' => 100.0,
            'aliquot' => 0,
            'tax_rate' => 16.0,
            'tax' => 16,
            'price_tax' => 116.0,
            'driver' => 'HKA',
            'decimals' => 2,
        ], PriceCalculator::calculate(100));
        self::assertSame($before, config('cart'));
    }

    public static function combinations(): iterable
    {
        foreach (['GENERAL', 'HKA', 'PNP'] as $driver) {
            foreach ([16.0, 0.0, 8.0, 31.0] as $aliquot => $rate) {
                foreach (range(0, 4) as $decimals) {
                    yield "$driver/$aliquot/$decimals" => [$driver, $aliquot, $rate, $decimals];
                }
            }
        }
    }

    #[DataProvider('combinations')]
    public function testUnitAmountsMatchCartItem(string $driver, int $aliquot, float $rate, int $decimals): void
    {
        config(['cart.driver' => $driver, 'cart.format.decimals' => $decimals]);
        $price = '1.234567e1';
        $item = new CartItem('A', 'A', $price, $aliquot);
        $item->setQuantity(3);

        self::assertSame([
            'price' => $item->price,
            'aliquot' => $aliquot,
            'tax_rate' => $rate,
            'tax' => $item->unitTax,
            'price_tax' => $item->priceTax,
            'driver' => $driver,
            'decimals' => $decimals,
        ], PriceCalculator::calculate($price, $aliquot));
        self::assertSame($rate, PriceCalculator::taxRate($aliquot));
        self::assertSame($item->unitTax, PriceCalculator::tax($price, $aliquot));
        self::assertSame($item->priceTax, PriceCalculator::priceWithTax($price, $aliquot));
        self::assertSame($item->unitTax, CartItem::calculateTaxes(price: $item->price, tax_rate: $rate));
    }

    public function testDefaultsCustomRatesAndConfigurationChangesAreAppliedOnEachCall(): void
    {
        config([
            'cart.default_aliquot' => '2',
            'cart.taxes.2.name' => 'Especial',
            'cart.taxes.2.value' => '12.50',
            'cart.format.decimal_point' => ',',
            'cart.format.thousand_separator' => '.',
        ]);

        self::assertSame('12.50', PriceCalculator::taxRate(null));
        self::assertSame('2', PriceCalculator::calculate(8, null)['aliquot']);
        self::assertSame(PriceCalculator::calculate(8), PriceCalculator::calculate(8, '2'));
        self::assertSame(125.25, PriceCalculator::tax('1002.00'));
        self::assertSame(1127.25, PriceCalculator::priceWithTax(1002.0, null));
        self::assertSame(16, PriceCalculator::tax(100, 0));
        self::assertSame(0, PriceCalculator::tax(100, '1'));
        config(['cart.taxes.2.value' => 150]);
        self::assertSame(150, PriceCalculator::taxRate());
        self::assertSame(20.0, PriceCalculator::priceWithTax(8));
    }

    public function testRoundingAndTruncationAtEveryPrecision(): void
    {
        config(['cart.taxes.0.value' => 100]);
        $rounded = [2, 1.6, 1.56, 1.556, 1.5556];
        $truncated = [1, 1.5, 1.55, 1.555, 1.5555];
        foreach (['GENERAL', 'HKA', 'PNP'] as $driver) {
            foreach (range(0, 4) as $decimals) {
                config(['cart.driver' => $driver, 'cart.format.decimals' => $decimals]);
                $expected = $driver === 'PNP' ? $truncated[$decimals] : $rounded[$decimals];
                self::assertSame($expected, PriceCalculator::tax(1.55555));
            }
        }
    }

    public function testOriginalUnitPriceIsNeverReplacedByTheQuantizedLineBase(): void
    {
        foreach (['GENERAL', 'HKA'] as $driver) {
            config(['cart.driver' => $driver]);
            $item = new CartItem('A', 'A', '0.03125', 0);
            $item->setQuantity(1);
            $unit = PriceCalculator::calculate('0.03125');
            self::assertSame(0.03125, $unit['price']);
            self::assertSame(0.01, $unit['tax']);
            self::assertSame(0.04125, $unit['price_tax']);
            self::assertSame(0, PriceCalculator::tax('0.031249'));
            self::assertSame('0.03', $item->subtotal);
            self::assertSame(0, $item->tax);
            self::assertSame('0.04', $item->priceTax());
        }

        config(['cart.driver' => 'PNP']);
        self::assertSame(0, PriceCalculator::tax('0.062499'));
        self::assertSame(0.01, PriceCalculator::tax('0.0625'));
        self::assertSame(0.0725, PriceCalculator::priceWithTax('0.0625'));
    }

    public function testUnknownDriverKeepsGeneralForUnitsAndHkaForDocuments(): void
    {
        config(['cart.driver' => 'UNKNOWN', 'session.driver' => 'array']);
        $session = new SessionManager(app());
        $session->extend('array', static fn () => new ArraySessionHandler(120));
        $events = new Dispatcher(app());
        $cart = new Cart($session, $events);
        $cart->add('A', 'A', 1, 0.03, 0);
        $cart->add('B', 'B', 1, 0.03, 0);
        $capsule = new Capsule(app());
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $database = $capsule->getDatabaseManager();
        app()->instance(DatabaseManager::class, $database);
        app()->instance('db', $database);
        $connection = $database->connection();
        $connection->enableQueryLog();

        $before = serialize($session->all());
        $summary = $cart->summary();
        $events->listen('cart.*', static function ($event): void {
            self::fail("Evento de carrito inesperado: $event");
        });
        app()->instance('events', $events);
        app()->instance('session', $session);
        app()->instance('cart', $cart);

        self::assertSame(16.0, PriceCalculator::taxRate());
        self::assertSame(116.0, PriceCalculator::priceWithTax(100));
        self::assertSame('GENERAL', PriceCalculator::calculate(10.23)['driver']);
        self::assertSame(1.64, PriceCalculator::tax(10.23));
        self::assertSame(1.64, CartItem::calculateTaxes(10.23, 16));
        self::assertSame(0, PriceCalculator::tax(0.03));
        self::assertSame(0.01, $summary['tax']);
        self::assertSame($summary, $cart->summary());
        self::assertSame($before, serialize($session->all()));
        self::assertSame([], $connection->getQueryLog());
    }

    public function testUnitTaxDoesNotReplaceLineOrDocumentTax(): void
    {
        config(['session.driver' => 'array']);
        $session = new SessionManager(app());
        $session->extend('array', static fn () => new ArraySessionHandler(120));
        $cart = new Cart($session, new Dispatcher(app()));

        foreach (['GENERAL', 'HKA', 'PNP'] as $driver) {
            config(['cart.driver' => $driver]);
            $cart->instance($driver);
            $item = $cart->add('A', 'A', 2, 10.23, 0);
            $unit = PriceCalculator::calculate('10.23', 0);
            self::assertSame($driver === 'PNP' ? 1.63 : 1.64, $unit['tax']);
            self::assertSame(3.27, $item->tax);
            self::assertSame(3.27, $cart->summary()['tax']);
            self::assertSame('23.73', $cart->total());
        }
    }

    public function testValidPriceBoundaries(): void
    {
        foreach ([0, 0.0, '0', '-0e-999'] as $zero) {
            self::assertSame(0, PriceCalculator::tax($zero));
            self::assertSame(0.0, PriceCalculator::priceWithTax($zero));
        }
        self::assertSame(1160000000.0, PriceCalculator::priceWithTax('1e9'));
    }

    public static function invalidPrices(): iterable
    {
        foreach ([-1, '-1e-9999', '1,25', 'abc', '', null, true, [], new stdClass(), NAN, INF, -INF,
            '1e999', 1000000001, '1000000000.000000001'] as $price) {
            yield [$price];
        }
    }

    #[DataProvider('invalidPrices')]
    public function testAllPriceMethodsRejectInvalidInput(mixed $price): void
    {
        foreach (['tax', 'priceWithTax', 'calculate'] as $method) {
            try {
                PriceCalculator::$method($price, 1);
                self::fail("Precio inválido aceptado por $method");
            } catch (InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    public static function invalidAliquots(): iterable
    {
        foreach ([-1, 4, '00', '1.0', '', 'GENERAL', 1.0, false, true, [], new stdClass()] as $aliquot) {
            yield [$aliquot];
        }
    }

    #[DataProvider('invalidAliquots')]
    public function testInvalidAliquotsAreNotCoerced(mixed $aliquot): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceCalculator::calculate(1, $aliquot);
    }

    public static function invalidConfiguration(): array
    {
        return [
            ['cart.taxes', null],
            ['cart.taxes', []],
            ['cart.taxes.4', ['name' => 'Extra', 'value' => 0]],
            ['cart.taxes.1.name', ' general '],
            ['cart.taxes.3.name', '  '],
            ['cart.taxes.2.value', '-1e-9999'],
            ['cart.taxes.3.value', INF],
            ['cart.taxes.0.value', 'invalid'],
            ['cart.default_aliquot', 4],
            ['cart.default_aliquot', null],
            ['cart.format.decimals', -1],
            ['cart.format.decimals', 5],
            ['cart.format.decimals', '2'],
        ];
    }

    #[DataProvider('invalidConfiguration')]
    public function testInvalidConfigurationIsRejected(string $key, mixed $value): void
    {
        config([$key => $value]);
        $this->expectException(InvalidArgumentException::class);
        PriceCalculator::calculate(10);
    }

    public function testTaxRateRejectsAnUnknownKeyEvenWithoutAPrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceCalculator::taxRate(16);
    }
}
