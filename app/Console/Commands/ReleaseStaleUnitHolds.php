<?php

namespace App\Console\Commands;

use App\Models\UnitTransaction;
use App\Services\Units\UnitLedger;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ReleaseStaleUnitHolds extends Command
{
  protected $signature = 'units:release-stale {--minutes=10 : Pending holds older than this are released}';

  protected $description = 'Release unit holds left pending by an interrupted request';

  public function handle(UnitLedger $ledger): int
  {
    $cutoff = CarbonImmutable::now('UTC')->subMinutes((int) $this->option('minutes'));
    $released = 0;

    UnitTransaction::query()
      ->where('status', UnitTransaction::PENDING)
      ->where('created_at', '<', $cutoff)
      ->orderBy('id')
      ->chunkById(100, function ($stale) use ($ledger, &$released) {
        foreach ($stale as $txn) {
          $ledger->release($txn, 'Released: request was interrupted before completion.');
          $released++;
        }
      });

    $this->info("Released {$released} stale hold(s).");

    return self::SUCCESS;
  }
}
