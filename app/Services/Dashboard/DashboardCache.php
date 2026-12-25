<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;

final class DashboardCache
{
  /**
   * Safety net only. Correctness comes from invalidation on aggregation and plan changes,
   * so this TTL can be long without serving stale data.
   */
  public const TTL_SECONDS = 3600;

  public static function tag(int $merchantId): string
  {
    return "merchant:{$merchantId}:dashboard";
  }

  /**
   * @param  CarbonImmutable|null  $day  When set, the key includes the date, so values roll over at midnight.
   */
  public function remember(int $merchantId, string $name, ?CarbonImmutable $day, Closure $callback): mixed
  {
    $key = "dashboard:{$merchantId}:{$name}";

    if ($day !== null) {
      $key .= ':' . $day->toDateString();
    }

    return Cache::tags([self::tag($merchantId)])->remember($key, self::TTL_SECONDS, $callback);
  }

  public function flush(int $merchantId): void
  {
    Cache::tags([self::tag($merchantId)])->flush();
  }
}
