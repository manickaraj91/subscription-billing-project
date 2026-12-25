<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
        $merchant = Merchant::factory()->create([
            'name' => 'Demo Merchant',
            'slug' => 'demo-merchant',
        ]);

        $starter = Plan::factory()->create([
            'merchant_id' => $merchant->id,
            'code' => 'starter',
            'name' => 'Starter',
            'base_price' => '29.00',
            'included_units' => 1000,
            'overage_unit_price' => '0.0500',
        ]);

        $growth = Plan::factory()->create([
            'merchant_id' => $merchant->id,
            'code' => 'growth',
            'name' => 'Growth',
            'base_price' => '99.00',
            'included_units' => 10000,
            'overage_unit_price' => '0.0300',
        ]);

        $customers = Customer::factory()->count(3)->create([
            'merchant_id' => $merchant->id,
        ]);

        // Customer 1: started on Starter two months ago, moved to Growth 10 days ago.
        // This shows a closed period and an open period.
        $upgraded = Subscription::factory()
            ->withPlan($starter, now()->subMonths(2)->startOfDay())
            ->create([
                'merchant_id' => $merchant->id,
                'customer_id' => $customers[0]->id,
                'started_at' => now()->subMonths(2)->startOfDay(),
            ]);

        $changeDate = now()->subDays(10)->startOfDay();
        $upgraded->currentPeriod->update(['effective_to' => $changeDate]);

        \App\Models\SubscriptionPlanPeriod::create([
            'subscription_id' => $upgraded->id,
            'plan_id' => $growth->id,
            'effective_from' => $changeDate,
            'effective_to' => null,
            'currency' => $growth->currency,
            'base_price_snapshot' => $growth->base_price,
            'included_units_snapshot' => $growth->included_units,
            'overage_unit_price_snapshot' => $growth->overage_unit_price,
        ]);

        // Customer 2: a single open period on Starter.
        Subscription::factory()
            ->withPlan($starter)
            ->create([
                'merchant_id' => $merchant->id,
                'customer_id' => $customers[1]->id,
                'started_at' => now()->subMonth(),
            ]);

        // Customer 3 has no subscription, which tests the "unsubscribed" case.

        // A second merchant with its own data, for tenant-isolation tests in Phase 4.
        $other = Merchant::factory()->create([
            'name' => 'Other Merchant',
            'slug' => 'other-merchant',
        ]);

        $otherPlan = Plan::factory()->create([
            'merchant_id' => $other->id,
            'code' => 'starter',
            'name' => 'Starter',
        ]);

        $otherCustomer = Customer::factory()->create([
            'merchant_id' => $other->id,
            'external_id' => 'other_cust_1',
        ]);

        Subscription::factory()
            ->withPlan($otherPlan)
            ->create([
                'merchant_id' => $other->id,
                'customer_id' => $otherCustomer->id,
            ]);
    }
}
