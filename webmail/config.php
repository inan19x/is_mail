
<?php
// ==========================================
// IS Mail - Configuration
// ==========================================

// Server settings
define('POP3_HOST', '127.0.0.1');
define('POP3_PORT', 110);

define('SMTP_HOST', '127.0.0.1');
define('SMTP_PORT', 25);

// Mail settings
define('MAILBOX_DIR', '/opt/is_mail/mailboxes');
define('USERS_FILE', '/opt/is_mail/users.txt');

// Application settings
define('APP_NAME', 'IS Mail');
define('APP_VERSION', '1.0');

// SMTP identification
define('SMTP_SERVER_NAME', gethostname());

// Socket timeout (seconds)
define('SOCKET_TIMEOUT', 10);


// ==========================================
// Session Configuration
// ==========================================

ini_set('session.use_only_cookies', 1);
ini_set('session.use_strict_mode', 1);

session_set_cookie_params(
    0,
    '/',
    '',
    !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    true
);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// ==========================================
// Helper Functions
// ==========================================

// HTML output protection
function h($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Connect to mail server
function mail_connect($host, $port) {
    $errno = 0;
    $errstr = '';

    $socket = fsockopen(
        $host,
        $port,
        $errno,
        $errstr,
        SOCKET_TIMEOUT
    );

    if (!$socket) {
        return false;
    }

    stream_set_timeout($socket, SOCKET_TIMEOUT);

    return $socket;
}

// Check login session
function is_logged_in() {
    return isset($_SESSION['username']);
}

// Redirect helper
function redirect($url) {
    header('Location: ' . $url);
    exit;
}

// Require login
function require_login() {
    if (!is_logged_in()) {
        redirect('index.php');
    }
}

?>
