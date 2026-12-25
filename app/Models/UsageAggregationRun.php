<?php

namespace App\Models;

use App\Models\Concerns\BelongsToMerchant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UsageAggregationRun extends Model
{
  use HasFactory, BelongsToMerchant;

  public const STATUS_PENDING = 'pending';
  public const STATUS_RUNNING = 'running';
  public const STATUS_COMPLETED = 'completed';
  public const STATUS_FAILED = 'failed';

  protected $fillable = [
    'merchant_id',
    'usage_date',
    'status',
    'attempts',
    'last_chunk_index',
    'started_at',
    'finished_at',
    'error',
  ];

  protected $casts = [
    'usage_date' => 'date',
    'started_at' => 'datetime',
    'finished_at' => 'datetime',
  ];

  public function merchant(): BelongsTo
  {
    return $this->belongsTo(Merchant::class);
  }

  public function chunks(): HasMany
  {
    return $this->hasMany(UsageAggregationChunk::class, 'run_id');
  }
}
