<?php

namespace App\Services\Usage;

use App\Exceptions\BusinessException;
use App\Exceptions\ConflictException;
use App\Models\Customer;
use App\Models\UsageEvent;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UsageIngestionService
{
  /**
   * Stores one usage event.
   *
   * Returns true when a new row was written, false when the event is an exact replay.
   * Throws ConflictException when the same event_id arrives with different data.
   */
  public function ingest(
    string $eventId,
    string $externalCustomerId,
    string $metric,
    int $quantity,
    CarbonImmutable $occurredAt,
  ): bool {
    $merchantId = Tenant::id();

    $customerId = Customer::query()
      ->where('external_id', $externalCustomerId)
      ->value('id');

    if ($customerId === null) {
      // Validation already checked this, but the customer may have been deleted in the meantime.
      throw new BusinessException('Customer not found.', 422);
    }

    // The unique key (merchant_id, event_id) decides duplicates inside the database.
    // There is no "check, then insert" step, so two identical requests can't both succeed.
    $inserted = DB::table('usage_events')->insertOrIgnore([
      'merchant_id' => $merchantId,
      'event_id' => $eventId,
      'customer_id' => $customerId,
      'metric' => $metric,
      'quantity' => $quantity,
      'occurred_at' => $occurredAt->format('Y-m-d H:i:s.u'),
      'received_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
    ]);

    if ($inserted === 1) {
      return true;
    }

    // INSERT IGNORE returned 0 rows. That is either a true duplicate, or some other error
    // that IGNORE hid (for example, a foreign key failure). Look the row up to tell them apart.
    $existing = UsageEvent::query()->where('event_id', $eventId)->first();

    if ($existing === null) {
      throw new RuntimeException("Usage event {$eventId} was not stored.");
    }

    if ($this->matches($existing, (int) $customerId, $metric, $quantity, $occurredAt)) {
      return false;
    }

    throw new ConflictException('This event_id was already used with different data.');
  }

  private function matches(
    UsageEvent $event,
    int $customerId,
    string $metric,
    int $quantity,
    CarbonImmutable $occurredAt,
  ): bool {
    return (int) $event->customer_id === $customerId
      && $event->metric === $metric
      && (int) $event->quantity === $quantity
      && $event->occurred_at->equalTo($occurredAt);
  }
}
