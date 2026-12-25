<?php

namespace App\Models;

use App\Models\Concerns\BelongsToMerchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class UsageEvent extends Model
{
  use HasFactory, BelongsToMerchant;

  // Map Laravel's timestamps to the columns this table uses.
  const CREATED_AT = 'received_at';
  const UPDATED_AT = null;

  protected $fillable = [
    'merchant_id',
    'event_id',
    'customer_id',
    'metric',
    'quantity',
    'occurred_at',
  ];

  protected $casts = [
    'quantity' => 'integer',
    'occurred_at' => 'datetime',
    'received_at' => 'datetime',
  ];

  protected static function booted(): void
  {
    // Usage events are append-only. Corrections are made by adding new events.
    static::updating(fn() => throw new LogicException('Usage events are append-only.'));
    static::deleting(fn() => throw new LogicException('Usage events are append-only.'));
  }

  public function merchant(): BelongsTo
  {
    return $this->belongsTo(Merchant::class);
  }

  public function customer(): BelongsTo
  {
    return $this->belongsTo(Customer::class);
  }
}
