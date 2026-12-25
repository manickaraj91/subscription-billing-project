<?php

namespace Tests\Unit;

use App\Services\Billing\BillingCalculator;
use PHPUnit\Framework\TestCase;

class BillingCalculatorTest extends TestCase
{
  /** @return array<string, mixed> */
  private function segment(array $overrides = []): array
  {
    return array_merge([
      'plan_period_id' => 1,
      'plan_code' => 'starter',
      'start' => '2025-01-01',
      'end' => '2025-01-31',
      'days' => 31,
      'base_price' => '29.00',
      'included_units' => 1000,
      'overage_unit_price' => '0.0300',
      'usage' => 0,
    ], $overrides);
  }

  public function test_zero_usage_produces_only_the_base_fee(): void
  {
    $result = BillingCalculator::calculate([$this->segment()], 31);

    $this->assertCount(1, $result['lines']);
    $this->assertSame('base_fee', $result['lines'][0]['line_type']);
    $this->assertSame('29.00', $result['total']);
  }

  public function test_usage_exactly_at_the_allowance_is_not_billed(): void
  {
    $result = BillingCalculator::calculate([$this->segment(['usage' => 1000])], 31);

    $this->assertCount(1, $result['lines']);
    $this->assertSame('29.00', $result['total']);
  }

  public function test_usage_over_the_allowance_is_billed_at_the_overage_rate(): void
  {
    // 183 units over the allowance at 0.03 each = 5.49.
    $result = BillingCalculator::calculate([$this->segment(['usage' => 1183])], 31);

    $overage = $result['lines'][1];
    $this->assertSame('overage', $overage['line_type']);
    $this->assertSame(183, $overage['units']);
    $this->assertSame('5.49', $overage['amount']);
    $this->assertSame('34.49', $result['total']);
  }

  public function test_plan_without_an_overage_rate_records_the_excess_but_charges_nothing(): void
  {
    $result = BillingCalculator::calculate(
      [$this->segment(['usage' => 1183, 'overage_unit_price' => null])],
      31
    );

    $this->assertCount(1, $result['lines']);
    $this->assertSame(183, $result['lines'][0]['billing_details']['excess']);
    $this->assertFalse($result['lines'][0]['billing_details']['overage_billed']);
    $this->assertSame('29.00', $result['total']);
  }

  public function test_partial_month_is_prorated(): void
  {
    // 16 of 31 days: 29 × 16 / 31 = 14.97.
    $result = BillingCalculator::calculate([$this->segment([
      'start' => '2025-01-16',
      'days' => 16,
    ])], 31);

    $this->assertSame('14.97', $result['total']);
  }

  public function test_mid_month_plan_change_bills_each_segment_at_its_own_price(): void
  {
    $segments = [
      $this->segment([
        'plan_period_id' => 1,
        'plan_code' => 'starter',
        'end' => '2025-01-15',
        'days' => 15,
        'usage' => 400,
      ]),
      $this->segment([
        'plan_period_id' => 2,
        'plan_code' => 'growth',
        'start' => '2025-01-16',
        'days' => 16,
        'base_price' => '99.00',
        'included_units' => 10000,
        'overage_unit_price' => '0.0300',
        'usage' => 5000,
      ]),
    ];

    $result = BillingCalculator::calculate($segments, 31);

    // Starter: 29 × 15 / 31 = 14.03, usage 400 is under the 483 allowance.
    // Growth: 99 × 16 / 31 = 51.10, usage 5000 is under the 5161 allowance.
    $this->assertCount(2, $result['lines']);
    $this->assertSame('14.03', $result['lines'][0]['amount']);
    $this->assertSame('51.10', $result['lines'][1]['amount']);
    $this->assertSame('65.13', $result['total']);
  }
}
