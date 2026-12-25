<?php

namespace App\Services\Plans;

use App\Exceptions\ConflictException;
use App\Models\Plan;
use App\Support\Tenant;
use Illuminate\Pagination\LengthAwarePaginator;

class PlanService
{
  public function paginate(int $perPage = 25): LengthAwarePaginator
  {
    Tenant::current();

    return Plan::query()->orderBy('id')->paginate($perPage);
  }

  public function find(string $id): Plan
  {
    Tenant::current();

    return Plan::query()->findOrFail($id);
  }

  public function create(array $data): Plan
  {
    Tenant::current();

    return Plan::create($data);
  }

  public function update(string $id, array $data): Plan
  {
    $plan = $this->find($id);
    $plan->update($data);

    // Existing subscription periods keep their own price snapshots,
    // so this update never changes what past customers were billed.
    return $plan->refresh();
  }

  public function delete(string $id): void
  {
    $plan = $this->find($id);

    if ($plan->subscriptionPeriods()->exists()) {
      throw new ConflictException(
        'This plan is used by subscriptions and cannot be deleted. Deactivate it instead.'
      );
    }

    $plan->delete();
  }
}
