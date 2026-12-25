<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Invoice;
use App\Services\Customers\CustomerOverviewService;
use App\Services\Customers\CustomerPortalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerPortalController extends Controller
{
  public function __construct(
    private readonly CustomerPortalService $portal,
    private readonly CustomerOverviewService $overview,
  ) {}

  public function me(Request $request): JsonResponse
  {
    $profile = $this->portal->profile($request->user());

    return response()->json(['data' => [
      'customer' => CustomerResource::make($profile['customer'])->resolve(),
      'subscription' => $profile['subscription']
        ? SubscriptionResource::make($profile['subscription'])->resolve()
        : null,
    ]]);
  }

  public function dashboard(Request $request): JsonResponse
  {
    $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
    $month = CustomerOverviewService::parseMonth($data['month'] ?? null);

    return response()->json([
      'data' => $this->overview->build($request->user()->customer_id, $month),
    ]);
  }

  public function invoices(Request $request)
  {
    return InvoiceResource::collection($this->portal->invoices($request->user()));
  }

  public function invoice(Request $request, string $invoice)
  {
    // Scoped to the signed-in customer, so other customers' invoices return 404.
    $model = Invoice::query()
      ->with('lines')
      ->where('customer_id', $request->user()->customer_id)
      ->findOrFail($invoice);

    return InvoiceResource::make($model);
  }

  public function usage(Request $request): JsonResponse
  {
    $data = $request->validate([
      'month' => ['nullable', 'date_format:Y-m'],
    ]);

    $month = CarbonImmutable::createFromFormat('!Y-m', $data['month'] ?? now('UTC')->format('Y-m'), 'UTC');

    return response()->json(['data' => $this->portal->usage($request->user(), $month)]);
  }
}
