<?php

namespace App\Listeners;

use App\Events\SubscriptionPlanChanged;
use App\Events\UsageAggregationCompleted;
use App\Services\Dashboard\DashboardCache;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Clears a merchant's dashboard cache when data behind it changes.
 * Runs after the surrounding transaction commits, so no stale value is re-cached from uncommitted data.
 */
class InvalidateMerchantDashboardCache implements ShouldHandleEventsAfterCommit
{
  public function __construct(private readonly DashboardCache $cache) {}

  public function handle(UsageAggregationCompleted|SubscriptionPlanChanged $event): void
  {
    $this->cache->flush($event->merchantId);
  }
}
