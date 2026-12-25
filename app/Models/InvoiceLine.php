<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
  use HasFactory;

  public const TYPE_BASE_FEE = 'base_fee';
  public const TYPE_OVERAGE = 'overage';

  protected $fillable = [
    'invoice_id',
    'line_type',
    'plan_period_id',
    'description',
    'segment_start',
    'segment_end',
    'units',
    'unit_price',
    'amount',
    'billing_details',
  ];

  protected $casts = [
    'segment_start' => 'date',
    'segment_end' => 'date',
    'units' => 'integer',
    'unit_price' => 'decimal:4',
    'amount' => 'decimal:2',
    'billing_details' => 'array',
  ];

  public function invoice(): BelongsTo
  {
    return $this->belongsTo(Invoice::class);
  }

  public function planPeriod(): BelongsTo
  {
    return $this->belongsTo(SubscriptionPlanPeriod::class, 'plan_period_id');
  }
}
