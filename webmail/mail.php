<?php

// ==========================================
// POP3
// ==========================================

function pop3_connect($username, $password) {
    $socket = mail_connect(POP3_HOST, POP3_PORT);

    if (!$socket) {
        return false;
    }

    $response = fgets($socket, 1024);

    if ($response === false || strpos($response, '+OK') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, "USER $username\r\n");
    $response = fgets($socket, 1024);

    if ($response === false || strpos($response, '+OK') !== 0) {
        fclose($socket);
        return false;
    }

    fwrite($socket, "PASS $password\r\n");
    $response = fgets($socket, 1024);

    if ($response === false || strpos($response, '+OK') !== 0) {
        fclose($socket);
        return false;
    }

    return $socket;
}

function pop3_disconnect($socket) {
    if ($socket) {
        fwrite($socket, "QUIT\r\n");
        fclose($socket);
    }
}

function pop3_inbox($username, $password) {
    $socket = pop3_connect($username, $password);

    if (!$socket) {
        return false;
    }

    fwrite($socket, "LIST\r\n");

    $response = fgets($socket, 1024);
    $messages = [];

    if ($response && strpos($response, '+OK') === 0) {
        while (($line = fgets($socket, 1024)) !== false) {
            $line = trim($line);

            if ($line === '.') {
                break;
            }

            $parts = preg_split('/\s+/', $line);

            if (count($parts) >= 2) {
                $messages[] = [
                    'number' => (int)$parts[0],
                    'size' => (int)$parts[1]
                ];
            }
        }
    }

    pop3_disconnect($socket);

    return $messages;
}

function pop3_read($username, $password, $number) {
    $socket = pop3_connect($username, $password);

    if (!$socket) {
        return false;
    }

    fwrite($socket, "RETR $number\r\n");

    $response = fgets($socket, 1024);

    if (!$response || strpos($response, '+OK') !== 0) {
        pop3_disconnect($socket);
        return false;
    }

    $message = '';

    while (($line = fgets($socket, 8192)) !== false) {
        if (rtrim($line, "\r\n") === '.') {
            break;
        }

        if (strpos($line, '..') === 0) {
            $line = substr($line, 1);
        }

        $message .= $line;
    }

    pop3_disconnect($socket);

    return $message;
}


// ==========================================
// SMTP
// ==========================================

function smtp_response($socket) {
    $response = fgets($socket, 2048);

    return $response === false ? '' : trim($response);
}

function smtp_command($socket, $command) {
    fwrite($socket, $command . "\r\n");

    return smtp_response($socket);
}

function smtp_send($sender, $recipient, $subject, $body) {
    $socket = mail_connect(SMTP_HOST, SMTP_PORT);

    if (!$socket) {
        return "Cannot connect to SMTP server.";
    }

    $response = smtp_response($socket);

    if (strpos($response, '+OK') !== 0) {
        fclose($socket);
        return "Invalid SMTP greeting.";
    }

    $commands = [
    	"HELO localhost" => '250',
    	"MAIL FROM:<" . $sender . ">" => '250',
    	"RCPT TO:<" . $recipient . ">" => '250',
    	"DATA" => '354'
    ];

    foreach ($commands as $command => $expected) {
        $response = smtp_command($socket, $command);

        if (strpos($response, $expected) !== 0) {
            fclose($socket);
            return "SMTP error: " . $response;
        }
    }

    // Email headers
    $headers = [
        "From: $sender",
        "To: $recipient",
        "Subject: $subject",
        "Date: " . date('r'),
        "X-Sending-Server: " . SMTP_SERVER_NAME,
        "MIME-Version: 1.0",
        "Content-Type: text/plain; charset=UTF-8"
    ];

    $message = implode("\r\n", $headers);
    $message .= "\r\n\r\n";

    // Normalize line endings
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $body = str_replace("\n", "\r\n", $body);

    // SMTP dot-stuffing
    $body = preg_replace('/(^|\r\n)\./', '$1..', $body);

    fwrite($socket, $message . $body . "\r\n.\r\n");

    $response = smtp_response($socket);

    smtp_command($socket, "QUIT");
    fclose($socket);

    if (strpos($response, '+OK') === 0) {
        return true;
    }

    return "SMTP delivery failed: " . $response;
}

?>
