<?php

namespace App\Http\Requests\Usage;

use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreUsageEventRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    $merchantId = Tenant::id();

    return [
      // The caller's own idempotency key. Unique per merchant.
      'event_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.:-]+$/'],

      // The merchant's external customer ID. Must exist, belong to this merchant, and not be soft-deleted.
      'customer_id' => [
        'required',
        'string',
        'max:100',
        Rule::exists('customers', 'external_id')->where(
          fn($query) => $query->where('merchant_id', $merchantId)->whereNull('deleted_at')
        ),
      ],

      'metric' => ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/'],

      'quantity' => ['required', 'integer', 'min:1', 'max:1000000000'],

      // Checked as a date here, then against the time window in withValidator().
      'occurred_at' => ['required', 'date'],
    ];
  }

  public function withValidator(Validator $validator): void
  {
    $validator->after(function (Validator $v) {
      if ($v->errors()->has('occurred_at')) {
        return;
      }

      $occurred = CarbonImmutable::parse($this->input('occurred_at'))->utc();
      $now = CarbonImmutable::now('UTC');

      if ($occurred->lt($now->subDays(config('usage.max_event_age_days')))) {
        $v->errors()->add('occurred_at', 'occurred_at is older than the accepted window.');
      }

      if ($occurred->gt($now->addSeconds(config('usage.max_future_seconds')))) {
        $v->errors()->add('occurred_at', 'occurred_at is too far in the future.');
      }
    });
  }

  public function occurredAt(): CarbonImmutable
  {
    return CarbonImmutable::parse($this->input('occurred_at'))->utc();
  }
}
