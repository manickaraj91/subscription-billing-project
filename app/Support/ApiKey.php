<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * API key format: "sb_live_" followed by 40 random alphanumeric characters.
 *
 * Storage: the first 16 characters (the "prefix") are kept in plain text for lookup.
 * The full key is stored only as a SHA-256 hash. SHA-256 is enough here because the
 * key has about 238 bits of randomness, so guessing it is not practical. Passwords
 * need bcrypt or argon2 because people choose them; generated keys do not need that.
 */
final class ApiKey
{
  public const PREFIX = 'sb_live_';

  private const RANDOM_LENGTH = 40;

  private const LOOKUP_LENGTH = 16;

  public static function generate(): string
  {
    return self::PREFIX . Str::random(self::RANDOM_LENGTH);
  }

  public static function isWellFormed(string $key): bool
  {
    return str_starts_with($key, self::PREFIX)
      && strlen($key) === strlen(self::PREFIX) + self::RANDOM_LENGTH;
  }

  public static function lookupPrefix(string $key): string
  {
    return substr($key, 0, self::LOOKUP_LENGTH);
  }

  public static function hash(string $key): string
  {
    return hash('sha256', $key);
  }
}
