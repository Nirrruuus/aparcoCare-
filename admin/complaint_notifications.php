<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/supabase.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {

    // Capture the server time before checking complaints.
    $checkedAt = new DateTimeImmutable(
        'now',
        new DateTimeZone('UTC')
    );

    $checkedAtString = $checkedAt->format('Y-m-d\TH:i:s.u\Z');

    $since = $_GET['since'] ?? '';

    if (!is_string($since)) {

        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Invalid notification timestamp.'
        ]);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | Prepare notification query
    |--------------------------------------------------------------------------
    */

    $query = '?select=complaintId,title,createdTime'
        . '&createdTime=lt.' . rawurlencode($checkedAtString);

    if ($since === '') {

        // First-time access: retrieve existing submitted complaints.
        $query .= '&complaintStatus=eq.Submitted';

    } else {

        try {

            $date = new DateTimeImmutable($since);

            $since = $date->setTimezone(
                new DateTimeZone('UTC')
            )->format('Y-m-d\TH:i:s.u\Z');

        } catch (Exception $e) {

            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid notification timestamp.'
            ]);

            exit;
        }

        // Retrieve complaints submitted since the last acknowledged check.
        $query .= '&createdTime=gte.' . rawurlencode($since);
    }

    $query .= '&order=createdTime.asc,complaintId.asc';

    /*
    |--------------------------------------------------------------------------
    | Retrieve complaint notifications
    |--------------------------------------------------------------------------
    */

    $notifications = [];

    $pageSize = 200;
    $offset = 0;

    do {

        $result = supabaseRequest(
            'GET',
            'complaint',
            null,
            $query
                . '&limit=' . $pageSize
                . '&offset=' . $offset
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

        $rows = $result['data'];

        foreach ($rows as $complaint) {

            $notifications[] = [
                'complaintId' => $complaint['complaintId'] ?? null,
                'title' => $complaint['title'] ?? 'New complaint',
                'createdTime' => $complaint['createdTime'] ?? null
            ];
        }

        $offset += count($rows);

    } while (count($rows) === $pageSize);

    echo json_encode([
        'success' => true,
        'checkedAt' => $checkedAtString,
        'notifications' => $notifications
    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'An unexpected error occurred.'
    ]);
}