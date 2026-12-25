<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UsageAggregationCompleted
{
  use Dispatchable, SerializesModels;

  public function __construct(
    public readonly int $merchantId,
    public readonly string $usageDate,
  ) {}
}
