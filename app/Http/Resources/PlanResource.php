<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
  public function toArray(Request $request): array
  {
    return [
      'id' => $this->id,
      'code' => $this->code,
      'name' => $this->name,
      'currency' => $this->currency,
      'base_price' => $this->base_price,
      'billing_interval' => $this->billing_interval,
      'included_units' => $this->included_units,
      'overage_unit_price' => $this->overage_unit_price,
      'is_active' => $this->is_active,
      'created_at' => $this->created_at?->toIso8601String(),
    ];
  }
}
