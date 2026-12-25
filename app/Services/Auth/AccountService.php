<?php

namespace App\Services\Auth;

use App\Exceptions\ConflictException;
use App\Models\Customer;
use App\Models\User;
use App\Services\Merchants\MerchantService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountService
{
  public function __construct(private readonly MerchantService $merchants) {}

  /**
   * Creates a merchant, its owner account and an API key, all or nothing.
   *
   * @return array{user: User, merchant: \App\Models\Merchant, api_key: string}
   */
  public function registerMerchant(array $data): array
  {
    return DB::transaction(function () use ($data) {
      $created = $this->merchants->createWithApiKey($data['merchant_name'], $data['merchant_slug']);

      $user = User::create([
        'name' => $data['name'],
        'email' => $data['email'],
        'password' => $data['password'],
        'role' => User::ROLE_MERCHANT_ADMIN,
        'merchant_id' => $created['merchant']->id,
      ]);

      return [
        'user' => $user,
        'merchant' => $created['merchant'],
        'api_key' => $created['api_key'],
      ];
    });
  }

  /**
   * Checks an email and password for one role. Failures return the same message
   * whether the email is unknown or the password is wrong.
   */
  public function attempt(string $email, string $password, string $role): User
  {
    $user = User::query()->where('email', $email)->where('role', $role)->first();

    // Hash even when the user is missing, so response time does not reveal which emails exist.
    $hash = $user?->password ?? Hash::make(Str::random(32));

    if ($user === null || ! Hash::check($password, $hash)) {
      throw ValidationException::withMessages([
        'email' => ['The provided credentials are incorrect.'],
      ]);
    }

    return $user;
  }

  public function createPortalAccount(Customer $customer, string $password): User
  {
    if (User::query()->where('customer_id', $customer->id)->exists()) {
      throw new ConflictException('This customer already has a portal account.');
    }

    if (User::query()->where('email', $customer->email)->exists()) {
      throw new ConflictException('This email is already used by another account.');
    }

    return User::create([
      'name' => $customer->name,
      'email' => $customer->email,
      'password' => $password,
      'role' => User::ROLE_CUSTOMER,
      'merchant_id' => $customer->merchant_id,
      'customer_id' => $customer->id,
    ]);
  }
}
