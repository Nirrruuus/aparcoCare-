<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/supabase.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $since = $_GET['since'] ?? '';

    if ($since === '') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Missing notification timestamp.'
        ]);
        exit;
    }

    try {
        $date = new DateTimeImmutable($since);
        $since = $date->setTimezone(
            new DateTimeZone('UTC')
        )->format('Y-m-d\TH:i:s.uP');
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid notification timestamp.'
        ]);
        exit;
    }

    // Retrieve complaints submitted since the last check.
    $result = supabaseRequest(
        'GET',
        'complaint',
        null,
        '?select=complaintId,title,createdTime'
        . '&createdTime=gte.' . rawurlencode($since)
        . '&order=createdTime.asc'
    );

    if (
        !isset($result['success']) ||
        $result['success'] !== true ||
        !is_array($result['data'] ?? null)
    ) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Unable to check new complaints.'
        ]);
        exit;
    }

    $notifications = [];

    foreach ($result['data'] as $complaint) {
        $notifications[] = [
            'complaintId' => $complaint['complaintId'] ?? null,
            'title' => $complaint['title'] ?? 'New complaint',
            'createdTime' => $complaint['createdTime'] ?? null
        ];
    }

    echo json_encode([
        'success' => true,
        'notifications' => $notifications
    ]);

} catch (Throwable $e) {
    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'An unexpected error occurred.'
    ]);
}