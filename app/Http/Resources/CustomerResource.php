<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
  public function toArray(Request $request): array
  {
    return [
      'id' => $this->id,
      'external_id' => $this->external_id,
      'name' => $this->name,
      'email' => $this->email,
      'created_at' => $this->created_at?->toIso8601String(),
    ];
  }
}
