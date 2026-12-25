<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Customers\CustomerOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOverviewController extends Controller
{
  public function __construct(private readonly CustomerOverviewService $overview) {}

  public function show(string $customer, Request $request): JsonResponse
  {
    $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
    $month = CustomerOverviewService::parseMonth($data['month'] ?? null);

    return response()->json(['data' => $this->overview->build((int) $customer, $month)]);
  }
}
