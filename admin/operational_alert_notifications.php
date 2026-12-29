<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/supabase.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {

    /*
    |--------------------------------------------------------------------------
    | Retrieve pending operational alerts
    |--------------------------------------------------------------------------
    */

    $alerts = [];

    $pageSize = 200;
    $offset = 0;

    do {

        $result = supabaseRequest(
            'GET',
            'operational_alert',
            null,
            '?select=alertId,alertType,alertTitle,createdAt,alertStatus'
            . '&alertStatus=eq.Pending'
            . '&order=createdAt.desc,alertId.desc'
            . '&limit=' . $pageSize
            . '&offset=' . $offset
        );

        if (
            empty($result['success']) ||
            !is_array($result['data'] ?? null)
        ) {

            http_response_code(500);

            echo json_encode([
                'success' => false,
                'message' => 'Unable to retrieve operational alerts.'
            ]);

            exit;
        }

        $rows = $result['data'];

        foreach ($rows as $alert) {

            $alerts[] = $alert;

        }

        $offset += count($rows);

    } while (count($rows) === $pageSize);


    /*
    |--------------------------------------------------------------------------
    | Count operational alert types
    |--------------------------------------------------------------------------
    */

    $counts = [
        'Overdue Maintenance' => 0,
        'Unresolved Complaint' => 0,
        'Upcoming Maintenance' => 0
    ];

    foreach ($alerts as $alert) {

        $alertType = $alert['alertType'] ?? '';

        if (isset($counts[$alertType])) {

            $counts[$alertType]++;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Return notification response
    |--------------------------------------------------------------------------
    */

    echo json_encode([

        'success' => true,

        'totalPending' => count($alerts),

        'counts' => $counts

    ]);

} catch (Throwable $e) {

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'An unexpected error occurred.'
    ]);

}