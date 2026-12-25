<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToMerchant
{
  public static function bootBelongsToMerchant(): void
  {
    // The API middleware (Phase 5) binds 'current.merchant' for every authenticated request.
    // Background jobs and console commands run without it, so they must filter
    // by merchant_id explicitly.
    static::addGlobalScope('merchant', function (Builder $query) {
      if (app()->bound('current.merchant')) {
        $query->where(
          $query->getModel()->qualifyColumn('merchant_id'),
          app('current.merchant')->getKey()
        );
      }
    });

    static::creating(function (Model $model) {
      if (empty($model->merchant_id) && app()->bound('current.merchant')) {
        $model->merchant_id = app('current.merchant')->getKey();
      }
    });
  }
}
