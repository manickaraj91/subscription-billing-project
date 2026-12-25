<?php

namespace App\Models;

use App\Models\Concerns\BelongsToMerchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
  use HasFactory, BelongsToMerchant, SoftDeletes;

  protected $fillable = ['merchant_id', 'external_id', 'name', 'email'];

  public function merchant(): BelongsTo
  {
    return $this->belongsTo(Merchant::class);
  }

  public function subscriptions(): HasMany
  {
    return $this->hasMany(Subscription::class);
  }

  public function activeSubscription()
  {
    return $this->hasOne(Subscription::class)->where('status', Subscription::STATUS_ACTIVE);
  }

  public function usageEvents(): HasMany
  {
    return $this->hasMany(UsageEvent::class);
  }

  public function invoices(): HasMany
  {
    return $this->hasMany(Invoice::class);
  }
}
