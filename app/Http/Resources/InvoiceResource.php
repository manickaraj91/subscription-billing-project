<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
  public function toArray(Request $request): array
  {
    return [
      'id' => $this->id,
      'invoice_number' => $this->invoice_number,
      'period_start' => $this->period_start->toDateString(),
      'period_end' => $this->period_end->toDateString(),
      'currency' => $this->currency,
      'subtotal' => $this->subtotal,
      'total' => $this->total,
      'status' => $this->status,
      'issued_at' => $this->issued_at?->toIso8601String(),
      'customer' => $this->whenLoaded('customer', fn() => [
        'id' => $this->customer->id,
        'name' => $this->customer->name,
        'external_id' => $this->customer->external_id,
      ]),
      'lines' => $this->whenLoaded('lines', fn() => $this->lines->map(fn($line) => [
        'id' => $line->id,
        'line_type' => $line->line_type,
        'description' => $line->description,
        'segment_start' => $line->segment_start?->toDateString(),
        'segment_end' => $line->segment_end?->toDateString(),
        'units' => $line->units,
        'unit_price' => $line->unit_price,
        'amount' => $line->amount,
        'billing_details' => $line->billing_details,
      ])->values()),
    ];
  }
}
