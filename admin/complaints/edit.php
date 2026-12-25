
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function fetchComplaint($complaintId)
{
    $result = supabaseRequest(
        'GET',
        'complaint',
        null,
        '?select=*&complaintId=eq.'
        . rawurlencode((string) $complaintId)
        . '&limit=1'
    );

    if (
        empty($result['success']) ||
        empty($result['data']) ||
        !is_array($result['data'])
    ) {
        return null;
    }

    return $result['data'][0] ?? null;
}

/**
 * Get the resident's unit number.
 */
function fetchResidentUnitNumber($userId): string
{
    if (empty($userId)) {
        return 'Not assigned';
    }

    $userResult = supabaseRequest(
        'GET',
        'app_user',
        null,
        '?select=unitId&userId=eq.'
        . rawurlencode((string) $userId)
        . '&limit=1'
    );

    if (
        empty($userResult['success']) ||
        empty($userResult['data'][0]['unitId'])
    ) {
        return 'Not assigned';
    }

    $unitId = $userResult['data'][0]['unitId'];

    $unitResult = supabaseRequest(
        'GET',
        'unit',
        null,
        '?select=unitNumber&unitId=eq.'
        . rawurlencode((string) $unitId)
        . '&limit=1'
    );

    if (
        empty($unitResult['success']) ||
        empty($unitResult['data'][0]['unitNumber'])
    ) {
        return 'Not assigned';
    }

    return $unitResult['data'][0]['unitNumber'];
}

/**
 * Resolve pending unresolved-complaint alerts
 * when the complaint is marked Fixed.
 */
function resolvePendingComplaintAlerts(int $complaintId): bool
{
    $result = supabaseRequest(
        'PATCH',
        'operational_alert',
        [
            'alertStatus' => 'Resolved'
        ],
        '?complaintId=eq.' . $complaintId
        . '&alertType=eq.Unresolved%20Complaint'
        . '&alertStatus=eq.Pending'
    );

    return !empty($result['success']);
}

$complaintId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$complaintId || $complaintId < 1) {
    header('Location: index.php');
    exit;
}

$complaint = fetchComplaint($complaintId);

if (!$complaint) {
    header('Location: index.php?error=not_found');
    exit;
}

$error = '';

$allowedStatuses = [
    'Submitted',
    'Progressing',
    'Fixed'
];

$allowedPriorities = [
    'High',
    'Medium',
    'Low'
];

$status = $complaint['complaintStatus'] ?? 'Submitted';
$priority = $complaint['priorityAssigned'] ?? 'Medium';
$resolutionNotes = $complaint['resolutionNotes'] ?? '';

// Get resident unit number.
$unitNumber = fetchResidentUnitNumber(
    $complaint['userId'] ?? null
);

// Create a CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'Invalid form submission. Please refresh the page.';
    } else {
        $status = $_POST['complaintStatus'] ?? '';
        $priority = $_POST['priorityAssigned'] ?? '';
        $resolutionNotes = trim(
            $_POST['resolutionNotes'] ?? ''
        );

        if (
            !is_string($status) ||
            !in_array($status, $allowedStatuses, true)
        ) {
            $error = 'Please select a valid complaint status.';
        } elseif (
            !is_string($priority) ||
            !in_array($priority, $allowedPriorities, true)
        ) {
            $error = 'Please select a valid priority.';
        } elseif (!is_string($resolutionNotes)) {
            $error = 'Please enter valid resolution notes.';
        } elseif (strlen($resolutionNotes) > 5000) {
            $error = 'Resolution notes cannot exceed 5000 characters.';
        } elseif (
            $status === 'Fixed' &&
            $resolutionNotes === ''
        ) {
            $error = 'Please provide resolution notes before marking a complaint as fixed.';
        } else {
            $updateData = [
                'complaintStatus' => $status,
                'priorityAssigned' => $priority,
                'resolutionNotes' => $resolutionNotes
            ];

            $result = supabaseRequest(
                'PATCH',
                'complaint',
                $updateData,
                '?complaintId=eq.'
                . rawurlencode((string) $complaintId)
            );

            if (!empty($result['success'])) {

                // Resolve pending alerts when marked Fixed.
                if ($status === 'Fixed') {
                    $alertsResolved = resolvePendingComplaintAlerts(
                        (int) $complaintId
                    );

                    if (!$alertsResolved) {
                        $error = 'The complaint was updated, but its alert could not be updated. Please check your Supabase permissions.';
                    }
                }

                if ($error === '') {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header(
                        'Location: view.php?id='
                        . urlencode((string) $complaintId)
                        . '&updated=1'
                    );
                    exit;
                }
            } else {
                $error = 'Could not update the complaint. HTTP status: '
                    . ($result['status'] ?? 'unknown');
            }
        }
    }
}

// Get the latest complaint information.
$complaint = fetchComplaint($complaintId);

