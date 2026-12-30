<?php

require_once __DIR__ . '/session.php';


// Check whether the user is authenticated.
if (!isset($_SESSION['user_id'])) {

    header('Location: /auth/login.php');

    exit;

}


/*
|--------------------------------------------------------------------------
| Role-based access control
|--------------------------------------------------------------------------
*/

function requireRole(array $allowedRoles): void
{
    if (!in_array(
        $_SESSION['role'] ?? '',
        $allowedRoles,
        true
    )) {

        http_response_code(403);

        exit(
            '403 Forbidden: You do not have permission.'
        );

    }
}