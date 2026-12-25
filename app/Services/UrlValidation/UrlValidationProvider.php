<?php

namespace App\Services\UrlValidation;

interface UrlValidationProvider
{
  /**
   * Returns the validator's JSON result. Any HTTP error or exception means the call failed.
   *
   * @return array<string, mixed>
   */
  public function validate(string $url): array;
}
