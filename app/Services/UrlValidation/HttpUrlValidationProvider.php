<?php

namespace App\Services\UrlValidation;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class HttpUrlValidationProvider implements UrlValidationProvider
{
  public function validate(string $url): array
  {
    $response = Http::withToken((string) config('services.url_validation.key'))
      ->acceptJson()
      ->timeout(20)
      ->post((string) config('services.url_validation.url'), ['url' => $url]);

    if ($response->failed()) {
      throw new RuntimeException('URL validation API returned HTTP ' . $response->status() . '.');
    }

    $json = $response->json();

    if (! is_array($json)) {
      throw new RuntimeException('URL validation API returned a non-JSON response.');
    }

    return $json;
  }
}
