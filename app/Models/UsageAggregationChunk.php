<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageAggregationChunk extends Model
{
  use HasFactory;

  // Chunks are temporary and only have created_at.
  const UPDATED_AT = null;

  protected $fillable = [
    'run_id',
    'chunk_index',
    'first_event_id',
    'last_event_id',
    'event_count',
    'totals',
  ];

  protected $casts = [
    'totals' => 'array',
    'created_at' => 'datetime',
  ];

  public function run(): BelongsTo
  {
    return $this->belongsTo(UsageAggregationRun::class, 'run_id');
  }
}
