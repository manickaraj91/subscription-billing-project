<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A request is valid but breaks a business rule (for example, changing to the plan the customer is already on).
 * Rendered as JSON in bootstrap/app.php.
 */
class BusinessException extends RuntimeException
{
  public function __construct(string $message, public readonly int $status = 422)
  {
    parent::__construct($message);
  }
}
