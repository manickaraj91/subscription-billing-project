<?php
// Minimal stand-in for the URL validation API. Accepts any request and returns a valid result.
header('Content-Type: application/json');
$body = json_decode(file_get_contents('php://input'), true) ?: [];
echo json_encode([
    'valid' => true,
    'normalized_url' => $body['url'] ?? null,
]);