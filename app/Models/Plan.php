<?php

namespace App\Models;

use App\Models\Concerns\BelongsToMerchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plan extends Model
{
  use HasFactory, BelongsToMerchant, SoftDeletes;

  protected $fillable = [
    'merchant_id',
    'code',
    'name',
    'currency',
    'base_price',
    'billing_interval',
    'included_units',
    'overage_unit_price',
    'is_active',
  ];

  protected $casts = [
    // Decimal casts return strings. Money stays as strings until the bcmath helpers handle it.
    'base_price' => 'decimal:2',
    'overage_unit_price' => 'decimal:4',
    'included_units' => 'integer',
    'is_active' => 'boolean',
  ];

  public function merchant(): BelongsTo
  {
    return $this->belongsTo(Merchant::class);
  }

  public function subscriptionPeriods(): HasMany
  {
    return $this->hasMany(SubscriptionPlanPeriod::class);
  }
}
