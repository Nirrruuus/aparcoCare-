
<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin', 'resident']);

require_once __DIR__ . '/../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$username = $_SESSION['username'] ?? 'User';
$role = $_SESSION['role'] ?? '';

if ($userId <= 0 || !in_array($role, ['admin', 'resident'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function chatEscape($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function chatRedirect()
{
    header('Location: index.php');
    exit;
}

function chatCanEdit($createdAt)
{
    if (empty($createdAt)) {
        return false;
    }

    $createdTimestamp = strtotime($createdAt);

    if ($createdTimestamp === false) {
        return false;
    }

    $currentTimestamp = time();

    return $createdTimestamp <= $currentTimestamp
        && ($currentTimestamp - $createdTimestamp) <= 43200;
}

function chatGetMessages()
{
    $result = supabaseRequest(
        'GET',
        'chat_message',
        null,
        '?select=messageId,userId,messageText,createdAt,updatedAt,editedAt,isDeleted,deletedBy&isDeleted=eq.false&order=createdAt.asc&limit=200'
    );

    if (
        !isset($result['success']) ||
        $result['success'] !== true ||
        !isset($result['data']) ||
        !is_array($result['data'])
    ) {
        return [];
    }

    $messages = $result['data'];

    $usersResult = supabaseRequest(
        'GET',
        'app_user',
        null,
        '?select=userId,username,role'
    );

    $users = [];

    if (
        isset($usersResult['success']) &&
        $usersResult['success'] === true &&
        isset($usersResult['data']) &&
        is_array($usersResult['data'])
    ) {
        foreach ($usersResult['data'] as $user) {
            $users[(string) ($user['userId'] ?? '')] = [
                'username' => $user['username'] ?? 'Unknown user',
                'role' => $user['role'] ?? ''
            ];
        }
    }

    foreach ($messages as &$message) {
        $senderId = (string) ($message['userId'] ?? '');

        $message['senderName'] = $users[$senderId]['username'] ?? 'Former user';
        $message['senderRole'] = $users[$senderId]['role'] ?? '';
    }

    unset($message);

    return $messages;
}

/*
|--------------------------------------------------------------------------
| Automatic message refresh
|--------------------------------------------------------------------------
*/

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    echo json_encode(
        ['messages' => chatGetMessages()],
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| CSRF token
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['chat_csrf_token']) ||
    !is_string($_SESSION['chat_csrf_token'])
) {
    $_SESSION['chat_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['chat_csrf_token'];
$error = '';
$success = '';

/*
|--------------------------------------------------------------------------
| Handle message actions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['chat_csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $error = 'Your session token is invalid. Please refresh the page and try again.';

    } else {

        $action = $_POST['action'] ?? '';

        /*
        |------------------------------------------------------------------
        | Send message
        |------------------------------------------------------------------
        */

        if ($action === 'send') {

            $messageText = trim((string) ($_POST['messageText'] ?? ''));

            if ($messageText === '') {
                $error = 'Please enter a message.';

            } elseif (mb_strlen($messageText) > 2000) {
                $error = 'Messages cannot exceed 2000 characters.';

            } else {

                $result = supabaseRequest(
                    'POST',
                    'chat_message',
                    [
                        'userId' => $userId,
                        'messageText' => $messageText
                    ]
                );

                if (
                    isset($result['success']) &&
                    $result['success'] === true
                ) {
                    chatRedirect();
                }

                $error = 'Unable to send your message. Please try again.';
            }
        }

        /*
        |------------------------------------------------------------------
        | Edit own message (12-hour restriction)
        |------------------------------------------------------------------
        */

        elseif ($action === 'edit') {

            $messageId = filter_var(
                $_POST['messageId'] ?? null,
                FILTER_VALIDATE_INT
            );

            $messageText = trim((string) ($_POST['messageText'] ?? ''));

            if (!$messageId || $messageId <= 0) {
                $error = 'Invalid message.';

            } elseif ($messageText === '') {
                $error = 'The message cannot be empty.';

            } elseif (mb_strlen($messageText) > 2000) {
                $error = 'Messages cannot exceed 2000 characters.';

            } else {

                $messageResult = supabaseRequest(
                    'GET',
                    'chat_message',
                    null,
                    '?select=messageId,userId,createdAt,isDeleted&messageId=eq.' .
                    $messageId .
                    '&userId=eq.' . $userId .
                    '&isDeleted=eq.false&limit=1'
                );

                if (
                    !isset($messageResult['success']) ||
                    $messageResult['success'] !== true ||
                    empty($messageResult['data']) ||
                    !is_array($messageResult['data'])
                ) {
                    $error = 'Message not found or you do not have permission to edit it.';

                } else {

                    $originalMessage = $messageResult['data'][0];
                    $createdAt = $originalMessage['createdAt'] ?? '';

                    if (!chatCanEdit($createdAt)) {

                        $error = 'The 12-hour editing period has expired. You can no longer edit this message.';

                    } else {

                        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - 43200);

                        $result = supabaseRequest(
                            'PATCH',
                            'chat_message',
                            [
                                'messageText' => $messageText,
                                'updatedAt' => gmdate('c'),
                                'editedAt' => gmdate('c')
                            ],
                            '?messageId=eq.' . $messageId .
                            '&userId=eq.' . $userId .
                            '&isDeleted=eq.false' .
                            '&createdAt=gte.' . rawurlencode($cutoff)
                        );

                        if (
                            isset($result['success']) &&
                            $result['success'] === true
                        ) {
                            chatRedirect();
                        }

                        $error = 'Unable to edit your message. Please try again.';
                    }
                }
            }
        }

        /*
        |------------------------------------------------------------------
        | Admin deletes a message
        |------------------------------------------------------------------
        */

        elseif ($action === 'delete') {

            if ($role !== 'admin') {
                http_response_code(403);
                exit('Only admin users can delete messages.');
            }

            $messageId = filter_var(
                $_POST['messageId'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$messageId || $messageId <= 0) {
                $error = 'Invalid message.';

            } else {

                $result = supabaseRequest(
                    'PATCH',
                    'chat_message',
                    [
                        'isDeleted' => true,
                        'deletedBy' => $userId,
                        'updatedAt' => gmdate('c')
                    ],
                    '?messageId=eq.' . $messageId .
                    '&isDeleted=eq.false'
                );

                if (
                    isset($result['success']) &&
                    $result['success'] === true
                ) {
                    chatRedirect();
                }

                $error = 'Unable to delete this message. Please try again.';
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load chat data
|--------------------------------------------------------------------------
*/

$messages = chatGetMessages();

$homeUrl = $role === 'admin'
    ? '../admin/dashboard.php'
    : '../resident/dashboard.php';

$profileUrl = $role === 'admin'
    ? '../admin/profile.php'
    : '../resident/profile.php';

$logoutUrl = '../auth/logout.php';

$alertsUrl = '../admin/alerts/index.php';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Community Chat | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=2">
</head>

<body>

<!-- NAVIGATION -->

<header class="topbar">

    <div class="nav-container">

        <a href="<?= chatEscape($homeUrl) ?>" class="brand">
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

            <a href="<?= chatEscape($homeUrl) ?>" class="nav-link">
                Home
            </a>

            <a href="<?= chatEscape($profileUrl) ?>" class="nav-link">
                Profile
            </a>

            <a href="index.php" class="nav-link active">
                Chat
            </a>
            <a href="<?= chatEscape($logoutUrl) ?>" class="nav-link">
                Log Out, <?= chatEscape($username) ?>
            </a>

        </nav>

    </div>

</header>


<!-- MAIN CONTENT -->

<main class="page-container">
    <section class="community-chat-panel">

        <!-- CHAT HEADER -->

        <div class="community-chat-header">

            <div>

                <div class="community-chat-title-row">

                    <div class="community-chat-icon">
                        <span>💬</span>
                    </div>

                    <div>

                        <h2>Community Conversation</h2>

                        <p>
                            A place to connect with your community.
                        </p>

                    </div>

                </div>

            </div>

        </div>


        <!-- CHAT INFORMATION -->

        <div class="community-chat-info">

            <span>
                <strong><?= chatEscape(ucfirst($role)) ?></strong>
            </span>

            <span>
                Messages refresh automatically
            </span>

            <span>
                You can edit your own messages within 12 hours
            </span>

        </div>


        <!-- ERROR MESSAGE -->

        <?php if ($error !== ''): ?>

            <div class="community-chat-alert error" role="alert">
                <?= chatEscape($error) ?>
            </div>

        <?php endif; ?>


        <!-- MESSAGE DISPLAY -->

        <div
            class="community-chat-messages"
            id="chatMessages"
            aria-live="polite"
            aria-label="Community messages"
        >

            <?php if (empty($messages)): ?>

                <div class="community-chat-empty">

                    <div class="community-chat-empty-icon">
                        💬
                    </div>

                    <h3>No conversations yet</h3>

                    <p>
                        Be the first to send a message to your community!
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($messages as $message): ?>

                    <?php

                    $messageOwnerId = (int) ($message['userId'] ?? 0);

                    $isOwnMessage = $messageOwnerId === $userId;

                    $senderRole = $message['senderRole'] ?? '';

                    $createdAt = $message['createdAt'] ?? '';

                    $createdTimestamp = $createdAt
                        ? strtotime($createdAt)
                        : false;

                    $canEdit = $isOwnMessage && chatCanEdit($createdAt);

                    ?>

                    <article
                        class="community-chat-message <?= $isOwnMessage ? 'own-message' : '' ?>"
                        data-message-id="<?= (int) $message['messageId'] ?>"
                    >

                        <div class="community-chat-avatar">

                            <?= chatEscape(
                                strtoupper(
                                    substr(
                                        $message['senderName'] ?? 'U',
                                        0,
                                        1
                                    )
                                )
                            ) ?>

                        </div>


                        <div class="community-chat-bubble">

                            <div class="community-chat-message-header">

                                <div class="community-chat-sender-info">

                                    <strong>
                                        <?= chatEscape($message['senderName'] ?? 'Unknown user') ?>
                                    </strong>

                                    <span class="community-chat-role">
                                        <?= chatEscape(ucfirst($senderRole)) ?>
                                    </span>

                                </div>

                                <time>

                                    <?= $createdTimestamp
                                        ? date('d M Y, h:i A', $createdTimestamp)
                                        : 'Time unavailable' ?>

                                </time>

                            </div>


                            <div class="community-chat-text">
                                <?= chatEscape($message['messageText'] ?? '') ?>
                            </div>


                            <div class="community-chat-message-footer">

                                <div class="community-chat-message-meta">

                                    <?php if (!empty($message['editedAt'])): ?>

                                        <span class="community-chat-edited">
                                            Edited
                                        </span>

                                    <?php endif; ?>

                                    <?php if ($isOwnMessage && !$canEdit): ?>

                                        <span class="community-chat-expired">
                                            Editing period ended
                                        </span>

                                    <?php endif; ?>

                                </div>


                                <div class="community-chat-actions">

                                    <?php if ($canEdit): ?>

                                        <button
                                            type="button"
                                            class="community-chat-edit"
                                            data-edit-id="<?= (int) $message['messageId'] ?>"
                                            data-message="<?= chatEscape($message['messageText'] ?? '') ?>"
                                        >
                                            Edit
                                        </button>

                                    <?php endif; ?>


                                    <?php if ($role === 'admin'): ?>

                                        <form
                                            method="POST"
                                            class="community-chat-inline-form"
                                            onsubmit="return confirm('Remove this message from the chat?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= chatEscape($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="delete"
                                            >

                                            <input
                                                type="hidden"
                                                name="messageId"
                                                value="<?= (int) $message['messageId'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="community-chat-delete"
                                            >
                                                Delete
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>


        <!-- EDIT MESSAGE FORM -->

        <form
            method="POST"
            class="community-chat-editor"
            id="editForm"
            hidden
        >

            <div class="community-chat-editor-heading">

                <div>

                    <h3>Edit your message</h3>

                    <p>
                        You can edit this message within its 12-hour editing period.
                    </p>

                </div>

                <span class="community-chat-edit-badge">
                    Editing
                </span>

            </div>


            <input
                type="hidden"
                name="csrf_token"
                value="<?= chatEscape($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="edit"
            >

            <input
                type="hidden"
                name="messageId"
                id="editMessageId"
            >


            <textarea
                name="messageText"
                id="editMessageText"
                maxlength="2000"
                rows="3"
                required
                placeholder="Edit your message..."
            ></textarea>


            <div class="community-chat-editor-footer">

                <small>
                    Maximum 2000 characters
                </small>

                <div>
                    <button
                        type="button"
                        class="community-chat-cancel"
                        id="cancelEdit"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        class="community-chat-update"
                    >
                        Save Changes
                    </button>
                </div>

            </div>

        </form>


        <!-- SEND MESSAGE FORM -->

        <form
            method="POST"
            class="community-chat-compose"
            id="chatForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= chatEscape($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="send"
            >


            <div class="community-chat-compose-heading">

                <div class="community-chat-compose-avatar">
                    <?= chatEscape(strtoupper(substr($username, 0, 1))) ?>
                </div>

                <div>

                    <strong><?= chatEscape($username) ?></strong>

                    <span>Send a message to your community</span>

                </div>

            </div>


            <textarea
                id="messageText"
                name="messageText"
                maxlength="2000"
                rows="3"
                placeholder="Write something to your community..."
                required
            ></textarea>


            <div class="community-chat-compose-footer">

                <small>
                    Maximum 2000 characters
                </small>

                <button type="submit" class="community-chat-send">
                    Send Message
                    <span>➤</span>
                </button>

            </div>

        </form>

    </section>

</main>

<footer class="site-footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+. All rights reserved.
    </p>

</footer>


<script>

/*
|--------------------------------------------------------------------------
| Navigation
|--------------------------------------------------------------------------
*/

const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {

        const isOpen = navMenu.classList.toggle('is-open');

        menuToggle.setAttribute('aria-expanded', String(isOpen));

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


/*
|--------------------------------------------------------------------------
| Message editing
|--------------------------------------------------------------------------
*/

const chatMessages = document.getElementById('chatMessages');
const editForm = document.getElementById('editForm');
const editMessageId = document.getElementById('editMessageId');
const editMessageText = document.getElementById('editMessageText');
const chatForm = document.getElementById('chatForm');


function openEditForm(button) {

    if (!button || !editForm || !chatForm) {
        return;
    }

    editMessageId.value = button.dataset.editId;

    editMessageText.value = button.dataset.message || '';

    editForm.hidden = false;

    chatForm.hidden = true;

    editMessageText.focus();

    editForm.scrollIntoView({
        behavior: 'smooth',
        block: 'center'
    });

}


function attachEditButtons() {

    document.querySelectorAll('#chatMessages [data-edit-id]').forEach(function (button) {

        button.addEventListener('click', function () {

            openEditForm(button);

        });

    });

}

attachEditButtons();


document.getElementById('cancelEdit').addEventListener('click', function () {

    editForm.hidden = true;

    chatForm.hidden = false;

    editMessageId.value = '';

    editMessageText.value = '';

});


/*
|--------------------------------------------------------------------------
| Escape HTML
|--------------------------------------------------------------------------
*/

function escapeHTML(value) {

    return String(value ?? '').replace(/[&<>"']/g, function (character) {

        return {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[character];

    });

}


/*
|--------------------------------------------------------------------------
| Format message time
|--------------------------------------------------------------------------
*/

function formatChatTime(value) {

    if (!value) {
        return 'Time unavailable';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return 'Time unavailable';
    }

    return date.toLocaleString([], {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });

}


/*
|--------------------------------------------------------------------------
| Check editing period
|--------------------------------------------------------------------------
*/

function canEditMessage(createdAt) {

    if (!createdAt) {
        return false;
    }

    const createdTime = new Date(createdAt).getTime();

    const currentTime = Date.now();

    if (Number.isNaN(createdTime)) {
        return false;
    }

    const difference = currentTime - createdTime;

    return difference >= 0 && difference <= 12 * 60 * 60 * 1000;

}



function renderMessages(messages) {

    if (!Array.isArray(messages) || messages.length === 0) {

        chatMessages.innerHTML = `
            <div class="community-chat-empty">
                <div class="community-chat-empty-icon">💬</div>
                <h3>No conversations yet</h3>
                <p>Be the first to send a message to your community!</p>
            </div>
        `;

        return;

    }

    const currentUserId = <?= json_encode($userId) ?>;
    const currentRole = <?= json_encode($role) ?>;
    const token = <?= json_encode($csrfToken) ?>;

    chatMessages.innerHTML = messages.map(function (message) {

        const id = Number(message.messageId);
        const own = Number(message.userId) === currentUserId;
        const senderName = escapeHTML(message.senderName || 'Former user');
        const senderRole = escapeHTML(message.senderRole || '');
        const text = escapeHTML(message.messageText || '');

        const edited = message.editedAt
            ? '<span class="community-chat-edited">Edited</span>'
            : '';

        const canEdit = own && canEditMessage(message.createdAt);

        let actions = '';
        let expired = '';

        if (canEdit) {

            actions += `
                <button
                    type="button"
                    class="community-chat-edit"
                    data-edit-id="${id}"
                    data-message="${text}"
                >
                    Edit
                </button>
            `;

        } else if (own) {

            expired = `
                <span class="community-chat-expired">
                    Editing period ended
                </span>
            `;

        }

        if (currentRole === 'admin') {

            actions += `
                <form
                    method="POST"
                    class="community-chat-inline-form"
                    onsubmit="return confirm('Remove this message from the chat?');"
                >
                    <input type="hidden" name="csrf_token" value="${escapeHTML(token)}">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="messageId" value="${id}">

                    <button type="submit" class="community-chat-delete">
                        Delete
                    </button>
                </form>
            `;

        }

        const initial = escapeHTML(
            (message.senderName || 'U').charAt(0).toUpperCase()
        );

        return `
            <article class="community-chat-message ${own ? 'own-message' : ''}"
                data-message-id="${id}">

                <div class="community-chat-avatar">
                    ${initial}
                </div>

                <div class="community-chat-bubble">

                    <div class="community-chat-message-header">

                        <div class="community-chat-sender-info">
                            <strong>${senderName}</strong>

                            <span class="community-chat-role">
                                ${senderRole}
                            </span>
                        </div>

                        <time>
                            ${escapeHTML(formatChatTime(message.createdAt))}
                        </time>

                    </div>

                    <div class="community-chat-text">
                        ${text}
                    </div>

                    <div class="community-chat-message-footer">

                        <div class="community-chat-message-meta">
                            ${edited}
                            ${expired}
                        </div>

                        <div class="community-chat-actions">
                            ${actions}
                        </div>

                    </div>

                </div>

            </article>
        `;

    }).join('');

    attachEditButtons();

}

let lastSnapshot = '';

async function refreshChat() {

    try {

        const response = await fetch(
            'index.php?ajax=1&_=' + Date.now(),
            {
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json'
                }
            }
        );

        if (!response.ok) {
            return;
        }

        const result = await response.json();

        const snapshot = JSON.stringify(result.messages || []);

        if (snapshot !== lastSnapshot) {

            const nearBottom =
                chatMessages.scrollHeight -
                chatMessages.scrollTop -
                chatMessages.clientHeight < 100;

            renderMessages(result.messages || []);

            lastSnapshot = snapshot;

            if (nearBottom) {
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }

        }

    } catch (error) {
    }

}

chatMessages.scrollTop = chatMessages.scrollHeight;

lastSnapshot = JSON.stringify(
    <?= json_encode(
        $messages,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>
);

setInterval(refreshChat, 3000);

</script>
</body>
</html>