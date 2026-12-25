<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

function escapeHtml($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirectToTaskList(): void
{
    header('Location: index.php');
    exit;
}

/**
 * Resolve pending overdue and upcoming maintenance alerts
 * when the related maintenance task is completed.
 */
function resolvePendingTaskAlerts(int $taskId): bool
{
    $alertTypes = [
        'Overdue Maintenance',
        'Upcoming Maintenance'
    ];

    foreach ($alertTypes as $alertType) {
        $result = supabaseRequest(
            'PATCH',
            'operational_alert',
            [
                'alertStatus' => 'Resolved'
            ],
            '?taskId=eq.' . $taskId
                . '&alertType=eq.' . rawurlencode($alertType)
                . '&alertStatus=eq.Pending'
        );

        if (empty($result['success'])) {
            return false;
        }
    }

    return true;
}

$taskId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$taskId || $taskId < 1) {
    redirectToTaskList();
}

// Fetch the task, including its assigned contractor.
$taskResult = supabaseRequest(
    'GET',
    'maintenance_task',
    null,
    '?select=taskId,complaintId,taskTitle,taskDescription,taskPriority,taskStatus,deadline,assignedTo,contractorId&taskId=eq.'
        . $taskId
);

if (
    empty($taskResult['success']) ||
    empty($taskResult['data'][0])
) {
    redirectToTaskList();
}

$task = $taskResult['data'][0];

// Fetch complaint information only if this task is complaint-linked.
$complaint = [];
$category = null;
$resident = null;
$unitNumber = 'Not available';

if (!empty($task['complaintId'])) {
    $complaintResult = supabaseRequest(
        'GET',
        'complaint',
        null,
        '?select=complaintId,title,userId,categoryId&complaintId=eq.'
            . (int) $task['complaintId']
    );

    if (
        !empty($complaintResult['success']) &&
        !empty($complaintResult['data'][0])
    ) {
        $complaint = $complaintResult['data'][0];

        $categoryResult = supabaseRequest(
            'GET',
            'complaint_category',
            null,
            '?select=categoryId,categoryName&categoryId=eq.'
                . (int) ($complaint['categoryId'] ?? 0)
        );

        if (
            !empty($categoryResult['success']) &&
            !empty($categoryResult['data'][0])
        ) {
            $category = $categoryResult['data'][0];
        }

        if (!empty($complaint['userId'])) {
            $residentResult = supabaseRequest(
                'GET',
                'app_user',
                null,
                '?select=userId,username,unitId&userId=eq.'
                    . (int) $complaint['userId']
            );

            if (
                !empty($residentResult['success']) &&
                !empty($residentResult['data'][0])
            ) {
                $resident = $residentResult['data'][0];

                if (!empty($resident['unitId'])) {
                    $unitResult = supabaseRequest(
                        'GET',
                        'unit',
                        null,
                        '?select=unitNumber&unitId=eq.'
                            . (int) $resident['unitId']
                    );

                    if (
                        !empty($unitResult['success']) &&
                        !empty($unitResult['data'][0])
                    ) {
                        $unitNumber = $unitResult['data'][0]['unitNumber'];
                    }
                }
            }
        }
    }
}

// Fetch users for the responsible-person dropdown.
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

// Fetch contractors, including inactive contractors that may already
// be assigned to this task.
$contractorResult = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,serviceType,contractorStatus&order=contractorName.asc'
);

$contractors = [];

if (
    !empty($contractorResult['success']) &&
    is_array($contractorResult['data'])
) {
    $contractors = $contractorResult['data'];
}

$priorities = ['High', 'Medium', 'Low'];

$statuses = [
    'Scheduled',
    'In Progress',
    'Delayed',
    'Completed',
    'Invalid'
];

// Prepare form values.
$taskTitle = $task['taskTitle']
    ?? ($complaint['title'] ?? '');

$taskDescription = $task['taskDescription'] ?? '';

$selectedPriority = $task['taskPriority'] ?? 'Medium';
$selectedStatus = $task['taskStatus'] ?? 'Scheduled';

$selectedAssignee = ($task['assignedTo'] ?? null) === null
    ? ''
    : (string) $task['assignedTo'];

$selectedContractor = ($task['contractorId'] ?? null) === null
    ? ''
    : (string) $task['contractorId'];

