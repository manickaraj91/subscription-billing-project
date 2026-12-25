<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterMerchantRequest;
use App\Models\User;
use App\Services\Auth\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
  public function registerMerchant(RegisterMerchantRequest $request, AccountService $accounts): JsonResponse
  {
    $result = $accounts->registerMerchant($request->validated());

    return response()->json([
      'data' => [
        'user' => $this->userPayload($result['user']),
        'merchant' => ['name' => $result['merchant']->name, 'slug' => $result['merchant']->slug],
        // Shown once. Only its hash is stored, so it cannot be retrieved later.
        'api_key' => $result['api_key'],
        'token' => $result['user']->createToken('web')->plainTextToken,
      ],
    ], Response::HTTP_CREATED);
  }

  public function merchantLogin(LoginRequest $request, AccountService $accounts): JsonResponse
  {
    $data = $request->validated();
    $user = $accounts->attempt($data['email'], $data['password'], User::ROLE_MERCHANT_ADMIN);

    return $this->tokenResponse($user);
  }

  public function customerLogin(LoginRequest $request, AccountService $accounts): JsonResponse
  {
    $data = $request->validated();
    $user = $accounts->attempt($data['email'], $data['password'], User::ROLE_CUSTOMER);

    return $this->tokenResponse($user);
  }

  public function me(Request $request): JsonResponse
  {
    return response()->json(['data' => $this->userPayload($request->user())]);
  }

  public function logout(Request $request): Response
  {
    // Revokes only the token used for this request. Other devices stay signed in.
    $request->user()->currentAccessToken()->delete();

    return response()->noContent();
  }

  private function tokenResponse(User $user): JsonResponse
  {
    return response()->json([
      'data' => [
        'user' => $this->userPayload($user),
        'token' => $user->createToken('web')->plainTextToken,
      ],
    ]);
  }

  private function userPayload(User $user): array
  {
    return [
      'id' => $user->id,
      'name' => $user->name,
      'email' => $user->email,
      'role' => $user->role,
      'merchant_id' => $user->merchant_id,
      'customer_id' => $user->customer_id,
    ];
  }
}
