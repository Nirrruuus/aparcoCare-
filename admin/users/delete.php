<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Only accept POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Verify the CSRF token.
$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (
    !is_string($submittedToken) ||
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $submittedToken)
) {
    $_SESSION['user_management_error'] =
        'Invalid request. Please refresh the page and try again.';

    header('Location: index.php');
    exit;
}

// Validate the user ID.
$userId = filter_input(INPUT_POST, 'userId', FILTER_VALIDATE_INT);

if (!$userId || $userId < 1) {
    $_SESSION['user_management_error'] = 'Invalid user ID.';

    header('Location: index.php');
    exit;
}

// Prevent an administrator from accidentally deleting their own account.
if (
    isset($_SESSION['user_id']) &&
    (string) $_SESSION['user_id'] === (string) $userId
) {
    $_SESSION['user_management_error'] =
        'You cannot delete your own account while logged in.';

    header('Location: index.php');
    exit;
}

// Check that the account exists before deleting it.
$userResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,role,unitId&userId=eq.' . $userId
);

if (
    !$userResult['success'] ||
    !is_array($userResult['data']) ||
    count($userResult['data']) === 0
) {
    $_SESSION['user_management_error'] =
        'User not found, or the account could not be verified.';

    header('Location: index.php');
    exit;
}

$user = $userResult['data'][0];

// Delete the selected account.
$deleteResult = supabaseRequest(
    'DELETE',
    'app_user',
    null,
    '?userId=eq.' . $userId
);

if ($deleteResult['success']) {
    // Rotate the CSRF token after a successful deletion.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $_SESSION['user_management_success'] =
        'User "' . $user['username'] . '" ('
        . $user['role'] . ') deleted successfully.';
} else {
    $_SESSION['user_management_error'] =
        'Could not delete the account. HTTP status: '
        . ($deleteResult['status'] ?? 'unknown')
        . '. Check whether another record depends on this user.';
}

header('Location: index.php');
exit;