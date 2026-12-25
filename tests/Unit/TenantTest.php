<?php

namespace Tests\Unit;

use App\Models\Merchant;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class TenantTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  public function test_returns_the_bound_merchant(): void
  {
    $this->assertTrue(Tenant::current()->is($this->merchant));
    $this->assertSame($this->merchant->id, Tenant::id());
  }

  public function test_fails_closed_when_no_merchant_is_bound(): void
  {
    app()->forgetInstance('current.merchant');

    $this->expectException(RuntimeException::class);

    Tenant::current();
  }
}
