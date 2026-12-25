<?php

namespace App\Console\Commands;

use App\Exceptions\BusinessException;
use App\Models\Merchant;
use App\Models\Subscription;
use App\Services\Billing\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class GenerateInvoicesCommand extends Command
{
  protected $signature = 'billing:invoices
        {month : Billing month in UTC, formatted YYYY-MM}
        {--merchant= : Limit to one merchant ID}';

  protected $description = 'Generate invoices for a closed calendar month. Safe to re-run.';

  public function handle(InvoiceGenerator $invoices): int
  {
    $month = CarbonImmutable::createFromFormat('!Y-m', (string) $this->argument('month'), 'UTC');

    if ($month === false) {
      $this->error('Use the format YYYY-MM, for example 2025-01.');

      return self::FAILURE;
    }

    $monthStart = $month->startOfMonth();
    $monthEnd = $monthStart->addMonth();

    if ($monthEnd->greaterThan(CarbonImmutable::now('UTC'))) {
      $this->error('This billing month has not ended yet.');

      return self::FAILURE;
    }

    $merchants = Merchant::query()
      ->where('status', 'active')
      ->when($this->option('merchant'), fn($query, $id) => $query->whereKey($id))
      ->get();

    $created = 0;
    $existing = 0;
    $skipped = 0;

    foreach ($merchants as $merchant) {
      // Bind the tenant so the scoped models and services work as they do in a request.
      app()->instance('current.merchant', $merchant);

      try {
        $subscriptionIds = Subscription::query()
          ->whereHas('planPeriods', fn($query) => $query
            ->where('effective_from', '<', $monthEnd)
            ->where(fn($q) => $q->whereNull('effective_to')
              ->orWhere('effective_to', '>', $monthStart)))
          ->pluck('id');

        foreach ($subscriptionIds as $subscriptionId) {
          try {
            [, $wasCreated] = $invoices->generate((int) $subscriptionId, $monthStart);

            $wasCreated ? $created++ : $existing++;
          } catch (BusinessException $e) {
            $skipped++;
            $this->warn("[{$merchant->slug}] subscription {$subscriptionId}: {$e->getMessage()}");
          }
        }
      } finally {
        app()->forgetInstance('current.merchant');
      }
    }

    $this->info("Created {$created}, already existed {$existing}, skipped {$skipped}.");

    return $skipped > 0 ? self::FAILURE : self::SUCCESS;
  }
}
