<?php

namespace App\Http\Requests\Customers;

use App\Support\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
  public function authorize(): bool
  {
    return true;
  }

  public function rules(): array
  {
    return [
      'external_id' => [
        'required',
        'string',
        'max:100',
        Rule::unique('customers', 'external_id')
          ->where('merchant_id', Tenant::id())
          ->ignore($this->route('id')),
      ],
      'name' => ['required', 'string', 'max:150'],
      'email' => ['required', 'email', 'max:191'],
    ];
  }
}
