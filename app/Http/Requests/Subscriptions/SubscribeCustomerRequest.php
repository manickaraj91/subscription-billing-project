<?php

namespace App\Http\Requests\Subscriptions;

use Illuminate\Foundation\Http\FormRequest;

class SubscribeCustomerRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      // Existence and tenant ownership are checked in the service, inside the merchant scope.
      'plan_id' => ['required', 'integer'],
      // Defaults to now. Backdating is allowed; future start times are not.
      'effective_at' => ['nullable', 'date', 'before_or_equal:now'],
    ];
  }
}
