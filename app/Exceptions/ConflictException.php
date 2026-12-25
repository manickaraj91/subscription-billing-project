<?php

namespace App\Exceptions;

/**
 * The request conflicts with the current state of a resource (for example, deleting a plan that subscriptions use).
 */
class ConflictException extends BusinessException
{
  public function __construct(string $message)
  {
    parent::__construct($message, 409);
  }
}
