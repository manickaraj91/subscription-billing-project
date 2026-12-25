<?php

namespace App\Http\Requests\Plans;


class UpdatePlanRequest extends StorePlanRequest
{
  // Same rules as create, but every field is optional on update.
  public function rules(): array
  {
    return array_map(
      fn(array $rules) => ['sometimes', ...$rules],
      parent::rules()
    );
  }
}
