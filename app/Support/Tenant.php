<?php

namespace App\Support;

use App\Models\Merchant;
use RuntimeException;

final class Tenant
{
  /**
   * Returns the merchant bound to this request. Throws if none is bound,
   * so no code path can query tenant data without a scope.
   */
  public static function current(): Merchant
  {
    if (! app()->bound('current.merchant')) {
      throw new RuntimeException('No merchant context is bound. Refusing to run unscoped.');
    }

    return app('current.merchant');
  }

  public static function id(): int
  {
    return (int) self::current()->getKey();
  }
}
