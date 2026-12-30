<?php

require_once __DIR__ . '/../includes/session.php';

require_once __DIR__ . '/../config/supabase.php';


// If already logged in, redirect to the correct dashboard.
if (isset($_SESSION['user_id'])) {

    if ($_SESSION['role'] === 'admin') {

        header('Location: ../admin/dashboard.php');

    } else {

        header('Location: ../resident/dashboard.php');

    }

    exit;
}


$error = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = strtolower(trim($_POST['email'] ?? ''));

    $password = $_POST['password'] ?? '';


    if ($email === '' || $password === '') {

        $error = 'Please enter your email and password.';

    } else {

        $filters = '?email=eq.' . rawurlencode($email)

                 . '&select=userId,username,email,passwordHash,role,accountStatus,unitId';


        $result = supabaseRequest(

            'GET',

            'app_user',

            null,

            $filters

        );


        if (!$result['success']) {

            $error =
                'Unable to contact the login service. Please try again.';

        } else {

            $users = $result['data'];


            if (

                is_array($users) &&

                count($users) === 1 &&

                password_verify(
                    $password,
                    $users[0]['passwordHash']
                ) &&

                $users[0]['accountStatus'] === 'active'

            ) {

                $user = $users[0];


                /*
                |--------------------------------------------------------------------------
                | Generate a new secure session ID
                |--------------------------------------------------------------------------
                */

                if (!session_regenerate_id(true)) {

                    http_response_code(503);

                    exit(
                        'Unable to create a secure login session. '
                        . 'Please try again.'
                    );

                }


                $_SESSION = [];


                $_SESSION['user_id'] = $user['userId'];

                $_SESSION['username'] = $user['username'];

                $_SESSION['email'] = $user['email'];

                $_SESSION['role'] = $user['role'];

                $_SESSION['unit_id'] = $user['unitId'];


                // Record the authenticated session starting time.
                $_SESSION['auth_issued_at'] = time();


                /*
                |--------------------------------------------------------------------------
                | Save session before redirecting
                |--------------------------------------------------------------------------
                */

                $sessionSaved = session_write_close();


                if (
                    !$sessionSaved ||
                    $aparcoSessionHandler->writeFailed
                ) {

                    http_response_code(503);

                    exit(
                        'Unable to save your login session. '
                        . 'Please try again.'
                    );

                }


                // Update the user's last login time.
                supabaseRequest(

                    'PATCH',

                    'app_user',

                    [
                        'lastLoginAt' => gmdate(
                            'Y-m-d\TH:i:s\Z'
                        )
                    ],

                    '?userId=eq.' . (int) $user['userId']

                );


                if ($user['role'] === 'admin') {

                    header('Location: ../admin/dashboard.php');

                } else {

                    header('Location: ../resident/dashboard.php');

                }

                exit;

            }


            $error = 'Invalid email or password.';

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Login | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="../assets/css/style.css?v=7"
    >

</head>

<body class="login-page">

    <header class="login-brand-header">

        <div class="login-welcome">
            welcome to...
        </div>

        <h1 class="login-brand-name">
            aparco<span>Care+</span>
        </h1>

        <p class="login-tagline">
            operations &amp; maintenance system
        </p>

    </header>


    <main class="login-panel">

        <form
            class="login-form"
            method="POST"
            action=""
        >

            <?php if ($error !== ''): ?>

                <p class="login-error">

                    <?= htmlspecialchars(
                        $error,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </p>

            <?php endif; ?>


            <div class="login-field">

                <label for="email">
                    Email
                </label>

                <input

                    type="email"

                    id="email"

                    name="email"

                    autocomplete="username"

                    value="<?= htmlspecialchars(
                        $_POST['email'] ?? '',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"

                    required

                >

            </div>


            <div class="login-field">

                <label for="password">
                    Password
                </label>

                <input

                    type="password"

                    id="password"

                    name="password"

                    autocomplete="current-password"

                    required

                >

            </div>


            <button
                class="login-button"
                type="submit"
            >

                Log In

            </button>

        </form>

    </main>

</body>
</html>