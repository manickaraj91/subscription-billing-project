<?php

namespace Tests\Feature;

use App\Models\Merchant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MerchantCommandTest extends TestCase
{
  use RefreshDatabase;

  public function test_creates_merchant_with_hashed_key_and_prefix(): void
  {
    $this->artisan('merchant:create', ['name' => 'Initech', 'slug' => 'initech'])
      ->expectsOutputToContain('Store this API key now')
      ->assertSuccessful();

    $merchant = Merchant::query()->where('slug', 'initech')->firstOrFail();

    $this->assertSame(16, strlen($merchant->api_key_prefix));
    $this->assertSame(64, strlen($merchant->api_key_hash));
    $this->assertSame('active', $merchant->status);
  }

  public function test_rejects_duplicate_slug(): void
  {
    Merchant::factory()->create(['slug' => 'initech']);

    $this->artisan('merchant:create', ['name' => 'Initech 2', 'slug' => 'initech'])
      ->assertFailed();
  }

  public function test_rejects_invalid_slug(): void
  {
    $this->artisan('merchant:create', ['name' => 'Bad', 'slug' => 'Bad Slug!'])
      ->assertFailed();
  }
}
