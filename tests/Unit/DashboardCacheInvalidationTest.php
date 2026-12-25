<?php

namespace Tests\Unit;

use App\Services\Dashboard\DashboardCache;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class DashboardCacheInvalidationTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  public function test_remember_caches_the_callback_result(): void
  {
    $cache = app(DashboardCache::class);
    $calls = 0;

    $first = $cache->remember($this->merchant->id, 'probe', null, function () use (&$calls) {
      $calls++;

      return 'value';
    });
    $second = $cache->remember($this->merchant->id, 'probe', null, function () use (&$calls) {
      $calls++;

      return 'other';
    });

    $this->assertSame('value', $first);
    $this->assertSame('value', $second);
    $this->assertSame(1, $calls);
  }

  public function test_flush_clears_only_the_target_merchant(): void
  {
    $cache = app(DashboardCache::class);

    $cache->remember($this->merchant->id, 'probe', null, fn() => 'acme');
    $cache->remember($this->otherMerchant->id, 'probe', null, fn() => 'globex');

    $cache->flush($this->merchant->id);

    $this->assertSame('new', $cache->remember($this->merchant->id, 'probe', null, fn() => 'new'));
    $this->assertSame('globex', $cache->remember($this->otherMerchant->id, 'probe', null, fn() => 'new'));
  }

  public function test_day_scoped_keys_roll_over_at_midnight(): void
  {
    $cache = app(DashboardCache::class);

    $cache->remember($this->merchant->id, 'day', CarbonImmutable::parse('2026-12-25'), fn() => 'dec25');

    $this->assertSame(
      'dec26',
      $cache->remember($this->merchant->id, 'day', CarbonImmutable::parse('2026-12-26'), fn() => 'dec26'),
    );
  }
}
