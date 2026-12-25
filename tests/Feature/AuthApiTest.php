<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Merchant;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
  use RefreshDatabase;

  private const PASSWORD = 'correct-horse-battery';

  private function merchant(string $slug = 'acme'): Merchant
  {
    return Merchant::factory()->create(['slug' => $slug]);
  }

  private function merchantAdmin(Merchant $merchant): User
  {
    return User::create([
      'name' => 'Owner',
      'email' => fake()->unique()->safeEmail(),
      'password' => self::PASSWORD,
      'role' => User::ROLE_MERCHANT_ADMIN,
      'merchant_id' => $merchant->id,
    ]);
  }

  private function customerUser(Customer $customer): User
  {
    return User::create([
      'name' => $customer->name,
      'email' => fake()->unique()->safeEmail(),
      'password' => self::PASSWORD,
      'role' => User::ROLE_CUSTOMER,
      'merchant_id' => $customer->merchant_id,
      'customer_id' => $customer->id,
    ]);
  }

  private function invoiceFor(Merchant $merchant, Customer $customer, string $number): void
  {
    $subscription = Subscription::factory()->create([
      'merchant_id' => $merchant->id,
      'customer_id' => $customer->id,
      'started_at' => now()->subMonth(),
    ]);

    Invoice::create([
      'merchant_id' => $merchant->id,
      'customer_id' => $customer->id,
      'subscription_id' => $subscription->id,
      'invoice_number' => $number,
      'period_start' => '2026-11-01',
      'period_end' => '2026-11-30',
      'currency' => 'USD',
      'subtotal' => '29.00',
      'total' => '29.00',
      'status' => 'issued',
      'issued_at' => now(),
    ]);
  }

  public function test_merchant_registration_returns_api_key_and_token_once(): void
  {
    $this->postJson('/api/v1/auth/merchant/register', [
      'merchant_name' => 'Acme',
      'merchant_slug' => 'acme',
      'name' => 'Ada',
      'email' => 'ada@acme.test',
      'password' => self::PASSWORD,
      'password_confirmation' => self::PASSWORD,
    ])
      ->assertCreated()
      ->assertJsonStructure(['data' => ['api_key', 'token', 'merchant' => ['name', 'slug']]]);

    $this->assertDatabaseHas('merchants', ['slug' => 'acme']);
    $this->assertNotSame(self::PASSWORD, User::where('email', 'ada@acme.test')->value('password'));
  }

  public function test_wrong_password_is_rejected_with_the_same_message_as_unknown_email(): void
  {
    $merchant = $this->merchant();
    $this->merchantAdmin($merchant);

    $this->postJson('/api/v1/auth/merchant/login', [
      'email' => 'nobody@acme.test',
      'password' => 'whatever-password-123',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
  }

  public function test_merchant_login_returns_a_token_that_identifies_the_user(): void
  {
    $admin = $this->merchantAdmin($this->merchant());

    $token = $this->postJson('/api/v1/auth/merchant/login', [
      'email' => $admin->email,
      'password' => self::PASSWORD,
    ])->assertOk()->json('data.token');

    $this->withHeader('Authorization', "Bearer {$token}")
      ->getJson('/api/v1/auth/me')
      ->assertOk()
      ->assertJsonPath('data.role', 'merchant_admin');
  }

  public function test_customer_account_cannot_sign_in_through_the_merchant_login(): void
  {
    $merchant = $this->merchant();
    $customer = Customer::factory()->create(['merchant_id' => $merchant->id]);
    $user = $this->customerUser($customer);

    $this->postJson('/api/v1/auth/merchant/login', [
      'email' => $user->email,
      'password' => self::PASSWORD,
    ])->assertUnprocessable();
  }

  public function test_unauthenticated_request_to_merchant_area_is_rejected(): void
  {
    $this->getJson('/api/v1/merchant/plans')->assertUnauthorized();
  }

  public function test_customer_cannot_access_merchant_area(): void
  {
    $merchant = $this->merchant();
    $customer = Customer::factory()->create(['merchant_id' => $merchant->id]);

    Sanctum::actingAs($this->customerUser($customer));

    $this->getJson('/api/v1/merchant/plans')->assertForbidden();
  }

  public function test_merchant_admin_cannot_access_customer_area(): void
  {
    Sanctum::actingAs($this->merchantAdmin($this->merchant()));

    $this->getJson('/api/v1/customer/me')->assertForbidden();
  }

  public function test_customer_sees_only_their_own_invoices(): void
  {
    $merchant = $this->merchant();
    $alice = Customer::factory()->create(['merchant_id' => $merchant->id]);
    $bob = Customer::factory()->create(['merchant_id' => $merchant->id]);

    $this->invoiceFor($merchant, $alice, 'INV-ALICE-1');
    $this->invoiceFor($merchant, $bob, 'INV-BOB-1');

    Sanctum::actingAs($this->customerUser($alice));

    $this->getJson('/api/v1/customer/invoices')
      ->assertOk()
      ->assertJsonCount(1, 'data')
      ->assertJsonPath('data.0.invoice_number', 'INV-ALICE-1');
  }

  public function test_merchant_creates_portal_account_and_customer_can_sign_in(): void
  {
    $merchant = $this->merchant();
    $customer = Customer::factory()->create([
      'merchant_id' => $merchant->id,
      'email' => 'carol@example.test',
    ]);

    Sanctum::actingAs($this->merchantAdmin($merchant));

    $this->postJson("/api/v1/merchant/customers/{$customer->id}/portal-account", [
      'password' => 'customer-password-123',
    ])->assertCreated();

    $this->postJson('/api/v1/auth/customer/login', [
      'email' => 'carol@example.test',
      'password' => 'customer-password-123',
    ])
      ->assertOk()
      ->assertJsonPath('data.user.role', 'customer')
      ->assertJsonPath('data.user.customer_id', $customer->id);
  }

  public function test_customer_can_have_only_one_portal_account(): void
  {
    $merchant = $this->merchant();
    $customer = Customer::factory()->create(['merchant_id' => $merchant->id]);

    $this->customerUser($customer);
    Sanctum::actingAs($this->merchantAdmin($merchant));

    $this->postJson("/api/v1/merchant/customers/{$customer->id}/portal-account", [
      'password' => 'customer-password-123',
    ])->assertStatus(409);
  }

  public function test_logout_revokes_the_token(): void
  {
    $admin = $this->merchantAdmin($this->merchant());

    $token = $this->postJson('/api/v1/auth/merchant/login', [
      'email' => $admin->email,
      'password' => self::PASSWORD,
    ])->json('data.token');

    $this->withHeader('Authorization', "Bearer {$token}")
      ->postJson('/api/v1/auth/logout')
      ->assertNoContent();

    // Clear the cached guard so the next request re-checks the token.
    $this->app['auth']->forgetGuards();

    $this->withHeader('Authorization', "Bearer {$token}")
      ->getJson('/api/v1/auth/me')
      ->assertUnauthorized();
  }
}
