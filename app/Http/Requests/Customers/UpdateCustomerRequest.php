<?php

namespace App\Http\Requests\Customers;

class UpdateCustomerRequest extends StoreCustomerRequest
{
  public function rules(): array
  {
    return array_map(
      fn(array $rules) => ['sometimes', ...$rules],
      parent::rules()
    );
  }
}
