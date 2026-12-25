<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UnitTransaction;
use App\Services\Units\UnitLedger;
use App\Services\UrlValidation\UrlValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UrlValidationController extends Controller
{
  public function __construct(
    private readonly UrlValidationService $validations,
    private readonly UnitLedger $ledger,
  ) {}

  public function store(Request $request): JsonResponse
  {
    $data = $request->validate([
      'url' => ['required', 'string', 'url:http,https', 'max:2048'],
    ]);

    [$status, $body] = $this->validations->run(
      (int) $request->user()->customer_id,
      $data['url'],
    );

    return response()->json($body, $status);
  }

  public function balance(Request $request): JsonResponse
  {
    return response()->json([
      'data' => $this->ledger->summary((int) $request->user()->customer_id),
    ]);
  }

  public function transactions(Request $request): JsonResponse
  {
    $rows = UnitTransaction::query()
      ->where('customer_id', $request->user()->customer_id)
      ->orderByDesc('id')
      ->limit(50)
      ->get();

    return response()->json([
      'data' => $rows->map(fn(UnitTransaction $t) => [
        'id' => $t->id,
        'status' => $t->status,
        'url' => $t->target_url,
        'units' => $t->units,
        'remaining_units' => $t->remaining_units,
        'plan_code' => $t->plan_code,
        'endpoint' => $t->endpoint,
        'error' => $t->error,
        'created_at' => $t->created_at?->toIso8601String(),
      ])->values(),
    ]);
  }
}
