<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Units\UnitLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class UrlValidationUnitsTest extends TestCase
{
    use RefreshDatabase, InteractsWithMerchant;

    private const UPSTREAM = 'https://validator.test/validate';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.url_validation.url' => self::UPSTREAM,
            'services.url_validation.key' => 'test-key',
        ]);
    }

    private function customerOnPlan(int $includedUnits): User
    {
        $plan = Plan::factory()->create([
            'merchant_id' => $this->merchant->id,
            'code' => 'url-'.$includedUnits,
            'included_units' => $includedUnits,
            'overage_unit_price' => null,
        ]);

        $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);
        app(SubscriptionService::class)->subscribe($customer->id, $plan->id);

        $user = User::create([
            'name' => $customer->name,
            'email' => 'c'.$customer->id.'@example.test',
            'password' => 'correct-horse-battery',
            'role' => User::ROLE_CUSTOMER,
            'merchant_id' => $this->merchant->id,
            'customer_id' => $customer->id,
        ]);

        Sanctum::actingAs($user);

        return $user;
    }

    private function validate(string $url = 'https://example.com'): TestResponse
    {
        return $this->postJson('/api/v1/customer/url-validations', ['url' => $url]);
    }

    private function fakeOk(): void
    {
        Http::fake([
            'validator.test/*' => Http::response(['valid' => true, 'normalized_url' => 'https://example.com/'], 200),
        ]);
    }

    public function test_successful_validation_deducts_two_units(): void
    {
        $this->customerOnPlan(1000);
        $this->fakeOk();

        $this->validate()
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('units_deducted', 2)
            ->assertJsonPath('remaining_units', 998)
            ->assertJsonPath('api_executed', true)
            ->assertJsonPath('result.valid', true);

        $this->assertDatabaseHas('unit_transactions', [
            'status' => 'success',
            'units' => 2,
            'remaining_units' => 998,
            'endpoint' => '/api/v1/customer/url-validations',
            'plan_code' => 'url-1000',
        ]);
        $this->assertDatabaseHas('usage_events', ['metric' => 'url_validation', 'quantity' => 2]);
    }

    public function test_insufficient_units_returns_402_and_never_calls_the_validator(): void
    {
        $this->customerOnPlan(4); // enough for exactly two calls
        $this->fakeOk();

        $this->validate()->assertOk();
        $this->validate()->assertOk();

        $this->validate()
            ->assertStatus(402)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('message', 'Insufficient units. Please upgrade or renew your subscription.')
            ->assertJsonPath('api_executed', false)
            ->assertJsonPath('units_deducted', 0)
            ->assertJsonPath('remaining_units', 0);

        Http::assertSentCount(2);
        $this->assertDatabaseHas('unit_transactions', ['status' => 'rejected', 'units' => 0]);
    }

    public function test_failed_validator_call_keeps_the_balance_unchanged(): void
    {
        $this->customerOnPlan(1000);
        Http::fake(['validator.test/*' => Http::response(['error' => 'down'], 500)]);

        $this->validate()
            ->assertStatus(502)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('units_deducted', 0)
            ->assertJsonPath('remaining_units', 1000);

        $this->assertDatabaseHas('unit_transactions', ['status' => 'failed', 'units' => 2]);
        $this->assertSame(0, (int) DB::table('unit_cycles')->value('held_units'));
        $this->assertSame(0, (int) DB::table('unit_cycles')->value('consumed_units'));
    }

    public function test_balance_endpoint_reflects_completed_calls(): void
    {
        $this->customerOnPlan(500);
        $this->fakeOk();
        $this->validate()->assertOk();

        $this->getJson('/api/v1/customer/units')
            ->assertOk()
            ->assertJsonPath('data.remaining', 498)
            ->assertJsonPath('data.calls_remaining', 249)
            ->assertJsonPath('data.unit_cost', 2);
    }

    public function test_history_lists_the_successful_call(): void
    {
        $this->customerOnPlan(1000);
        $this->fakeOk();
        $this->validate()->assertOk();

        $this->getJson('/api/v1/customer/unit-transactions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'success')
            ->assertJsonPath('data.0.remaining_units', 998);
    }

    public function test_customer_without_subscription_is_rejected_without_calling_the_validator(): void
    {
        $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);
        Sanctum::actingAs(User::create([
            'name' => $customer->name,
            'email' => 'nosub@example.test',
            'password' => 'correct-horse-battery',
            'role' => User::ROLE_CUSTOMER,
            'merchant_id' => $this->merchant->id,
            'customer_id' => $customer->id,
        ]));
        $this->fakeOk();

        $this->validate()
            ->assertStatus(402)
            ->assertJsonPath('message', 'No active subscription. Please subscribe to a plan.')
            ->assertJsonPath('api_executed', false);

        Http::assertNothingSent();
    }

    public function test_renewal_cycle_is_anchored_to_the_subscription_start_day(): void
    {
        $ledger = app(UnitLedger::class);

        $this->assertSame(
            '2026-02-28',
            $ledger->cycleStart(CarbonImmutable::parse('2026-01-31', 'UTC'), CarbonImmutable::parse('2026-03-01', 'UTC'))->toDateString(),
        );
        $this->assertSame(
            '2026-01-15',
            $ledger->cycleStart(CarbonImmutable::parse('2026-01-15', 'UTC'), CarbonImmutable::parse('2026-02-14', 'UTC'))->toDateString(),
        );
        $this->assertSame(
            '2026-02-15',
            $ledger->cycleStart(CarbonImmutable::parse('2026-01-15', 'UTC'), CarbonImmutable::parse('2026-02-15', 'UTC'))->toDateString(),
        );
    }
}