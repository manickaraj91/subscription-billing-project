<?php

namespace Tests\Feature;

use App\Jobs\AggregateUsageDayJob;
use App\Models\Customer;
use App\Models\Merchant;
use App\Services\Usage\UsageAggregationService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class UsageAggregationTest extends TestCase
{
    use RefreshDatabase, InteractsWithMerchant;

    private const DAY = '2026-12-20';

    private function service(): UsageAggregationService
    {
        return app(UsageAggregationService::class);
    }

    private function day(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::DAY, 'UTC');
    }

    private function customer(Merchant $merchant, string $externalId): Customer
    {
        return Customer::factory()->create([
            'merchant_id' => $merchant->id,
            'external_id' => $externalId,
        ]);
    }

    /** Inserts an event with a past received_at, so it falls inside the cutoff. */
    private function seedEvent(
        Customer $customer,
        string $eventId,
        int $quantity,
        string $occurredAt,
        string $metric = 'api_calls',
        ?CarbonInterface $receivedAt = null,
    ): int {
        return DB::table('usage_events')->insertGetId([
            'merchant_id' => $customer->merchant_id,
            'event_id' => $eventId,
            'customer_id' => $customer->id,
            'metric' => $metric,
            'quantity' => $quantity,
            'occurred_at' => $occurredAt,
            'received_at' => ($receivedAt ?? now()->subHour())->format('Y-m-d H:i:s.u'),
        ]);
    }

    private function dailyTotal(Merchant $merchant, int $customerId, string $metric): ?object
    {
        return DB::table('daily_usage_aggregates')
            ->where('merchant_id', $merchant->id)
            ->where('customer_id', $customerId)
            ->where('usage_date', self::DAY)
            ->where('metric', $metric)
            ->first();
    }

    public function test_totals_are_grouped_by_customer_and_metric(): void
    {
        $a = $this->customer($this->merchant, 'cust_a');
        $b = $this->customer($this->merchant, 'cust_b');

        $this->seedEvent($a, 'e1', 5, self::DAY.' 10:00:00.000000');
        $this->seedEvent($a, 'e2', 7, self::DAY.' 11:00:00.000000');
        $this->seedEvent($a, 'e3', 2, self::DAY.' 12:00:00.000000', 'storage_gb');
        $this->seedEvent($b, 'e4', 10, self::DAY.' 13:00:00.000000');

        $this->assertSame('completed', $this->service()->aggregate($this->merchant->id, $this->day()));

        $aApi = $this->dailyTotal($this->merchant, $a->id, 'api_calls');
        $this->assertSame(12, (int) $aApi->total_quantity);
        $this->assertSame(2, (int) $aApi->event_count);

        $this->assertSame(2, (int) $this->dailyTotal($this->merchant, $a->id, 'storage_gb')->total_quantity);
        $this->assertSame(10, (int) $this->dailyTotal($this->merchant, $b->id, 'api_calls')->total_quantity);
    }

    public function test_chunk_boundaries_give_the_same_totals_and_cleanup_chunks(): void
    {
        config(['usage.aggregation_chunk_size' => 2]);

        $customer = $this->customer($this->merchant, 'cust_a');

        // 5 events with quantities 1..5 sum to 15. With chunks of 2, that is three chunks: 2, 2, 1.
        foreach ([1, 2, 3, 4, 5] as $i) {
            $this->seedEvent($customer, "e{$i}", $i, self::DAY." 0{$i}:00:00.000000");
        }

        $this->service()->aggregate($this->merchant->id, $this->day());

        $row = $this->dailyTotal($this->merchant, $customer->id, 'api_calls');
        $this->assertSame(15, (int) $row->total_quantity);
        $this->assertSame(5, (int) $row->event_count);

        // Finalize removes the temporary chunk rows.
        $this->assertSame(0, DB::table('usage_aggregation_chunks')->count());
    }

    public function test_rerunning_replaces_totals_instead_of_adding_to_them(): void
    {
        $customer = $this->customer($this->merchant, 'cust_a');
        $this->seedEvent($customer, 'e1', 5, self::DAY.' 10:00:00.000000');

        $this->service()->aggregate($this->merchant->id, $this->day());
        $this->service()->aggregate($this->merchant->id, $this->day());

        $row = $this->dailyTotal($this->merchant, $customer->id, 'api_calls');
        $this->assertSame(5, (int) $row->total_quantity);
        $this->assertSame(1, DB::table('daily_usage_aggregates')->where('usage_date', self::DAY)->count());
    }

    public function test_late_event_is_included_on_the_next_cycle_exactly_once(): void
    {
        $customer = $this->customer($this->merchant, 'cust_a');
        $this->seedEvent($customer, 'e1', 5, self::DAY.' 10:00:00.000000');

        $this->service()->aggregate($this->merchant->id, $this->day());

        // Arrives after the first run, but was received well before the next cutoff.
        $this->seedEvent(
            $customer,
            'late_1',
            3,
            self::DAY.' 09:00:00.000000',
            receivedAt: now()->subMinutes(10),
        );

        $this->service()->aggregate($this->merchant->id, $this->day());

        $this->assertSame(8, (int) $this->dailyTotal($this->merchant, $customer->id, 'api_calls')->total_quantity);
    }

    public function test_events_received_inside_the_lag_window_are_excluded(): void
    {
        $customer = $this->customer($this->merchant, 'cust_a');
        $this->seedEvent($customer, 'old', 5, self::DAY.' 10:00:00.000000');
        $this->seedEvent($customer, 'fresh', 100, self::DAY.' 11:00:00.000000', receivedAt: now());

        $this->service()->aggregate($this->merchant->id, $this->day());

        // The fresh event was received after the cutoff (now minus 5 minutes), so it is left for a later cycle.
        $this->assertSame(5, (int) $this->dailyTotal($this->merchant, $customer->id, 'api_calls')->total_quantity);
    }

    public function test_resume_after_failure_does_not_double_count(): void
    {
        config(['usage.aggregation_chunk_size' => 2]);

        $customer = $this->customer($this->merchant, 'cust_a');
        $e1 = $this->seedEvent($customer, 'e1', 3, self::DAY.' 10:00:00.000000');
        $e2 = $this->seedEvent($customer, 'e2', 4, self::DAY.' 11:00:00.000000');
        $this->seedEvent($customer, 'e3', 5, self::DAY.' 12:00:00.000000');

        // Simulate an earlier attempt that stored chunk 0 (e1 and e2) and then failed.
        $cutoff = now()->subMinutes(10)->format('Y-m-d H:i:s.u');

        $runId = DB::table('usage_aggregation_runs')->insertGetId([
            'merchant_id' => $this->merchant->id,
            'usage_date' => self::DAY,
            'status' => 'failed',
            'attempts' => 1,
            'cutoff_at' => $cutoff,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('usage_aggregation_chunks')->insert([
            'run_id' => $runId,
            'chunk_index' => 0,
            'first_event_id' => $e1,
            'last_event_id' => $e2,
            'last_occurred_at' => self::DAY.' 11:00:00.000000',
            'event_count' => 2,
            'totals' => json_encode([
                ['customer_id' => $customer->id, 'metric' => 'api_calls', 'quantity' => 7, 'events' => 2],
            ]),
            'created_at' => now(),
        ]);

        $this->service()->aggregate($this->merchant->id, $this->day());

        // 3 + 4 from the stored chunk, plus 5 from the resumed chunk. Not 7 + 12.
        $row = $this->dailyTotal($this->merchant, $customer->id, 'api_calls');
        $this->assertSame(12, (int) $row->total_quantity);
        $this->assertSame(3, (int) $row->event_count);
    }

    public function test_fresh_running_run_is_skipped_by_a_second_worker(): void
    {
        $customer = $this->customer($this->merchant, 'cust_a');
        $this->seedEvent($customer, 'e1', 5, self::DAY.' 10:00:00.000000');

        DB::table('usage_aggregation_runs')->insert([
            'merchant_id' => $this->merchant->id,
            'usage_date' => self::DAY,
            'status' => 'running',
            'attempts' => 1,
            'cutoff_at' => now()->subMinutes(5)->format('Y-m-d H:i:s.u'),
            'started_at' => now()->format('Y-m-d H:i:s.u'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('skipped', $this->service()->aggregate($this->merchant->id, $this->day()));
        $this->assertNull($this->dailyTotal($this->merchant, $customer->id, 'api_calls'));
    }

    public function test_empty_day_clears_previous_aggregates(): void
    {
        $customer = $this->customer($this->merchant, 'cust_a');

        DB::table('daily_usage_aggregates')->insert([
            'merchant_id' => $this->merchant->id,
            'customer_id' => $customer->id,
            'usage_date' => self::DAY,
            'metric' => 'api_calls',
            'total_quantity' => 99,
            'event_count' => 9,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->service()->aggregate($this->merchant->id, $this->day());

        $this->assertNull($this->dailyTotal($this->merchant, $customer->id, 'api_calls'));
    }

    public function test_aggregation_never_includes_another_merchants_events(): void
    {
        $mine = $this->customer($this->merchant, 'cust_a');
        $theirs = $this->customer($this->otherMerchant, 'cust_foreign');

        $this->seedEvent($mine, 'e1', 5, self::DAY.' 10:00:00.000000');
        $this->seedEvent($theirs, 'e2', 500, self::DAY.' 10:00:00.000000');

        $this->service()->aggregate($this->merchant->id, $this->day());

        $this->assertSame(5, (int) $this->dailyTotal($this->merchant, $mine->id, 'api_calls')->total_quantity);
        $this->assertSame(0, DB::table('daily_usage_aggregates')
            ->where('merchant_id', $this->merchant->id)
            ->where('customer_id', $theirs->id)
            ->count());
    }

    public function test_command_queues_one_job_per_active_merchant_per_date(): void
    {
        Queue::fake();

        // The trait creates two active merchants.
        $this->artisan('usage:aggregate', ['--date' => self::DAY])->assertSuccessful();

        Queue::assertPushed(AggregateUsageDayJob::class, 2);
    }
}