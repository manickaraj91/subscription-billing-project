<?php

namespace App\Services\Billing;

use App\Support\Money;

final class BillingCalculator
{
  /**
   * @param  list<array{
   *     plan_period_id: int, plan_code: string, start: string, end: string, days: int,
   *     base_price: string, included_units: int, overage_unit_price: ?string, usage: int
   * }>  $segments  One entry per plan period that overlaps the billing month. Dates are inclusive.
   * @return array{lines: list<array<string, mixed>>, subtotal: string, total: string}
   */
  public static function calculate(array $segments, int $daysInPeriod): array
  {
    $lines = [];
    $subtotal = '0';

    foreach ($segments as $segment) {
      $baseFee = ProrationCalculator::baseFee($segment['base_price'], $segment['days'], $daysInPeriod);
      $allowance = ProrationCalculator::allowance($segment['included_units'], $segment['days'], $daysInPeriod);
      $excess = max(0, $segment['usage'] - $allowance);
      $overageBilled = $excess > 0 && $segment['overage_unit_price'] !== null;

      $lines[] = [
        'line_type' => 'base_fee',
        'plan_period_id' => $segment['plan_period_id'],
        'description' => "Base fee: {$segment['plan_code']} ({$segment['start']} to {$segment['end']})",
        'segment_start' => $segment['start'],
        'segment_end' => $segment['end'],
        'units' => null,
        'unit_price' => null,
        'amount' => $baseFee,
        'billing_details' => [
          'plan_code' => $segment['plan_code'],
          'days' => $segment['days'],
          'days_in_period' => $daysInPeriod,
          'base_price' => $segment['base_price'],
          'included_units' => $segment['included_units'],
          'allowance' => $allowance,
          'usage' => $segment['usage'],
          'excess' => $excess,
          'overage_billed' => $overageBilled,
        ],
      ];

      $subtotal = Money::add($subtotal, $baseFee);

      // Usage over the allowance is billed at the plan's overage rate.
      // If the plan has no overage rate, the excess is recorded but not charged.
      if ($overageBilled) {
        $amount = Money::roundHalfUp(
          Money::mul((string) $excess, $segment['overage_unit_price']),
          2
        );

        $lines[] = [
          'line_type' => 'overage',
          'plan_period_id' => $segment['plan_period_id'],
          'description' => "Usage over allowance: {$segment['plan_code']} ({$segment['start']} to {$segment['end']})",
          'segment_start' => $segment['start'],
          'segment_end' => $segment['end'],
          'units' => $excess,
          'unit_price' => $segment['overage_unit_price'],
          'amount' => $amount,
          'billing_details' => [
            'plan_code' => $segment['plan_code'],
            'allowance' => $allowance,
            'usage' => $segment['usage'],
            'excess' => $excess,
          ],
        ];

        $subtotal = Money::add($subtotal, $amount);
      }
    }

    $total = Money::roundHalfUp($subtotal, 2);

    return ['lines' => $lines, 'subtotal' => $total, 'total' => $total];
  }
}
