<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../config/supabase.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$since = $_GET['since'] ?? '';

if ($since === '') {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'data' => []
    ]);

    exit;
}

try {

    $sinceDate = new DateTimeImmutable($since);

    $sinceDate = $sinceDate->setTimezone(
        new DateTimeZone('UTC')
    );

    $since = $sinceDate->format('Y-m-d\TH:i:s\Z');

} catch (Exception $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'data' => []
    ]);

    exit;
}

// Get newly published news posts.
$result = supabaseRequest(
    'GET',
    'news_post',
    null,
    '?select=postId,title,createdAt'
    . '&createdAt=gte.' . rawurlencode($since)
    . '&order=createdAt.asc'
);

if (
    !isset($result['success']) ||
    !$result['success']
) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'data' => []
    ]);

    exit;
}

echo json_encode([
    'success' => true,
    'data' => is_array($result['data'] ?? null)
        ? $result['data']
        : []
]);
exit;