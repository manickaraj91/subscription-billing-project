<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SubscriptionPlanPeriod extends Model
{
  use HasFactory;

  // Only created_at exists on this table.
  const UPDATED_AT = null;

  protected $fillable = [
    'subscription_id',
    'plan_id',
    'effective_from',
    'effective_to',
    'currency',
    'base_price_snapshot',
    'included_units_snapshot',
    'overage_unit_price_snapshot',
  ];

  protected $casts = [
    'effective_from' => 'datetime',
    'effective_to' => 'datetime',
    'base_price_snapshot' => 'decimal:2',
    'included_units_snapshot' => 'integer',
    'overage_unit_price_snapshot' => 'decimal:4',
    'created_at' => 'datetime',
  ];

  protected static function booted(): void
  {
    // History is append-only. The only permitted change is closing an open period by setting effective_to.
    static::updating(function (self $period) {
      $changed = array_keys($period->getDirty());

      if (array_diff($changed, ['effective_to'])) {
        throw new LogicException('Only effective_to may change on a subscription plan period.');
      }
    });

    static::deleting(function () {
      throw new LogicException('Subscription plan periods are historical and cannot be deleted.');
    });
  }

  public function subscription(): BelongsTo
  {
    return $this->belongsTo(Subscription::class);
  }

  public function plan(): BelongsTo
  {
    return $this->belongsTo(Plan::class);
  }

  public function isOpen(): bool
  {
    return $this->effective_to === null;
  }
}
