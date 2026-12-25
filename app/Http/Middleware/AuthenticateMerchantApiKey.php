<?php

namespace App\Http\Middleware;

use App\Models\Merchant;
use App\Support\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMerchantApiKey
{
  public function handle(Request $request, Closure $next): Response
  {
    $token = $request->bearerToken();

    // Reject malformed keys before touching the database.
    if ($token === null || ! ApiKey::isWellFormed($token)) {
      return $this->unauthenticated();
    }

    $hash = ApiKey::hash($token);

    // Look up by prefix (indexed), then compare full hashes in constant time.
    $merchant = Merchant::query()
      ->where('api_key_prefix', ApiKey::lookupPrefix($token))
      ->get()
      ->first(fn(Merchant $candidate) => hash_equals($candidate->api_key_hash, $hash));

    if ($merchant === null) {
      return $this->unauthenticated();
    }

    if ($merchant->status !== 'active') {
      return response()->json(['message' => 'Merchant account is not active.'], Response::HTTP_FORBIDDEN);
    }

    // From here on, Tenant::current() and the BelongsToMerchant scope use this merchant.
    app()->instance('current.merchant', $merchant);

    return $next($request);
  }

  private function unauthenticated(): Response
  {
    return response()
      ->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED)
      ->header('WWW-Authenticate', 'Bearer');
  }
}