try {
    $deadlineDate = new DateTime($task['deadline']);
    $deadlineDate->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'));
    $deadlineInput = $deadlineDate->format('Y-m-d\TH:i');
} catch (Exception $e) {
    $deadlineInput = '';
}

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF protection.
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        $sessionToken === '' ||
        !is_string($submittedToken) ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $errorMessage = 'Your session token is invalid. Please refresh the page and try again.';
    } else {
        $taskTitle = trim($_POST['taskTitle'] ?? '');
        $taskDescription = trim($_POST['taskDescription'] ?? '');

        $selectedPriority = $_POST['taskPriority'] ?? '';
        $selectedStatus = $_POST['taskStatus'] ?? '';
        $selectedAssignee = $_POST['assignedTo'] ?? '';
        $selectedContractor = $_POST['contractorId'] ?? '';
        $deadlineInput = $_POST['deadline'] ?? '';

        // Validate title and description.
        if (!is_string($taskTitle) || $taskTitle === '') {
            $errorMessage = 'Please enter a task title.';
        } elseif (strlen($taskTitle) > 200) {
            $errorMessage = 'The task title cannot exceed 200 characters.';
        } elseif (!is_string($taskDescription)) {
            $errorMessage = 'Please enter a valid task description.';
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
        } else {
            // Validate the deadline using Malaysia local time.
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
                // Validate the selected responsible person.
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

                // Validate the contractor.
                $contractorId = null;

                if (
                    $errorMessage === '' &&
                    $selectedContractor !== ''
                ) {
                    $contractorId = (int) $selectedContractor;
                    $validContractor = false;

                    foreach ($contractors as $contractor) {
                        if (
                            (int) $contractor['contractorId']
                            === $contractorId
                        ) {
                            $isActiveContractor =
                                ($contractor['contractorStatus'] ?? '') === 'Active';

                            $isAlreadyAssigned =
                                (string) ($task['contractorId'] ?? '')
                                === (string) $contractorId;

                            if ($isActiveContractor || $isAlreadyAssigned) {
                                $validContractor = true;
                            }

                            break;
                        }
                    }

                    if (!$validContractor) {
                        $errorMessage = 'The selected contractor is not available for assignment.';
                    }
                }

                if ($errorMessage === '') {
                    // Convert Malaysia time to UTC for Supabase.
                    $deadlineDate->setTimezone(new DateTimeZone('UTC'));

                    $updateData = [
                        'taskTitle' => $taskTitle,
                        'taskDescription' => $taskDescription,
                        'taskPriority' => $selectedPriority,
                        'taskStatus' => $selectedStatus,
                        'deadline' => $deadlineDate->format('Y-m-d\TH:i:s\Z'),
                        'assignedTo' => $assigneeId,
                        'contractorId' => $contractorId,
                        'updatedAt' => gmdate('Y-m-d\TH:i:s\Z')
                    ];

                    $updateResult = supabaseRequest(
                        'PATCH',
                        'maintenance_task',
                        $updateData,
                        '?taskId=eq.' . $taskId
                    );

                    if (!empty($updateResult['success'])) {
                        // Update linked complaint priority only when
                        // this task belongs to a resident complaint.
                        if (!empty($task['complaintId'])) {
                            $complaintUpdate = supabaseRequest(
                                'PATCH',
                                'complaint',
                                [
                                    'priorityAssigned' => $selectedPriority
                                ],
                                '?complaintId=eq.'
                                    . (int) $task['complaintId']
                            );

                            if (empty($complaintUpdate['success'])) {
                                $errorMessage = 'The task was updated, but the linked complaint priority could not be updated. Please check the complaint record.';
                            }
                        }

                        // Automatically resolve pending maintenance alerts
                        // when the task is marked Completed.
                        if (
                            $errorMessage === '' &&
                            $selectedStatus === 'Completed'
                        ) {
                            $alertsResolved = resolvePendingTaskAlerts(
                                (int) $taskId
                            );

                            if (!$alertsResolved) {
                                $errorMessage = 'The task was updated, but its alerts could not be updated. Please check your Supabase permissions and try again.';
                            }
                        }

                        // Redirect only when all required updates succeed.
                        if ($errorMessage === '') {
                            redirectToTaskList();
                        }
                    } else {
                        $errorMessage = 'Unable to update the maintenance task. Please check your Supabase permissions and try again.';
                    }
                }
            }
        }
    }
}

// Generate a CSRF token if needed.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Maintenance Task | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=6"
    >
</head>

