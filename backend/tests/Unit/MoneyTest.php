<?php

namespace Tests\Unit;

use App\Support\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    /** @return array<string, array{string|int, int}> */
    public static function amounts(): array
    {
        return [
            'whole' => ['1250', 125000],
            'one decimal' => ['1250.5', 125050],
            'two decimals' => ['1250.05', 125005],
            'thousands separator' => ['1,250.50', 125050],
            'currency symbol' => ['৳ 99', 9900],
            'int taka' => [15, 1500],
            'zero' => ['0', 0],
        ];
    }

    #[DataProvider('amounts')]
    public function test_parse_to_paisa_without_floats(string|int $input, int $paisa): void
    {
        $this->assertSame($paisa, Money::parse($input));
    }

    public function test_invalid_amounts_are_rejected(): void
    {
        foreach (['-5', '1.234', 'abc', '', '1e3'] as $bad) {
            try {
                Money::parse($bad);
                $this->fail("Accepted {$bad}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_format_and_api_shape(): void
    {
        $this->assertSame('৳1,250', Money::format(125000));
        $this->assertSame('৳1,250.05', Money::format(125005));
        $this->assertSame('1250.50', Money::toDecimal(125050));
        $this->assertSame(['amount' => 9900, 'currency' => 'BDT', 'formatted' => '৳99'], Money::toArray(9900));
    }
}
