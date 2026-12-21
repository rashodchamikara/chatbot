<?php
namespace Tests\Unit\Billing;
use App\Services\Billing\MoneyCalculator;
use PHPUnit\Framework\TestCase;

final class MoneyCalculatorTest extends TestCase
{
    public function test_exact_minor_units(): void
    {
        $m=new MoneyCalculator();
        self::assertSame(1500000,$m->toMinor('15000.00',2));
        self::assertSame(4999,$m->toMinor('49.99',2));
        self::assertSame(500,$m->toMinor('500',0));
        self::assertSame(1235,$m->toMinor('1.2345',3));
        self::assertSame(640000,$m->overageMinor('8',800,2));
        self::assertSame(1,$m->overageMinor('0.0025',4,2));
    }
    public function test_negative_amount_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new MoneyCalculator())->toMinor('-1',2);
    }
}
