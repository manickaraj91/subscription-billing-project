<?php

namespace Tests\Concerns;

use App\Models\Merchant;
use App\Services\Merchants\MerchantService;

trait InteractsWithMerchant
{
  protected Merchant $merchant;
  protected Merchant $otherMerchant;

  /** Plaintext keys by merchant id. Held in memory for this test only. */
  protected array $apiKeys = [];

  protected function setUpInteractsWithMerchant(): void
  {
    $service = app(MerchantService::class);

    $acme = $service->createWithApiKey('Acme', 'acme');
    $globex = $service->createWithApiKey('Globex', 'globex');

    $this->merchant = $acme['merchant'];
    $this->otherMerchant = $globex['merchant'];

    $this->apiKeys = [
      $this->merchant->id => $acme['api_key'],
      $this->otherMerchant->id => $globex['api_key'],
    ];

    $this->actAs($this->merchant);
  }

  /** Switch the test client to another merchant's API key. */
  protected function actAs(Merchant $merchant): void
  {
    $this->withHeaders(['Authorization' => 'Bearer ' . $this->apiKeys[$merchant->id]]);
    app()->instance('current.merchant', $merchant);
  }
}
