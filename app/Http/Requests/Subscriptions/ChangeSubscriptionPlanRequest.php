<?php

namespace App\Http\Requests\Subscriptions;

use Illuminate\Foundation\Http\FormRequest;

class ChangeSubscriptionPlanRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      'plan_id' => ['required', 'integer'],
      'effective_at' => ['nullable', 'date', 'before_or_equal:now'],
    ];
  }
}
