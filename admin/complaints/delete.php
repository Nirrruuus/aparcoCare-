<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';


/*
|--------------------------------------------------------------------------
| Helper Function
|--------------------------------------------------------------------------
*/

function escapeHtml($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}


/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['complaint_delete_csrf_token'])) {

    $_SESSION['complaint_delete_csrf_token'] =
        bin2hex(random_bytes(32));

}

$csrfToken = $_SESSION['complaint_delete_csrf_token'];

$errorMessage = '';


/*
|--------------------------------------------------------------------------
| Validate Complaint ID
|--------------------------------------------------------------------------
*/

$complaintId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {

    header('Location: index.php?error=invalid_id');

    exit;

}


/*
|--------------------------------------------------------------------------
| Retrieve Complaint Details
|--------------------------------------------------------------------------
*/

$result = supabaseRequest(

    'GET',

    'complaint',

    null,

    '?select=complaintId,title'
    . '&complaintId=eq.'
    . urlencode((string) $complaintId)

);

if (empty($result['success'])) {

    http_response_code(503);

    exit(
        'Unable to retrieve the complaint. Please try again.'
    );

}

if (!isset($result['data'][0])) {

    header('Location: index.php?error=not_found');

    exit;

}

$complaint = $result['data'][0];


/*
|--------------------------------------------------------------------------
| Handle Complaint Deletion
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    $submittedId = filter_input(
        INPUT_POST,
        'complaintId',
        FILTER_VALIDATE_INT
    );


    /*
    |--------------------------------------------------------------------------
    | Validate Deletion Request
    |--------------------------------------------------------------------------
    */

    if (

        !is_string($submittedToken) ||

        !hash_equals($csrfToken, $submittedToken) ||

        $submittedId !== $complaintId

    ) {

        $errorMessage =
            'Invalid deletion request. Please refresh the page and try again.';

    } else {


        /*
        |--------------------------------------------------------------------------
        | Delete Complaint
        |--------------------------------------------------------------------------
        */

        $deleteResult = supabaseRequest(

            'DELETE',

            'complaint',

            null,

            '?complaintId=eq.'
            . urlencode((string) $complaintId)

        );


        if (empty($deleteResult['success'])) {

            $databaseError = $deleteResult['data'] ?? [];

            $errorCode = is_array($databaseError)
                ? ($databaseError['code'] ?? '')
                : '';


            // Check for related records preventing deletion.
            if ($errorCode === '23503') {

                $errorMessage =
                    'This complaint cannot be deleted because it is linked '
                    . 'to existing maintenance tasks or operational alerts.';

            } else {

                $errorMessage =
                    'Unable to delete the complaint. Please try again.';

            }

            error_log(

                'Complaint deletion failed for complaint ID '
                . $complaintId
                . '. HTTP status: '
                . ($deleteResult['status'] ?? 'Unknown')
                . '. Error code: '
                . $errorCode

            );

        } else {


            /*
            |--------------------------------------------------------------------------
            | Verify Successful Deletion
            |--------------------------------------------------------------------------
            */

            $verificationResult = supabaseRequest(

                'GET',

                'complaint',

                null,

                '?select=complaintId'
                . '&complaintId=eq.'
                . urlencode((string) $complaintId)

            );


            if (

                !empty($verificationResult['success']) &&

                is_array($verificationResult['data'] ?? null) &&

                empty($verificationResult['data'])

            ) {

                // Remove the used security token.
                unset($_SESSION['complaint_delete_csrf_token']);

                header('Location: index.php?deleted=1');

                exit;

            } elseif (

                !empty($verificationResult['success']) &&

                !empty($verificationResult['data'])

            ) {

                $errorMessage =
                    'The complaint was not deleted. Please check '
                    . 'the database permissions.';

            } else {

                $errorMessage =
                    'Unable to verify the deletion. Please return '
                    . 'to Complaint Management and check the complaint record.';

            }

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

    <title>Delete Complaint | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/assets/css/style.css?v=4"
    >

</head>

<body>

<main class="complaint-delete-page">

    <section class="complaint-delete-card">

        <h1>Delete Complaint</h1>

        <p>
            Are you sure you want to delete this complaint?
        </p>


        <p>

            <strong>
                Complaint #<?= escapeHtml($complaintId) ?>:
            </strong>

            <?= escapeHtml(
                $complaint['title'] ?? 'Untitled complaint'
            ) ?>

        </p>


        <p class="complaint-delete-warning">

            This action cannot be undone. Only delete complaints
            that are confirmed duplicates or invalid submissions.

        </p>


        <?php if (!empty($errorMessage)): ?>

            <p class="form-error">

                <?= escapeHtml($errorMessage) ?>

            </p>

        <?php endif; ?>


        <form

            method="POST"

            action="delete.php?id=<?= urlencode((string) $complaintId) ?>"

        >

            <input

                type="hidden"

                name="csrf_token"

                value="<?= escapeHtml($csrfToken) ?>"

            >


            <input

                type="hidden"

                name="complaintId"

                value="<?= escapeHtml($complaintId) ?>"

            >


            <button
                type="submit"
                class="btn-danger"
            >

                Confirm Delete

            </button>


            <a

                href="view.php?id=<?= urlencode((string) $complaintId) ?>"

                class="btn-secondary"

            >

                Cancel

            </a>
        </form>
    </section>
</main>
</body>
</html>