<?php

namespace App\Http\Middleware;

use App\Models\Merchant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BindUserTenant
{
  public function handle(Request $request, Closure $next): Response
  {
    $user = $request->user();

    if ($user === null || $user->merchant_id === null) {
      return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
    }

    $merchant = Merchant::query()->find($user->merchant_id);

    // A suspended merchant locks out its staff and its customers.
    if ($merchant === null || $merchant->status !== 'active') {
      return response()->json(['message' => 'Merchant account is not active.'], Response::HTTP_FORBIDDEN);
    }

    app()->instance('current.merchant', $merchant);

    return $next($request);
  }
}
