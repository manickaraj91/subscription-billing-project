<?php

namespace App\Console\Commands;

use App\Models\Merchant;
use App\Services\Merchants\MerchantService;
use Illuminate\Console\Command;

class CreateMerchantCommand extends Command
{
  protected $signature = 'merchant:create {name : Display name} {slug : Lowercase identifier, e.g. acme-live}';

  protected $description = 'Create a merchant and print its API key once';

  public function handle(MerchantService $merchants): int
  {
    $slug = (string) $this->argument('slug');

    if (! preg_match('/^[a-z0-9-]+$/', $slug)) {
      $this->error('The slug may contain only lowercase letters, numbers and hyphens.');

      return self::FAILURE;
    }

    if (Merchant::query()->where('slug', $slug)->exists()) {
      $this->error("A merchant with slug '{$slug}' already exists.");

      return self::FAILURE;
    }

    $result = $merchants->createWithApiKey((string) $this->argument('name'), $slug);

    $this->info("Merchant created: {$result['merchant']->slug}");
    $this->warn('Store this API key now. It cannot be shown again:');
    $this->line($result['api_key']);

    return self::SUCCESS;
  }
}
