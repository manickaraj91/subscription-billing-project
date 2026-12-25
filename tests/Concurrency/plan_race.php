<?php

require __DIR__ . '/bootstrap.php';

use App\Exceptions\BusinessException;
use App\Models\Merchant;
use App\Models\Plan;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;

[, $subscriptionId, $effectiveAt] = $argv;

$merchant = Merchant::query()->where('slug', 'race-test')->firstOrFail();
app()->instance('current.merchant', $merchant);

$growth = Plan::query()->where('code', 'growth')->firstOrFail();

try {
  app(SubscriptionService::class)->changePlan(
    (int) $subscriptionId,
    $growth->id,
    CarbonImmutable::parse($effectiveAt, 'UTC'),
  );

  echo "CHANGED\n";
} catch (BusinessException $e) {
  echo "REJECTED: {$e->getMessage()}\n";
} catch (Throwable $e) {
  echo 'ERROR: ' . get_class($e) . "\n";
}
