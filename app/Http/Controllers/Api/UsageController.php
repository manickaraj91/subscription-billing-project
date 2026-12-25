<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Usage\StoreUsageEventRequest;
use App\Services\Usage\UsageIngestionService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UsageController extends Controller
{
  public function __construct(private readonly UsageIngestionService $usage) {}

  public function store(StoreUsageEventRequest $request): JsonResponse
  {
    $data = $request->validated();

    $created = $this->usage->ingest(
      eventId: $data['event_id'],
      externalCustomerId: $data['customer_id'],
      metric: $data['metric'],
      quantity: (int) $data['quantity'],
      occurredAt: $request->occurredAt(),
    );

    return response()->json(
      ['data' => ['event_id' => $data['event_id'], 'duplicate' => ! $created]],
      $created ? Response::HTTP_CREATED : Response::HTTP_OK,
    );
  }
}
