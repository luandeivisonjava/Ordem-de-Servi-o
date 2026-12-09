<?php

namespace Tests\Unit;

use App\Enums\UnitOfMeasure;
use App\Support\StockQuantity;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockQuantityTest extends TestCase
{
    public static function units(): array
    {
        return [['UN', '2', 2000], ['PC', '5', 5000], ['KIT', '1', 1000], ['M', '1,500', 1500], ['CM', '25,500', 25500], ['L', '0,750', 750], ['ML', '125,500', 125500], ['KG', '2,350', 2350], ['G', '150,250', 150250]];
    }

    #[DataProvider('units')]
    public function test_every_unit_preserves_exact_precision(string $unit, string $input, int $expected): void
    {
        $quantity = StockQuantity::milli($input, UnitOfMeasure::from($unit));
        $this->assertSame($expected, $quantity);
        $this->assertSame($quantity, StockQuantity::milli(StockQuantity::decimal($quantity), UnitOfMeasure::from($unit)));
    }

    public static function invalid(): array
    {
        return [['UN', '1.5'], ['PC', '2.5'], ['KIT', '0.5'], ['KG', '0'], ['M', '-1'], ['L', '1.0001'], ['G', '1e3'], ['KG', 1.5], ['UN', '100000000000'], ['ML', '1,000.500']];
    }

    #[DataProvider('invalid')]
    public function test_invalid_or_binary_float_quantities_are_rejected(string $unit, mixed $quantity): void
    {
        $this->expectException(ValidationException::class);
        StockQuantity::milli($quantity, UnitOfMeasure::from($unit));
    }

    public function test_zero_is_allowed_only_for_configuration_and_balance_reading(): void
    {
        $this->assertSame(0, StockQuantity::milli('0.000', UnitOfMeasure::Unit, true));
        $this->assertSame(99999999999999, StockQuantity::milli('99999999999.999', UnitOfMeasure::Kilogram));
    }
}
