<?php
namespace App\Services\Billing;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class MoneyCalculator
{
    public function toMinor(string $amount, int $minorUnits): int
    {
        if ($minorUnits < 0 || $minorUnits > 3 || !preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,8})?\z/', $amount)) {
            throw new InvalidArgumentException('Invalid monetary amount or currency precision.');
        }
        return BigDecimal::of($amount)->multipliedBy(BigInteger::of(10)->power($minorUnits))->toScale(0, RoundingMode::HALF_UP)->toInt();
    }

    public function overageMinor(string $unitPrice, int $quantity, int $minorUnits): int
    {
        if ($quantity < 0 || $minorUnits < 0 || $minorUnits > 3 || !preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,8})?\z/', $unitPrice)) {
            throw new InvalidArgumentException('Invalid overage calculation.');
        }
        return BigDecimal::of($unitPrice)->multipliedBy($quantity)->multipliedBy(BigInteger::of(10)->power($minorUnits))->toScale(0, RoundingMode::HALF_UP)->toInt();
    }
}
