<?php

require __DIR__ . '/bootstrap.php';

use App\Models\Customer;
use App\Models\Merchant;
use App\Services\Merchants\MerchantService;

$merchant = Merchant::query()->where('slug', 'race-test')->first();

if ($merchant === null) {
  $merchant = app(MerchantService::class)->createWithApiKey('Race Test', 'race-test')['merchant'];
}

app()->instance('current.merchant', $merchant);

Customer::query()->firstOrCreate(
  ['merchant_id' => $merchant->id, 'external_id' => 'race_cust'],
  ['name' => 'Race Customer', 'email' => 'race@example.com'],
);

echo "race-test ready (merchant {$merchant->id})\n";
