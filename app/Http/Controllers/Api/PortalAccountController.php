<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PortalAccountRequest;
use App\Services\Auth\AccountService;
use App\Services\Customers\CustomerService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PortalAccountController extends Controller
{
  public function __construct(
    private readonly CustomerService $customers,
    private readonly AccountService $accounts,
  ) {}

  public function store(PortalAccountRequest $request, string $customer): JsonResponse
  {
    // Looked up inside the merchant's scope, so a merchant can only create accounts for its own customers.
    $model = $this->customers->find($customer);

    $user = $this->accounts->createPortalAccount($model, $request->validated()['password']);

    return response()->json([
      'data' => ['id' => $user->id, 'email' => $user->email, 'role' => $user->role],
    ], Response::HTTP_CREATED);
  }
}
