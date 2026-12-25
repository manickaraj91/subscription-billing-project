<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
  public function toArray(Request $request): array
  {
    return [
      'id' => $this->id,
      'customer_id' => $this->customer_id,
      'status' => $this->status,
      'started_at' => $this->started_at?->toIso8601String(),
      'ended_at' => $this->ended_at?->toIso8601String(),
      'current_period' => $this->whenLoaded(
        'currentPeriod',
        fn() => new SubscriptionPlanPeriodResource($this->currentPeriod)
      ),
      'plan_periods' => $this->whenLoaded(
        'planPeriods',
        fn() => SubscriptionPlanPeriodResource::collection($this->planPeriods)
      ),
    ];
  }
}