<body>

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
            <a href="../dashboard.php" class="nav-link active">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">
    <section class="profile-card">

        <div class="profile-heading">
            <h2>Maintenance Task Details</h2>
            <p>Review the task information and update the required details below.</p>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="profile-message profile-error">
                <?= escapeHtml($errorMessage) ?>
            </div>
        <?php endif; ?>

        <!-- Task Information -->
        <div class="profile-form-group">

            <h3>Task Information</h3>

            <div class="profile-form-group">
                <label>Task ID</label>
                <input
                    type="text"
                    value="<?= escapeHtml($task['taskId']) ?>"
                    readonly
                >
            </div>

            <?php if (!empty($task['complaintId'])): ?>

                <div class="profile-form-group">
                    <label>House Unit</label>
                    <input
                        type="text"
                        value="<?= escapeHtml($unitNumber) ?>"
                        readonly
                    >
                </div>

                <div class="profile-form-group">
                    <label>Complaint</label>
                    <input
                        type="text"
                        value="<?= escapeHtml($complaint['title'] ?? 'Complaint unavailable') ?>"
                        readonly
                    >
                </div>

                <div class="profile-form-group">
                    <label>Complaint ID</label>
                    <input
                        type="text"
                        value="<?= escapeHtml($task['complaintId']) ?>"
                        readonly
                    >
                </div>

                <div class="profile-form-group">
                    <label>Resident Name</label>
                    <input
                        type="text"
                        value="<?= escapeHtml($resident['username'] ?? 'Unknown') ?>"
                        readonly
                    >
                </div>

                <div class="profile-form-group">
                    <label>Complaint Category</label>
                    <input
                        type="text"
                        value="<?= escapeHtml($category['categoryName'] ?? 'Unknown') ?>"
                        readonly
                    >
                </div>

            <?php else: ?>

                <div class="profile-form-group">
                    <label>Task Type</label>
                    <input
                        type="text"
                        value="Standalone Maintenance Task"
                        readonly
                    >
                </div>

                <p class="form-hint">
                    This task was created manually and is not linked to a resident complaint.
                </p>

            <?php endif; ?>

        </div>

        <div class="profile-divider"></div>

        <!-- Editable Task Details -->
        <div class="profile-heading">
            <h2>Update Task Details</h2>
            <p>Make changes to the maintenance task using the form below.</p>
        </div>

        <form method="POST" action="edit.php?id=<?= (int) $taskId ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >

            <div class="profile-form-group">
                <label for="taskTitle">Task Title</label>

                <input
                    type="text"
                    id="taskTitle"
                    name="taskTitle"
                    maxlength="200"
                    value="<?= escapeHtml($taskTitle) ?>"
                    required
                >
            </div>

            <div class="profile-form-group">
                <label for="taskDescription">Task Description</label>

                <textarea
                    id="taskDescription"
                    name="taskDescription"
                    rows="5"
                    maxlength="10000"
                ><?= escapeHtml($taskDescription) ?></textarea>
            </div>

            <div class="profile-form-group">
                <label for="taskPriority">Task Priority</label>

                <select id="taskPriority" name="taskPriority" required>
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

            <div class="profile-form-group">
                <label for="taskStatus">Task Status</label>

                <select id="taskStatus" name="taskStatus" required>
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

            <div class="profile-form-group">
                <label for="deadline">Deadline</label>

                <input
                    type="datetime-local"
                    id="deadline"
                    name="deadline"
                    value="<?= escapeHtml($deadlineInput) ?>"
                    required
                >
            </div>

            <div class="profile-form-group">
                <label for="assignedTo">Responsible Person</label>

                <select id="assignedTo" name="assignedTo">
                    <option value="">Unassigned</option>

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
            </div>

            <div class="profile-form-group">
                <label for="contractorId">Assigned Contractor</label>

                <select id="contractorId" name="contractorId">
                    <option value="">Unassigned</option>

                    <?php foreach ($contractors as $contractor): ?>
                        <?php
                        $contractorIdOption = (string) $contractor['contractorId'];
                        $isActiveContractor =
                            ($contractor['contractorStatus'] ?? '') === 'Active';

                        $isCurrentContractor =
                            $selectedContractor === $contractorIdOption;

                        if (!$isActiveContractor && !$isCurrentContractor) {
                            continue;
                        }
                        ?>

                        <option
                            value="<?= (int) $contractor['contractorId'] ?>"
                            <?= $isCurrentContractor ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($contractor['contractorName']) ?>
                            — <?= escapeHtml($contractor['serviceType']) ?>

                            <?php if (!$isActiveContractor): ?>
                                (Inactive — currently assigned)
                            <?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <p class="form-hint">
                    Only active contractors can be newly assigned.
                    You can leave this field unassigned if no contractor is needed.
                </p>
            </div>

            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Save Changes
                </button>

                <a href="index.php" class="btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </section>
</main>

<script>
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