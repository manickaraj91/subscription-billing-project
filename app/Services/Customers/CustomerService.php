<?php

namespace App\Services\Customers;

use App\Exceptions\ConflictException;
use App\Models\Customer;
use App\Support\Tenant;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerService
{
  public function paginate(int $perPage = 25): LengthAwarePaginator
  {
    Tenant::current();

    return Customer::query()->orderBy('id')->paginate($perPage);
  }

  public function find(string $id): Customer
  {
    Tenant::current();

    return Customer::query()->findOrFail($id);
  }

  public function create(array $data): Customer
  {
    Tenant::current();

    return Customer::create($data);
  }

  public function update(string $id, array $data): Customer
  {
    $customer = $this->find($id);
    $customer->update($data);

    return $customer->refresh();
  }

  public function delete(string $id): void
  {
    $customer = $this->find($id);

    if ($customer->subscriptions()->active()->exists()) {
      throw new ConflictException(
        'This customer has an active subscription. Cancel it before deleting the customer.'
      );
    }

    // Soft delete: usage events and invoices still reference this customer.
    $customer->delete();
  }
}
