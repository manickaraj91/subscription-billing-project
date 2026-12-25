<?php

namespace App\Http\Requests\Plans;

use App\Support\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlanRequest extends FormRequest
{
  // Authentication is handled by middleware in Phase 5.
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      'code' => [
        'required',
        'string',
        'max:50',
        'alpha_dash',
        // Unique per merchant, not globally. Soft-deleted rows still count,
        // matching the database index.
        Rule::unique('plans', 'code')
          ->where('merchant_id', Tenant::id())
          ->ignore($this->route('id')),
      ],
      'name' => ['required', 'string', 'max:150'],
      'currency' => ['required', 'string', 'size:3'],
      'base_price' => ['required', 'decimal:0,2', 'min:0'],
      'billing_interval' => ['sometimes', 'in:monthly'],
      'included_units' => ['required', 'integer', 'min:0'],
      'overage_unit_price' => ['nullable', 'decimal:0,4', 'min:0'],
      'is_active' => ['sometimes', 'boolean'],
    ];
  }
}
