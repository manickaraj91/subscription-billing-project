<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Services\Customers\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class CustomerController extends Controller
{
  public function __construct(private readonly CustomerService $customers) {}

  public function index(): AnonymousResourceCollection
  {
    return CustomerResource::collection($this->customers->paginate());
  }

  public function store(StoreCustomerRequest $request): JsonResponse
  {
    $customer = $this->customers->create($request->validated());

    return CustomerResource::make($customer)->response()->setStatusCode(Response::HTTP_CREATED);
  }

  public function show(string $id): CustomerResource
  {
    return CustomerResource::make($this->customers->find($id));
  }

  public function update(UpdateCustomerRequest $request, string $id): CustomerResource
  {
    return CustomerResource::make($this->customers->update($id, $request->validated()));
  }

  public function destroy(string $id): Response
  {
    $this->customers->delete($id);

    return response()->noContent();
  }
}
