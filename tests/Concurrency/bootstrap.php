<?php

// Boots the application outside PHPUnit, so separate PHP processes can race against
// the real database. Rows created here are committed, which is why these are scripts.

require __DIR__ . '/../../vendor/autoload.php';

$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
