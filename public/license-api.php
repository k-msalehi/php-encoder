<?php
declare(strict_types=1);

/**
 * Public built-in license endpoint (PYP license protocol v1).
 * Encoded builds POST JSON here. No admin session / CSRF: answers are authenticated with the
 * project's Ed25519 key, exactly like the reference server in pyp-encoder/server/index.php.
 */

require __DIR__ . '/../src/bootstrap.php';

header('X-Content-Type-Options: nosniff');

$file = data_path('licenses.json');
if (!is_file($file)) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['status' => 'invalid', 'message' => 'The license store is not initialized yet.']);
    exit;
}

$limit = getenv('PYP_RATE_LIMIT');
$limit = $limit === false || $limit === '' ? 120 : max(0, (int)$limit);

try {
    (new Pyp\LicenseServer($file, $limit))->serve();
} catch (Throwable $e) {
    error_log('PYP Encoder license endpoint: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['status' => 'invalid', 'message' => 'Internal error.']);
}
