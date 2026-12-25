<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
  public function test_rounds_half_up_at_the_midpoint(): void
  {
    $this->assertSame('48.39', Money::roundHalfUp('48.387'));
    $this->assertSame('0.13', Money::roundHalfUp('0.125'));
    $this->assertSame('0.01', Money::roundHalfUp('0.005'));
    $this->assertSame('3', Money::roundHalfUp('2.5', 0));
  }

  public function test_negative_values_round_away_from_zero(): void
  {
    $this->assertSame('-0.13', Money::roundHalfUp('-0.125'));
  }

  public function test_prorate_matches_the_worked_example(): void
  {
    $this->assertSame('48.39', Money::prorate('100.00', 15, 31));
    $this->assertSame('51.61', Money::prorate('100.00', 16, 31));
    $this->assertSame('100.00', Money::prorate('100.00', 31, 31));
  }

  public function test_decimal_addition_is_exact(): void
  {
    // 0.1 + 0.2 is 0.30000000000000004 in floating point.
    $this->assertSame('0.30', Money::roundHalfUp(Money::add('0.10', '0.20')));
  }

  public function test_division_by_zero_is_rejected(): void
  {
    $this->expectException(InvalidArgumentException::class);

    Money::div('1', '0');
  }
}
