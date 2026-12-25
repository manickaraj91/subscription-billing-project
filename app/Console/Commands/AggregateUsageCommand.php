<?php

namespace App\Console\Commands;

use App\Jobs\AggregateUsageDayJob;
use App\Models\Merchant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class AggregateUsageCommand extends Command
{
  protected $signature = 'usage:aggregate
        {--date= : Aggregate only this UTC date (YYYY-MM-DD)}
        {--merchant= : Limit to one merchant ID}';

  protected $description = 'Queue daily usage aggregation jobs for active merchants';

  public function handle(): int
  {
    if ($this->option('date') !== null) {
      $date = CarbonImmutable::parse((string) $this->option('date'), 'UTC')->startOfDay();

      if ($date->gte(CarbonImmutable::now('UTC')->startOfDay())) {
        $this->error('Only closed days can be aggregated. Today is still open.');

        return self::FAILURE;
      }

      $days = [$date];
    } else {
      $today = CarbonImmutable::now('UTC')->startOfDay();

      $days = collect(range(1, (int) config('usage.aggregation_days_back')))
        ->map(fn(int $offset) => $today->subDays($offset))
        ->all();
    }

    $merchantIds = Merchant::query()
      ->where('status', 'active')
      ->when($this->option('merchant'), fn($query, $id) => $query->whereKey($id))
      ->pluck('id');

    $queued = 0;

    foreach ($merchantIds as $merchantId) {
      foreach ($days as $day) {
        AggregateUsageDayJob::dispatch((int) $merchantId, $day->format('Y-m-d'));
        $queued++;
      }
    }

    $this->info("Queued {$queued} aggregation job(s).");

    return self::SUCCESS;
  }
}
