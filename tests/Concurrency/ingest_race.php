<?php

require __DIR__ . '/bootstrap.php';

use App\Exceptions\BusinessException;
use App\Exceptions\ConflictException;
use App\Models\Merchant;
use App\Services\Usage\UsageIngestionService;
use Carbon\CarbonImmutable;

[, $slug, $eventId] = $argv;

$merchant = Merchant::query()->where('slug', $slug)->firstOrFail();
app()->instance('current.merchant', $merchant);

try {
  $inserted = app(UsageIngestionService::class)->ingest(
    $eventId,
    'race_cust',
    'api_calls',
    5,
    CarbonImmutable::now('UTC')->subMinutes(5),
  );

  echo $inserted ? "INSERTED\n" : "DUPLICATE\n";
} catch (ConflictException $e) {
  echo "CONFLICT\n";
} catch (BusinessException $e) {
  echo "REJECTED: {$e->getMessage()}\n";
} catch (Throwable $e) {
  echo 'ERROR: ' . get_class($e) . "\n";
}
