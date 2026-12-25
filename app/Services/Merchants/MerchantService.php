<?php

namespace App\Services\Merchants;

use App\Models\Merchant;
use App\Support\ApiKey;

class MerchantService
{
  /**
   * Creates a merchant and returns its plaintext API key. The key is not stored
   * anywhere, so it cannot be shown again after this call.
   *
   * @return array{merchant: Merchant, api_key: string}
   */
  public function createWithApiKey(string $name, string $slug): array
  {
    $plainKey = ApiKey::generate();

    $merchant = Merchant::query()->create([
      'name' => $name,
      'slug' => $slug,
      'api_key_prefix' => ApiKey::lookupPrefix($plainKey),
      'api_key_hash' => ApiKey::hash($plainKey),
      'status' => 'active',
    ]);

    return ['merchant' => $merchant, 'api_key' => $plainKey];
  }
}
