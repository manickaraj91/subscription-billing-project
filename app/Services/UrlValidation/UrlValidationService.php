<?php

namespace App\Services\UrlValidation;

use App\Services\Units\UnitLedger;
use Illuminate\Support\Str;
use Throwable;

final class UrlValidationService
{
  public function __construct(
    private readonly UnitLedger $ledger,
    private readonly UrlValidationProvider $provider,
  ) {}

  /**
   * Runs one validation under the unit rules.
   *
   * @return array{0: int, 1: array<string, mixed>}  HTTP status and JSON body
   */
  public function run(int $customerId, string $url): array
  {
    $reservation = $this->ledger->reserve($customerId, $url);
    if (! $reservation['ok']) {
      $message = $reservation['reason'] === 'insufficient'
        ? 'Insufficient units. Please upgrade or renew your subscription.'
        : 'No active subscription. Please subscribe to a plan.';

      return [402, $this->body(
        'failed',
        $message,
        false,
        0,
        $reservation['remaining'],
        $reservation['transaction']->id,
      )];
    }

    $txn = $reservation['transaction'];

    try {
      // The validator is called only after units are held. Nothing is committed yet.
      $result = $this->provider->validate($url);
    } catch (Throwable $e) {
      report($e);

      $remaining = $this->ledger->release($txn, Str::limit($e->getMessage(), 500));

      return [502, $this->body(
        'failed',
        'URL validation failed due to an API error. You were not charged.',
        true,
        0,
        $remaining,
        $txn->id,
      )];
    }

    $remaining = $this->ledger->commit($txn);

    return [200, $this->body(
      'success',
      'URL validation completed.',
      true,
      $txn->units,
      $remaining,
      $txn->id,
      $result,
    )];
  }

  private function body(
    string $status,
    string $message,
    bool $apiExecuted,
    int $unitsDeducted,
    int $remaining,
    int $transactionId,
    ?array $result = null,
  ): array {
    return [
      'status' => $status,
      'message' => $message,
      'api_executed' => $apiExecuted,
      'units_deducted' => $unitsDeducted,
      'remaining_units' => $remaining,
      'transaction_id' => $transactionId,
      'result' => $result,
    ];
  }
}
