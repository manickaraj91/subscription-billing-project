<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitCycle extends Model
{
  protected $fillable = [
    'merchant_id',
    'subscription_id',
    'cycle_start',
    'included_units',
    'consumed_units',
    'held_units',
  ];

  protected $casts = [
    'cycle_start' => 'date',
    'included_units' => 'integer',
    'consumed_units' => 'integer',
    'held_units' => 'integer',
  ];

  public function available(): int
  {
    return max(0, (int) $this->included_units - (int) $this->consumed_units - (int) $this->held_units);
  }

  public function subscription(): BelongsTo
  {
    return $this->belongsTo(Subscription::class);
  }
}
