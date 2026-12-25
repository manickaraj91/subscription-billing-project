<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Subscriptions\ChangeSubscriptionPlanRequest;
use App\Http\Requests\Subscriptions\SubscribeCustomerRequest;
use App\Http\Resources\SubscriptionResource;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SubscriptionController extends Controller
{
  public function __construct(private readonly SubscriptionService $subscriptions) {}

  public function store(SubscribeCustomerRequest $request, string $customer): JsonResponse
  {
    $subscription = $this->subscriptions->subscribe(
      (int) $customer,
      $request->integer('plan_id'),
      $request->date('effective_at'),
    );

    return SubscriptionResource::make($subscription)->response()->setStatusCode(Response::HTTP_CREATED);
  }

  public function changePlan(ChangeSubscriptionPlanRequest $request, string $subscription): SubscriptionResource
  {
    $updated = $this->subscriptions->changePlan(
      (int) $subscription,
      $request->integer('plan_id'),
      $request->date('effective_at'),
    );

    return SubscriptionResource::make($updated);
  }

  public function history(string $subscription): SubscriptionResource
  {
    return SubscriptionResource::make($this->subscriptions->history((int) $subscription));
  }
}
