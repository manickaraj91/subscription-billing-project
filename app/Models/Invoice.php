<?php

namespace App\Models;

use App\Models\Concerns\BelongsToMerchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
  use HasFactory, BelongsToMerchant;

  public const STATUS_DRAFT = 'draft';
  public const STATUS_ISSUED = 'issued';
  public const STATUS_VOID = 'void';

  protected $fillable = [
    'merchant_id',
    'customer_id',
    'subscription_id',
    'invoice_number',
    'period_start',
    'period_end',
    'currency',
    'subtotal',
    'total',
    'status',
    'issued_at',
  ];

  protected $casts = [
    'period_start' => 'date',
    'period_end' => 'date',
    'subtotal' => 'decimal:2',
    'total' => 'decimal:2',
    'issued_at' => 'datetime',
  ];

  public function merchant(): BelongsTo
  {
    return $this->belongsTo(Merchant::class);
  }

  public function customer(): BelongsTo
  {
    return $this->belongsTo(Customer::class);
  }

  public function subscription(): BelongsTo
  {
    return $this->belongsTo(Subscription::class);
  }

  public function lines(): HasMany
  {
    return $this->hasMany(InvoiceLine::class);
  }
}
