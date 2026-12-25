<?php

namespace Tests\Unit;

use App\Support\ApiKey;
use PHPUnit\Framework\TestCase;

class ApiKeyTest extends TestCase
{
  public function test_generated_keys_are_well_formed_and_unique(): void
  {
    $a = ApiKey::generate();
    $b = ApiKey::generate();

    $this->assertTrue(ApiKey::isWellFormed($a));
    $this->assertNotSame($a, $b);
  }

  public function test_lookup_prefix_is_16_characters_taken_from_the_key(): void
  {
    $key = ApiKey::generate();

    $this->assertSame(16, strlen(ApiKey::lookupPrefix($key)));
    $this->assertStringStartsWith(ApiKey::lookupPrefix($key), $key);
  }

  public function test_hash_is_deterministic_sha256_hex(): void
  {
    $key = ApiKey::generate();

    $this->assertSame(64, strlen(ApiKey::hash($key)));
    $this->assertSame(ApiKey::hash($key), ApiKey::hash($key));
    $this->assertNotSame($key, ApiKey::hash($key));
  }

  public function test_rejects_keys_with_wrong_prefix_or_length(): void
  {
    $this->assertFalse(ApiKey::isWellFormed('sk_live_' . str_repeat('a', 40)));
    $this->assertFalse(ApiKey::isWellFormed('sb_live_short'));
  }
}
