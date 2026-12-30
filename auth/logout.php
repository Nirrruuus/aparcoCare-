<?php

require_once __DIR__ . '/../includes/session.php';

// Clear all session data.
$_SESSION = [];

// Retrieve the current session cookie configuration.
$params = session_get_cookie_params();

$cookieName = session_name();

// Destroy the session in Supabase.
if (!session_destroy()) {

    http_response_code(503);

    exit(
        'Unable to complete logout. Please try again.'
    );

}


// Remove the session cookie from the browser.
if (ini_get('session.use_cookies')) {

    setcookie(

        $cookieName,

        '',

        [

            'expires' => time() - 42000,

            'path' => $params['path'],

            'domain' => $params['domain'],

            'secure' => $params['secure'],

            'httponly' => $params['httponly'],

            'samesite' => 'Lax'
        ]
    );
}

// Remove the previous PHP session cookie if present.
if (isset($_COOKIE['PHPSESSID'])) {

    setcookie(

        'PHPSESSID',

        '',
        [
            'expires' => time() - 42000,

            'path' => '/',

            'secure' => $params['secure'],

            'httponly' => true,

            'samesite' => 'Lax'
        ]
    );
}

// Return to the login page.
header('Location: login.php');
exit;