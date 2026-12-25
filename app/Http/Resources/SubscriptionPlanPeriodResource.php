<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionPlanPeriodResource extends JsonResource
{
  public function toArray(Request $request): array
  {
    return [
      'id' => $this->id,
      'plan_id' => $this->plan_id,
      'plan_code' => $this->whenLoaded('plan', fn() => $this->plan->code),
      'effective_from' => $this->effective_from->toIso8601String(),
      'effective_to' => $this->effective_to?->toIso8601String(),
      'currency' => $this->currency,
      'base_price' => $this->base_price_snapshot,
      'included_units' => $this->included_units_snapshot,
      'overage_unit_price' => $this->overage_unit_price_snapshot,
    ];
  }
}
