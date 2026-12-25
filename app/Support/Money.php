<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Exact decimal arithmetic on strings, using bcmath. Floats are never used for money.
 * Intermediate values keep 10 decimal places. Rounding happens only where requested.
 */
final class Money
{
  private const WORK_SCALE = 10;

  public static function add(string $a, string $b): string
  {
    return bcadd($a, $b, self::WORK_SCALE);
  }

  public static function sub(string $a, string $b): string
  {
    return bcsub($a, $b, self::WORK_SCALE);
  }

  public static function mul(string $a, string $b): string
  {
    return bcmul($a, $b, self::WORK_SCALE);
  }

  public static function div(string $a, string $b): string
  {
    if (bccomp($b, '0', self::WORK_SCALE) === 0) {
      throw new InvalidArgumentException('Division by zero.');
    }

    return bcdiv($a, $b, self::WORK_SCALE);
  }

  /**
   * amount × numerator ÷ denominator, rounded half-up to $scale places.
   */
  public static function prorate(string $amount, int $numerator, int $denominator, int $scale = 2): string
  {
    return self::roundHalfUp(
      self::div(self::mul($amount, (string) $numerator), (string) $denominator),
      $scale
    );
  }

  /**
   * Rounds half away from zero. bcmath has no rounding function, so this
   * adds half a unit, then truncates.
   */
  public static function roundHalfUp(string $value, int $scale = 2): string
  {
    $factor = bcpow('10', (string) $scale, 0);
    $shifted = bcmul($value, $factor, self::WORK_SCALE);

    $nudged = bccomp($shifted, '0', self::WORK_SCALE) >= 0
      ? bcadd($shifted, '0.5', self::WORK_SCALE)
      : bcsub($shifted, '0.5', self::WORK_SCALE);

    $whole = bcadd($nudged, '0', 0); // scale 0 truncates toward zero

    return bcdiv($whole, $factor, $scale);
  }
}
