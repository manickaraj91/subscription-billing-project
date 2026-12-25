<?php

namespace App\Jobs;

use App\Models\Merchant;
use App\Services\Usage\UsageAggregationService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class AggregateUsageDayJob implements ShouldQueue, ShouldBeUnique
{
  use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

  public int $tries = 5;

  /** Seconds to wait between retries. */
  public array $backoff = [30, 120, 300, 600];

  // Must stay below usage.aggregation_stale_seconds (900).
  public int $timeout = 600;

  // Keeps a duplicate job from queuing for the same merchant and day.
  public int $uniqueFor = 3600;

  public function __construct(
    public readonly int $merchantId,
    public readonly string $usageDate,
  ) {}

  public function uniqueId(): string
  {
    return "usage-aggregation:{$this->merchantId}:{$this->usageDate}";
  }

  public function handle(UsageAggregationService $aggregation): void
  {
    $merchant = Merchant::query()->find($this->merchantId);

    if ($merchant === null || $merchant->status !== 'active') {
      return;
    }

    $aggregation->aggregate(
      $this->merchantId,
      CarbonImmutable::parse($this->usageDate, 'UTC'),
    );
  }

  public function failed(Throwable $exception): void
  {
    // The service has already marked the run as failed with the error message.
    Log::error('Usage aggregation failed permanently', [
      'merchant_id' => $this->merchantId,
      'usage_date' => $this->usageDate,
      'error' => $exception->getMessage(),
    ]);
  }
}