if (!$complaint) {
    header('Location: index.php?error=not_found');
    exit;
}

$title = $complaint['title'] ?? 'Untitled Complaint';
$description = $complaint['description'] ?? '';

$complaintReference = 'Complaint '
    . $complaintId
    . ' - Unit '
    . $unitNumber;

$navUsername = escapeHtml(
    $_SESSION['username'] ?? 'Admin'
);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Update Complaint | aparcoCare+</title>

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

            <a href="../dashboard.php" class="nav-link active">
                Home
            </a>

            <a href="../profile.php" class="nav-link">
                Profile
            </a>

            <a href="../../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $navUsername ?>
            </a>

        </nav>

    </div>
</header>

<main class="profile-page-container">

    <section class="profile-card">

        <div class="profile-heading">
            <h1>Update Complaint</h1>

            <p>
                Review the complaint information and update its
                progress or resolution.
            </p>
        </div>

        <!-- Complaint Reference -->
        <div class="complaint-view-section">

            <h2 class="complaint-view-section-heading">
                Complaint Information
            </h2>

            <div class="profile-form-group">
                <label>Complaint Reference</label>

                <input
                    type="text"
                    value="<?= escapeHtml($complaintReference) ?>"
                    readonly
                >
            </div>

            <div class="profile-form-group">
                <label>Complaint Title</label>

                <input
                    type="text"
                    value="<?= escapeHtml($title) ?>"
                    readonly
                >
            </div>

            <div class="profile-form-group">
                <label>Complaint Description</label>

                <textarea
                    rows="5"
                    readonly
                ><?= escapeHtml($description) ?></textarea>
            </div>

        </div>

        <div class="complaint-view-section">

            <h2 class="complaint-view-section-heading">
              Complaint Status and Priority
            </h2>

            <?php if ($error !== ''): ?>
                <div
                    class="profile-message profile-error"
                    role="alert"
                >
                    <?= escapeHtml($error) ?>
                </div>
            <?php endif; ?>

            <form
                method="POST"
                action="edit.php?id=<?= escapeHtml($complaintId) ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <!-- Complaint Status -->
                <div class="profile-form-group">

                    <label for="complaintStatus">
                        Complaint Status *
                    </label>

                    <select
                        id="complaintStatus"
                        name="complaintStatus"
                        required
                    >

                        <?php foreach ($allowedStatuses as $option): ?>

                            <option
                                value="<?= escapeHtml($option) ?>"
                                <?= $status === $option ? 'selected' : '' ?>
                            >
                                <?= escapeHtml($option) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <span class="form-hint">
                        Update the complaint as maintenance work progresses.
                    </span>

                </div>

                <!-- Assigned Priority -->
                <div class="profile-form-group">

                    <label for="priorityAssigned">
                        Assigned Priority *
                    </label>

                    <select
                        id="priorityAssigned"
                        name="priorityAssigned"
                        required
                    >

                        <?php foreach ($allowedPriorities as $option): ?>

                            <option
                                value="<?= escapeHtml($option) ?>"
                                <?= $priority === $option ? 'selected' : '' ?>
                            >
                                <?= escapeHtml($option) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <span class="form-hint">
                        Admin can adjust the assigned priority after
                        reviewing the complaint.
                    </span>

                </div>

                <!-- Resolution Notes -->
                <div class="profile-form-group">

                    <label for="resolutionNotes">
                        Progress / Resolution Notes
                    </label>

                    <textarea
                        id="resolutionNotes"
                        name="resolutionNotes"
                        rows="6"
                        maxlength="5000"
                        placeholder="Describe the action taken, current progress, or final resolution..."
                    ><?= escapeHtml($resolutionNotes) ?></textarea>

                    <span class="form-hint">
                        Explain what has been done or what still needs
                        to be done. Resolution notes are required when
                        marking a complaint as Fixed.
                    </span>

                </div>

                <!-- Form Actions -->
                <div class="profile-form-actions">

                    <a
                        href="view.php?id=<?= escapeHtml($complaintId) ?>"
                        class="btn-back"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="profile-update-button"
                    >
                        Save Changes
                    </button>

                </div>

            </form>

        </div>

    </section>

</main>

<footer class="site-footer">
    <p>
        &copy; <?= date('Y') ?> aparcoCare+ |
        Residential Community Management
    </p>
</footer>

<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {
        const isOpen = navMenu.classList.toggle('active');

        menuToggle.setAttribute(
            'aria-expanded',
            String(isOpen)
        );
    });

    navMenu.querySelectorAll('a').forEach(function (link) {

        link.addEventListener('click', function () {
            navMenu.classList.remove('active');

            menuToggle.setAttribute(
                'aria-expanded',
                'false'
            );
        });

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 760) {
            navMenu.classList.remove('active');

            menuToggle.setAttribute(
                'aria-expanded',
                'false'
            );
        }

    });

}
</script>

</body>
</html>
