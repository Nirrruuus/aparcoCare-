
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

function redirectToTaskList(): void
{
    header('Location: index.php');
    exit;
}

// Navigation username.
$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

// Allowed values.
$priorities = ['High', 'Medium', 'Low'];

$statuses = [
    'Scheduled',
    'In Progress',
    'Delayed',
    'Completed',
    'Invalid'
];

// Form defaults.
$taskTitle = '';
$taskDescription = '';
$selectedPriority = 'Medium';
$selectedStatus = 'Scheduled';
$deadlineInput = '';
$selectedAssignee = '';
$selectedContractor = '';

$errorMessage = '';

// Fetch users for the staff assignment dropdown.
$userResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,role,accountStatus&order=username.asc'
);

$users = [];

if (!empty($userResult['success']) && is_array($userResult['data'])) {
    $users = $userResult['data'];
}

// Fetch active contractors.
$contractorResult = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,serviceType,contractorStatus'
        . '&contractorStatus=eq.Active'
        . '&order=contractorName.asc'
);

$contractors = [];

if (
    !empty($contractorResult['success']) &&
    is_array($contractorResult['data'])
) {
    $contractors = $contractorResult['data'];
} else {
    $errorMessage = 'Unable to load contractors. Please refresh the page and try again.';
}

// Generate a CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token.
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        $sessionToken === '' ||
        !is_string($submittedToken) ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $errorMessage = 'Your session token is invalid. Please refresh the page and try again.';
    } else {

        // Collect submitted form values.
        $taskTitle = trim($_POST['taskTitle'] ?? '');
        $taskDescription = trim($_POST['taskDescription'] ?? '');
        $selectedPriority = $_POST['taskPriority'] ?? '';
        $selectedStatus = $_POST['taskStatus'] ?? '';
        $deadlineInput = $_POST['deadline'] ?? '';
        $selectedAssignee = $_POST['assignedTo'] ?? '';
        $selectedContractor = $_POST['contractorId'] ?? '';

        // Validate title and description.
        if (!is_string($taskTitle) || $taskTitle === '') {
            $errorMessage = 'Please enter a task title.';
        } elseif (strlen($taskTitle) > 200) {
            $errorMessage = 'The task title cannot exceed 200 characters.';
        } elseif (!is_string($taskDescription) || $taskDescription === '') {
            $errorMessage = 'Please enter a task description.';
        } elseif (strlen($taskDescription) > 10000) {
            $errorMessage = 'The task description is too long.';
        } elseif (
            !is_string($selectedPriority) ||
            !in_array($selectedPriority, $priorities, true)
        ) {
            $errorMessage = 'Please select a valid priority.';
        } elseif (
            !is_string($selectedStatus) ||
            !in_array($selectedStatus, $statuses, true)
        ) {
            $errorMessage = 'Please select a valid task status.';
        } elseif (
            !is_string($selectedAssignee) ||
            (
                $selectedAssignee !== '' &&
                !ctype_digit($selectedAssignee)
            )
        ) {
            $errorMessage = 'Please select a valid assigned person.';
        } elseif (
            !is_string($selectedContractor) ||
            (
                $selectedContractor !== '' &&
                !ctype_digit($selectedContractor)
            )
        ) {
            $errorMessage = 'Please select a valid contractor.';
        } elseif (
            !is_string($deadlineInput) ||
            $deadlineInput === ''
        ) {
            $errorMessage = 'Please enter a deadline.';
        } elseif (!$contractorResult['success']) {
            $errorMessage = 'Contractors could not be verified. Please refresh the page and try again.';
        } else {

            // Interpret deadline as Malaysia local time.
            $localTimezone = new DateTimeZone('Asia/Kuala_Lumpur');

            $deadlineDate = DateTime::createFromFormat(
                '!Y-m-d\TH:i',
                $deadlineInput,
                $localTimezone
            );

            $dateErrors = DateTime::getLastErrors();

            if (
                !$deadlineDate ||
                (
                    $dateErrors !== false &&
                    (
                        $dateErrors['warning_count'] > 0 ||
                        $dateErrors['error_count'] > 0
                    )
                ) ||
                $deadlineDate->format('Y-m-d\TH:i') !== $deadlineInput
            ) {
                $errorMessage = 'Please enter a valid deadline.';
            } else {

                // Validate the selected staff member.
                $assigneeId = null;

                if ($selectedAssignee !== '') {

                    $assigneeId = (int) $selectedAssignee;
                    $validAssignee = false;

                    foreach ($users as $user) {

                        if ((int) $user['userId'] === $assigneeId) {

                            $isAdmin = ($user['role'] ?? '') === 'admin';
                            $isActive = ($user['accountStatus'] ?? '') === 'Active';

                            if ($isAdmin || $isActive) {
                                $validAssignee = true;
                            }

                            break;
                        }
                    }

                    if (!$validAssignee) {
                        $errorMessage = 'The selected account is not available for assignment.';
                    }
                }

                // Validate the selected contractor.
                $contractorId = null;

                if (
                    $errorMessage === '' &&
                    $selectedContractor !== ''
                ) {

                    $contractorId = (int) $selectedContractor;
                    $validContractor = false;

                    foreach ($contractors as $contractor) {

                        if (
                            (int) $contractor['contractorId'] === $contractorId &&
                            ($contractor['contractorStatus'] ?? '') === 'Active'
                        ) {
                            $validContractor = true;
                            break;
                        }
                    }

                    if (!$validContractor) {
                        $errorMessage = 'The selected contractor is unavailable. Please choose an active contractor.';
                    }
                }

                if ($errorMessage === '') {

                    // Convert Malaysia local time to UTC for Supabase.
                    $deadlineDate->setTimezone(new DateTimeZone('UTC'));

                    $taskData = [
                        'taskTitle' => $taskTitle,
                        'taskDescription' => $taskDescription,
                        'taskPriority' => $selectedPriority,
                        'taskStatus' => $selectedStatus,
                        'deadline' => $deadlineDate->format('Y-m-d\TH:i:s\Z'),
                        'assignedTo' => $assigneeId,
                        'contractorId' => $contractorId,
                        'createdAt' => gmdate('Y-m-d\TH:i:s\Z'),
                        'updatedAt' => gmdate('Y-m-d\TH:i:s\Z')
                    ];

                    // Create a standalone maintenance task.
                    $createResult = supabaseRequest(
                        'POST',
                        'maintenance_task',
                        $taskData
                    );

                    if (!empty($createResult['success'])) {
                        redirectToTaskList();
                    } else {
                        $errorMessage = 'Unable to create the maintenance task. Please check your Supabase permissions and try again.';
                    }
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Maintenance Task | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=7"
    >

</head>

<body>

<!-- Navigation -->
<header class="topbar">

    <div class="nav-container">

        <a href="../dashboard.php" class="brand">
            aparco<span>Care+</span>
        </a>

        <button
            class="menu-toggle"
            id="menuToggle"
            type="button"
            aria-label="Toggle navigation"
            aria-expanded="false"
        >
            ☰
        </button>

        <nav class="nav-menu" id="navMenu">

            <a href="../dashboard.php" class="nav-link">
                Home
            </a>

            <a href="../profile.php" class="nav-link">
                Profile
            </a>

            <a href="../../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>

        </nav>

    </div>

</header>


<main class="page-container profile-page-container">
    <?php if ($errorMessage !== ''): ?>

        <div class="alert alert-error">
            <?= escapeHtml($errorMessage) ?>
        </div>

    <?php endif; ?>


    <!-- Create Task Card -->
    <section class="profile-card">

        <div class="profile-heading">

            <h2>Task Details</h2>

            <p>
                This form creates a standalone maintenance task.
                It does not require a resident complaint.
            </p>

        </div>


        <form method="POST" action="create.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >


            <!-- Task Title -->
            <div class="profile-form-group">

                <label for="taskTitle">
                    Task Title
                </label>

                <input
                    type="text"
                    id="taskTitle"
                    name="taskTitle"
                    maxlength="200"
                    value="<?= escapeHtml($taskTitle) ?>"
                    placeholder="e.g. Repair corridor lights in Block A"
                    required
                >

            </div>


            <!-- Task Description -->
            <div class="profile-form-group">

                <label for="taskDescription">
                    Task Description
                </label>

                <textarea
                    id="taskDescription"
                    name="taskDescription"
                    rows="5"
                    maxlength="10000"
                    placeholder="Describe the maintenance work required..."
                    required
                ><?= escapeHtml($taskDescription) ?></textarea>

            </div>


            <!-- Task Priority -->
            <div class="profile-form-group">

                <label for="taskPriority">
                    Task Priority
                </label>

                <select
                    id="taskPriority"
                    name="taskPriority"
                    required
                >

                    <?php foreach ($priorities as $priority): ?>

                        <option
                            value="<?= escapeHtml($priority) ?>"
                            <?= $selectedPriority === $priority ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($priority) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Task Status -->
            <div class="profile-form-group">

                <label for="taskStatus">
                    Task Status
                </label>

                <select
                    id="taskStatus"
                    name="taskStatus"
                    required
                >

                    <?php foreach ($statuses as $status): ?>

                        <option
                            value="<?= escapeHtml($status) ?>"
                            <?= $selectedStatus === $status ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($status) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Deadline -->
            <div class="profile-form-group">

                <label for="deadline">
                    Deadline
                </label>

                <input
                    type="datetime-local"
                    id="deadline"
                    name="deadline"
                    value="<?= escapeHtml($deadlineInput) ?>"
                    required
                >

            </div>


            <!-- Responsible Staff -->
            <div class="profile-form-group">

                <label for="assignedTo">
                    Responsible Staff Member
                </label>

                <select
                    id="assignedTo"
                    name="assignedTo"
                >

                    <option value="">
                        Unassigned
                    </option>

                    <?php foreach ($users as $user): ?>

                        <?php

                        $isAdmin = ($user['role'] ?? '') === 'admin';
                        $isActive = ($user['accountStatus'] ?? '') === 'Active';

                        if (!$isAdmin && !$isActive) {
                            continue;
                        }

                        ?>

                        <option
                            value="<?= (int) $user['userId'] ?>"
                            <?= $selectedAssignee === (string) $user['userId'] ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($user['username']) ?>
                            (<?= escapeHtml($user['role']) ?>)
                        </option>

                    <?php endforeach; ?>

                </select>

                <p class="form-hint">
                    This is the staff member responsible for tracking the task.
                </p>

            </div>


            <!-- Assigned Contractor -->
            <div class="profile-form-group">

                <label for="contractorId">
                    Assigned Contractor
                </label>

                <select
                    id="contractorId"
                    name="contractorId"
                >

                    <option value="">
                        No contractor assigned
                    </option>

                    <?php foreach ($contractors as $contractor): ?>

                        <option
                            value="<?= (int) $contractor['contractorId'] ?>"
                            <?= $selectedContractor === (string) $contractor['contractorId'] ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($contractor['contractorName']) ?>
                            — <?= escapeHtml($contractor['serviceType']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <p class="form-hint">
                    Only active contractors are listed. You can leave this
                    blank and assign a contractor later.
                </p>

            </div>


            <!-- Form Buttons -->
            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Create Task
                </button>

                <a
                    href="index.php"
                    class="btn-back"
                >
                     Cancel
                </a>

            </div>
        </form>
    </section>
</main>


<script>

// Mobile navigation.
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {

        navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            navMenu.classList.contains('is-open') ? 'true' : 'false'
        );

    });

    navMenu.querySelectorAll('a').forEach(function (link) {

        link.addEventListener('click', function () {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute('aria-expanded', 'false');

        });

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 760) {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute('aria-expanded', 'false');

        }

    });

}
</script>
</body>
</html>