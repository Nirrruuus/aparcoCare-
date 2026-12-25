<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function escapeHtml($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$taskId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$taskId || $taskId < 1) {
    header('Location: index.php');
    exit;
}

// Get the selected task.
$taskResult = supabaseRequest(
    'GET',
    'maintenance_task',
    null,
    '?select=taskId,complaintId,taskPriority,taskStatus,deadline&taskId=eq.'
        . $taskId
);

if (
    empty($taskResult['success']) ||
    empty($taskResult['data']) ||
    !isset($taskResult['data'][0])
) {
    header('Location: index.php');
    exit;
}

$task = $taskResult['data'][0];

$complaintTitle = 'Complaint unavailable';

// Get the linked complaint title.
$complaintResult = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=title&complaintId=eq.'
        . (int) $task['complaintId']
);

if (
    !empty($complaintResult['success']) &&
    !empty($complaintResult['data'][0])
) {
    $complaintTitle = $complaintResult['data'][0]['title'] ?? $complaintTitle;
}

$errorMessage = '';

$allowedStatuses = ['Completed', 'Invalid'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';

    // Validate CSRF token.
    if (
        $sessionToken === '' ||
        !is_string($submittedToken) ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $errorMessage = 'Invalid session token. Please refresh the page and try again.';
    } elseif (!in_array($task['taskStatus'], $allowedStatuses, true)) {
        $errorMessage = 'Only Completed or Invalid tasks can be deleted.';
    } elseif (($_POST['confirm_delete'] ?? '') !== 'yes') {
        $errorMessage = 'Please confirm that you want to delete this task.';
    } else {

        // Delete only the maintenance task.
        $deleteResult = supabaseRequest(
            'DELETE',
            'maintenance_task',
            null,
            '?taskId=eq.' . $taskId
        );

        if (!empty($deleteResult['success'])) {
            header('Location: index.php');
            exit;
        }

        $errorMessage = 'Unable to delete the task. Please check your Supabase permissions and try again.';
    }
}

// Create CSRF token if needed.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Delete Maintenance Task | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=6"
    >
</head>

<body>

<!-- Navigation -->
<header class="topbar">
    <div class="nav-container">
        <a href="dashboard.php" class="brand">
            aparco<span>Care+</span>
        </a>

        <button class="menu-toggle" id="menuToggle"
                type="button"
                aria-label="Toggle navigation"
                aria-expanded="false">
            ☰
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="dashboard.php" class="nav-link active">Home</a>
            <a href="profile.php" class="nav-link">Profile</a>
            <a href="../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>
    </div>
</header>

<main class="page-container">

    <section class="page-header">
        <div>
            <h1>Delete Maintenance Task</h1>
            <p>Review the task details before confirming deletion.</p>
        </div>
    </section>

    <section class="content-panel">

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-error">
                <?= escapeHtml($errorMessage) ?>
            </div>
        <?php endif; ?>

        <h2>Task Information</h2>

        <p>
            <strong>Task ID:</strong>
            <?= escapeHtml($task['taskId']) ?>
        </p>

        <p>
            <strong>Complaint:</strong>
            <?= escapeHtml($complaintTitle) ?>
            (ID: <?= escapeHtml($task['complaintId']) ?>)
        </p>

        <p>
            <strong>Priority:</strong>
            <?= escapeHtml($task['taskPriority']) ?>
        </p>

        <p>
            <strong>Status:</strong>
            <?= escapeHtml($task['taskStatus']) ?>
        </p>

        <?php if (in_array($task['taskStatus'], $allowedStatuses, true)): ?>

            <p>
                Are you sure you want to delete this maintenance task?
                This action cannot be undone.
            </p>

            <form
                method="POST"
                action="delete.php?id=<?= (int) $taskId ?>"
                onsubmit="return confirm('Are you sure you want to permanently delete this maintenance task?');"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="confirm_delete"
                    value="yes"
                >

                <div class="form-actions">

                    <button type="submit" class="btn-primary">
                        Confirm Delete
                    </button>

                    <a href="index.php" class="btn-secondary">
                        Cancel
                    </a>

                </div>

            </form>

        <?php else: ?>

            <p>
                This task cannot be deleted because its status is
                <strong><?= escapeHtml($task['taskStatus']) ?></strong>.
                Only Completed or Invalid tasks can be deleted.
            </p>

            <a href="index.php" class="btn-secondary">
                Back to Maintenance Tasks
            </a>

        <?php endif; ?>

    </section>

</main>

<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {
    menuToggle.addEventListener('click', function () {
        navMenu.classList.toggle('active');

        menuToggle.setAttribute(
            'aria-expanded',
            navMenu.classList.contains('active')
        );
    });
}
</script>
</body>
</html>