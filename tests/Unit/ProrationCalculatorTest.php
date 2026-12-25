<?php

namespace Tests\Unit;

use App\Services\Billing\ProrationCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ProrationCalculatorTest extends TestCase
{
  public function test_base_fee_for_partial_month(): void
  {
    $this->assertSame('48.39', ProrationCalculator::baseFee('100.00', 15, 31));
    $this->assertSame('51.61', ProrationCalculator::baseFee('100.00', 16, 31));
  }

  public function test_full_month_is_exactly_the_price(): void
  {
    $this->assertSame('29.00', ProrationCalculator::baseFee('29.00', 31, 31));
    $this->assertSame(1000, ProrationCalculator::allowance(1000, 31, 31));
  }

  public function test_february_uses_its_own_day_count(): void
  {
    // 14 of 28 days is half the month, so half the price.
    $this->assertSame('14.50', ProrationCalculator::baseFee('29.00', 14, 28));
    $this->assertSame(500, ProrationCalculator::allowance(1000, 14, 28));
  }

  public function test_allowance_rounds_down(): void
  {
    $this->assertSame(483, ProrationCalculator::allowance(1000, 15, 31));
    $this->assertSame(516, ProrationCalculator::allowance(1000, 16, 31));
  }

  public function test_zero_days_gives_zero(): void
  {
    $this->assertSame('0.00', ProrationCalculator::baseFee('29.00', 0, 31));
    $this->assertSame(0, ProrationCalculator::allowance(1000, 0, 31));
  }

  public function test_rejects_days_outside_the_period(): void
  {
    $this->expectException(InvalidArgumentException::class);

    ProrationCalculator::baseFee('29.00', 32, 31);
  }
}
