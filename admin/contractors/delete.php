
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
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Create CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$error = '';
$success = '';

// Get contractor ID.
$contractorId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contractorId = filter_input(INPUT_POST, 'contractorId', FILTER_VALIDATE_INT);
}

if (!$contractorId || $contractorId < 1) {
    header('Location: index.php');
    exit;
}

// Load contractor details.
$contractorResult = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,contactNumber,email,serviceType,contractorStatus'
        . '&contractorId=eq.' . $contractorId
);

if (
    !$contractorResult['success'] ||
    empty($contractorResult['data'])
) {
    http_response_code(404);
    exit('Contractor not found or unable to load contractor details.');
}

$contractor = $contractorResult['data'][0];

// Process confirmed deletion.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $error = 'Invalid form submission. Please refresh the page and try again.';
    } elseif (($_POST['confirmDelete'] ?? '') !== 'yes') {
        $error = 'Please confirm that you want to delete this contractor.';
    } else {

        // Delete contractor.
        // Database foreign keys will remove category links
        // and set maintenance task contractorId values to NULL.
        $deleteResult = supabaseRequest(
            'DELETE',
            'contractor',
            null,
            '?contractorId=eq.' . $contractorId
        );

        if ($deleteResult['success']) {
            header('Location: index.php?success=deleted');
            exit;
        }

        $error = 'Unable to delete this contractor. Please try again.';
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

    <title>Delete Contractor | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=6"
    >

    <style>
        .delete-panel {
            width: 100%;
            max-width: 700px;
            margin: 0 auto;
        }

        .delete-warning {
            padding: 16px;
            margin-bottom: 24px;
            border: 1px solid #e8caca;
            border-radius: 10px;
            background: #fff5f5;
            color: #842727;
        }

        .contractor-details {
            margin: 20px 0;
            padding: 18px;
            border: 1px solid var(--border, #d9e2d9);
            border-radius: 10px;
        }

        .contractor-details p {
            margin: 8px 0;
            overflow-wrap: anywhere;
        }

        .delete-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            margin-top: 24px;
        }

        .btn-danger {
            display: inline-block;
            padding: 10px 18px;
            border: none;
            border-radius: 8px;
            background: #b83232;
            color: #ffffff;
            font: inherit;
            cursor: pointer;
        }

        .btn-danger:hover {
            background: #922626;
        }

        .delete-error {
            padding: 12px 16px;
            margin-bottom: 20px;
            border-radius: 8px;
            background: #fff0f0;
            color: #9b2424;
        }

        @media (max-width: 600px) {
            .delete-actions {
                flex-direction: column;
                align-items: stretch;
            }

            .delete-actions a,
            .delete-actions button {
                text-align: center;
                box-sizing: border-box;
                width: 100%;
            }
        }
    </style>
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
            <a href="../dashboard.php" class="nav-link">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">
    <!-- Centred Profile-Style Box -->
    <section class="profile-card delete-panel">
 
    <div class="profile-heading">
        <h1>Delete Contractor</h1>
    </div>
        <?php if ($error !== ''): ?>
            <div class="delete-error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <div class="delete-warning">
            <strong>Warning:</strong>
            This action cannot be undone. The contractor's category
            assignments will be removed. Existing maintenance tasks
            will remain, but their contractor assignment will be cleared.
        </div>

        <h2>Contractor Details</h2>

        <div class="contractor-details">

            <p>
                <strong>Name:</strong>
                <?= escapeHtml($contractor['contractorName'] ?? '') ?>
            </p>

            <p>
                <strong>Contact Number:</strong>
                <?= escapeHtml($contractor['contactNumber'] ?? '') ?>
            </p>

            <p>
                <strong>Email:</strong>
                <?= escapeHtml($contractor['email'] ?? '—') ?>
            </p>

            <p>
                <strong>Speciality:</strong>
                <?= escapeHtml($contractor['serviceType'] ?? '') ?>
            </p>

            <p>
                <strong>Status:</strong>
                <?= escapeHtml($contractor['contractorStatus'] ?? '') ?>
            </p>

        </div>

        <form method="POST" action="delete.php?id=<?= (int) $contractorId ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="contractorId"
                value="<?= (int) $contractorId ?>"
            >

            <label>
                <input
                    type="checkbox"
                    name="confirmDelete"
                    value="yes"
                    required
                >
                I confirm that I want to delete this contractor.
            </label>

            <div class="delete-actions">

                <button type="submit" class="btn-danger">
                    Confirm Delete
                </button>

                <a href="index.php" class="btn-secondary">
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