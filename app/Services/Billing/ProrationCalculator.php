<?php

namespace App\Services\Billing;

use App\Support\Money;
use InvalidArgumentException;

/**
 * Prorates a plan's base fee and included allowance for the number of days a segment covers.
 */
final class ProrationCalculator
{
  /** Base fee for $days out of $daysInPeriod, rounded half-up to cents. */
  public static function baseFee(string $price, int $days, int $daysInPeriod): string
  {
    self::guard($days, $daysInPeriod);

    return Money::prorate($price, $days, $daysInPeriod);
  }

  /** Included units for $days out of $daysInPeriod, rounded down. Customers never get more than their share. */
  public static function allowance(int $includedUnits, int $days, int $daysInPeriod): int
  {
    self::guard($days, $daysInPeriod);

    return (int) bcdiv(
      bcmul((string) $includedUnits, (string) $days, 0),
      (string) $daysInPeriod,
      0
    );
  }

  private static function guard(int $days, int $daysInPeriod): void
  {
    if ($daysInPeriod < 1 || $days < 0 || $days > $daysInPeriod) {
      throw new InvalidArgumentException("Invalid proration: {$days} of {$daysInPeriod} days.");
    }
  }
}
