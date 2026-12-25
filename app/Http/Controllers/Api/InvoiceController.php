<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Services\Billing\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
  public function index(Request $request): AnonymousResourceCollection
  {
    $invoices = Invoice::query()
      ->with('customer:id,name,external_id')
      ->when($request->query('customer_id'), fn($q, $id) => $q->where('customer_id', $id))
      ->orderByDesc('id')
      ->paginate(20);

    return InvoiceResource::collection($invoices);
  }

  public function show(string $invoice): InvoiceResource
  {
    $model = Invoice::query()
      ->with(['customer:id,name,external_id', 'lines'])
      ->findOrFail($invoice);

    return InvoiceResource::make($model);
  }

  /**
   * Generates invoices for every subscription active in a closed month.
   * Safe to repeat: existing invoices are returned, not duplicated.
   */
  public function generate(Request $request, InvoiceGenerator $generator): JsonResponse
  {
    $data = $request->validate([
      'month' => ['required', 'date_format:Y-m'],
    ]);

    $start = CarbonImmutable::createFromFormat('!Y-m', $data['month'], 'UTC')->startOfMonth();
    $end = $start->addMonth();

    if ($end->greaterThan(CarbonImmutable::now('UTC'))) {
      return response()->json(['message' => 'This billing month has not ended yet.'], 422);
    }

    $subscriptionIds = Subscription::query()
      ->whereHas('planPeriods', fn($q) => $q
        ->where('effective_from', '<', $end)
        ->where(fn($q2) => $q2->whereNull('effective_to')->orWhere('effective_to', '>', $start)))
      ->pluck('id');

    $created = 0;
    $existing = 0;
    $skipped = [];

    foreach ($subscriptionIds as $id) {
      try {
        [, $wasCreated] = $generator->generate((int) $id, $start);

        if ($wasCreated) {
          $created++;
        } else {
          $existing++;
        }
      } catch (BusinessException $e) {
        $skipped[] = ['subscription_id' => (int) $id, 'reason' => $e->getMessage()];
      }
    }

    return response()->json(['data' => [
      'month' => $start->format('Y-m'),
      'created' => $created,
      'already_existed' => $existing,
      'skipped' => $skipped,
    ]]);
  }
}
