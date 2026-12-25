<?php

namespace App\Models;

use App\Models\Concerns\BelongsToMerchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyUsageAggregate extends Model
{
  use HasFactory, BelongsToMerchant;

  protected $fillable = [
    'merchant_id',
    'customer_id',
    'usage_date',
    'metric',
    'total_quantity',
    'event_count',
  ];

  protected $casts = [
    'usage_date' => 'date',
    'total_quantity' => 'integer',
    'event_count' => 'integer',
  ];

  public function customer(): BelongsTo
  {
    return $this->belongsTo(Customer::class);
  }
}
