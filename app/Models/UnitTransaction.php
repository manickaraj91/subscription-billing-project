<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitTransaction extends Model
{
  public const PENDING = 'pending';
  public const SUCCESS = 'success';
  public const FAILED = 'failed';
  public const REJECTED = 'rejected';

  protected $fillable = [
    'merchant_id',
    'customer_id',
    'subscription_id',
    'unit_cycle_id',
    'plan_code',
    'endpoint',
    'target_url',
    'units',
    'remaining_units',
    'status',
    'error',
  ];

  protected $casts = [
    'units' => 'integer',
    'remaining_units' => 'integer',
  ];

  public function customer(): BelongsTo
  {
    return $this->belongsTo(Customer::class);
  }
}
