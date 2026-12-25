<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Plans\StorePlanRequest;
use App\Http\Requests\Plans\UpdatePlanRequest;
use App\Http\Resources\PlanResource;
use App\Services\Plans\PlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class PlanController extends Controller
{
  public function __construct(private readonly PlanService $plans) {}

  public function index(): AnonymousResourceCollection
  {
    return PlanResource::collection($this->plans->paginate());
  }

  public function store(StorePlanRequest $request): JsonResponse
  {
    $plan = $this->plans->create($request->validated());

    return PlanResource::make($plan)->response()->setStatusCode(Response::HTTP_CREATED);
  }

  public function show(string $id): PlanResource
  {
    return PlanResource::make($this->plans->find($id));
  }

  public function update(UpdatePlanRequest $request, string $id): PlanResource
  {
    return PlanResource::make($this->plans->update($id, $request->validated()));
  }

  public function destroy(string $id): Response
  {
    $this->plans->delete($id);

    return response()->noContent();
  }
}
