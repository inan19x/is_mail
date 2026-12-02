
<?php
require_once 'config.php';
require_once 'mail.php';

$error = '';
$success = '';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function check_csrf() {
    return isset($_POST['csrf_token']) &&
        hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

// ==========================================
// LOGIN
// ==========================================

if (isset($_POST['login'])) {
    if (!check_csrf()) {
        $error = "Invalid request.";
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

	if (
	    filter_var($username, FILTER_VALIDATE_EMAIL) &&
            $password !== ''
        ) {
            $socket = pop3_connect($username, $password);

            if ($socket) {
                pop3_disconnect($socket);

                session_regenerate_id(true);

                $_SESSION['username'] = $username;
                $_SESSION['password'] = $password;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                redirect('index.php');
            } else {
                $error = "Invalid username or password.";
            }
        } else {
            $error = "Please enter valid credentials.";
        }
    }
}

// ==========================================
// LOGOUT
// ==========================================

if (isset($_POST['logout'])) {
    if (check_csrf()) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
        redirect('index.php');
    }
}

// ==========================================
// AUTHENTICATED ACTIONS
// ==========================================

if (is_logged_in()) {
    $username = $_SESSION['username'];
    $password = $_SESSION['password'];

    // Send email
    if (isset($_POST['send_mail'])) {
        if (!check_csrf()) {
            $error = "Invalid request.";
        } else {
            $recipient = trim($_POST['recipient'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            $body = trim($_POST['body'] ?? '');

	    if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $error = "Invalid recipient username.";
            } elseif (
                $subject === '' ||
                strlen($subject) > 200 ||
                preg_match('/[\r\n]/', $subject)
            ) {
                $error = "Invalid subject.";
            } elseif ($body === '' || strlen($body) > 100000) {
                $error = "Message is empty or too large.";
            } else {
                $result = smtp_send(
                    $username,
                    $recipient,
                    $subject,
                    $body
                );

                if ($result === true) {
                    $success = "Email sent successfully.";
                } else {
                    $error = $result;
                }
            }
        }
    }

    // Retrieve inbox
    $inbox = pop3_inbox($username, $password);

    if ($inbox === false) {
        $inbox = [];
        $error = "Cannot connect to POP3 server.";
    }

    // Read message
    $message = false;
    $read = filter_input(INPUT_GET, 'read', FILTER_VALIDATE_INT);

    if ($read !== null && $read !== false && $read > 0) {
        $numbers = array_column($inbox, 'number');

        if (in_array($read, $numbers, true)) {
            $message = pop3_read($username, $password, $read);

            if ($message === false) {
                $error = "Unable to retrieve message.";
            }
        } else {
            $error = "Message not found.";
        }
    }

    $view = $_GET['view'] ?? 'inbox';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?php echo h(APP_NAME); ?></title>

    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php if (!is_logged_in()): ?>

    <!-- LOGIN PAGE -->

    <div class="login-container">

        <h2><?php echo h(APP_NAME); ?></h2>
        <p class="muted">Sign in to your mailbox.</p>

        <?php if ($error): ?>
            <div class="notice error"><?php echo h($error); ?></div>
        <?php endif; ?>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?php echo h($_SESSION['csrf_token']); ?>">

            <label>Username</label>
            <input type="text" name="username" required autofocus>

            <label>Password</label>
            <input type="password" name="password" required>

            <button type="submit" name="login" style="width:100%">
                Login
            </button>

        </form>

    </div>

<?php else: ?>

    <!-- MAIN APPLICATION -->

    <div class="app">

        <aside class="sidebar">

            <h2><?php echo h(APP_NAME); ?></h2>

            <a href="index.php"
               class="<?php echo $view === 'inbox' ? 'active' : ''; ?>">
                Inbox (<?php echo count($inbox); ?>)
            </a>

            <a href="index.php?view=compose"
               class="<?php echo $view === 'compose' ? 'active' : ''; ?>">
                Compose Email
            </a>

            <hr style="border:0;border-top:1px solid #eee;margin:20px 0">

            <p class="muted">
                Logged in as<br>
                <strong><?php echo h($username); ?></strong>
            </p>

            <form method="POST">
                <input type="hidden" name="csrf_token"
                       value="<?php echo h($_SESSION['csrf_token']); ?>">

                <button type="submit" name="logout"
                        style="background:#dc2626;width:100%">
                    Logout
                </button>
            </form>

        </aside>

        <main class="main">

            <div class="topbar">
                <h2>
                    <?php
                    echo isset($_GET['read'])
                        ? 'Read Email'
                        : ($view === 'compose' ? 'Compose Email' : 'Inbox');
                    ?>
                </h2>

                <span class="muted">
                    <?php echo h(SMTP_SERVER_NAME); ?>
                </span>
            </div>

            <?php if ($success): ?>
                <div class="notice"><?php echo h($success); ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="notice error"><?php echo h($error); ?></div>
            <?php endif; ?>


            <!-- INBOX -->

            <?php if ($view === 'inbox' && !isset($_GET['read'])): ?>

                <div class="panel">

                    <?php if (empty($inbox)): ?>

                        <p>Your inbox is empty.</p>

                    <?php else: ?>

                        <?php foreach ($inbox as $mail): ?>

                            <a class="mail-row"
                               href="index.php?read=<?php echo (int)$mail['number']; ?>">

                                <span>
                                    Message #<?php echo (int)$mail['number']; ?>
                                </span>

                                <span class="muted">
                                    <?php echo number_format($mail['size']); ?> bytes
                                </span>

                            </a>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>


            <!-- READ EMAIL -->

            <?php elseif (isset($_GET['read'])): ?>

                <div class="panel">

                    <p>
                        <a href="index.php">← Back to Inbox</a>
		    </p>

		    <?php if ($message !== false): ?>

    			<div class="message-content"><?php echo h($message); ?></div>

		    <?php else: ?>

                        <p>Message not available.</p>

                    <?php endif; ?>

                </div>


            <!-- COMPOSE EMAIL -->

            <?php elseif ($view === 'compose'): ?>

                <div class="panel">

                    <form method="POST">

                        <input type="hidden" name="csrf_token"
                               value="<?php echo h($_SESSION['csrf_token']); ?>">

                        <label>From</label>
                        <input type="text"
                               value="<?php echo h($username); ?>"
                               disabled>

                        <label>Recipient (username)</label>
                        <input type="text" name="recipient"
                               placeholder="recipient"
                               required>

                        <label>Subject</label>
                        <input type="text" name="subject"
                               placeholder="Email subject"
                               maxlength="200"
                               required>

                        <label>Message</label>
                        <textarea name="body"
                                  placeholder="Write your message..."
                                  maxlength="100000"
                                  required></textarea>

                        <button type="submit" name="send_mail">
                            Send Email
                        </button>

                    </form>

                    <p class="muted">
                        SMTP: <?php echo h(SMTP_HOST); ?>:<?php echo SMTP_PORT; ?>
                    </p>

                </div>

            <?php endif; ?>

        </main>

    </div>

<?php endif; ?>

</body>
</html>

