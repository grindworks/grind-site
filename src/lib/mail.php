<?php

/**
 * Send emails via SMTP or PHP mail.
 */
if (!defined('GRINDS_APP')) exit;

class SimpleMailer
{
    private string $host;
    private int $port;
    private string $user;
    private string $pass;
    private string $from;
    private string $encryption;
    private bool $allowSelfSigned;

    /** Initialize SMTP settings. */
    public function __construct(array $config = [])
    {
        $this->host = (string)($config['smtp_host'] ?? get_option('smtp_host', ''));
        $this->port = (int)($config['smtp_port'] ?? get_option('smtp_port', 587));
        $this->user = (string)($config['smtp_user'] ?? get_option('smtp_user', ''));

        // Handle password
        if (isset($config['smtp_pass'])) {
            $this->pass = $config['smtp_pass'];
        } else {
            $this->pass = grinds_decrypt(get_option('smtp_pass'));
        }

        $this->from = (string)($config['smtp_from'] ?? get_option('smtp_from', ''));
        $this->encryption = (string)($config['smtp_encryption'] ?? get_option('smtp_encryption', 'tls'));
        $this->allowSelfSigned = isset($config['smtp_allow_self_signed']) ? (bool)$config['smtp_allow_self_signed'] : (bool)get_option('smtp_allow_self_signed', false);
    }

    /** Whether a public form is sending to an address that the visitor typed, such as an auto-reply. */
    private static function isVisitorAddress(string $to): bool
    {
        // The admin area defines GRINDS_ENABLE_MIGRATIONS and sends only to its own users
        if (PHP_SAPI === 'cli' || defined('GRINDS_ENABLE_MIGRATIONS') || !empty($_SESSION['admin_logged_in'])) {
            return false;
        }
        $own = array_map(
            static fn($key) => strtolower(trim((string)get_option($key, ''))),
            ['contact_recipient_email', 'smtp_admin_email']
        );
        return !in_array(strtolower(trim($to)), $own, true);
    }

    /** Count a mail to a visitor, and refuse it over the limit per client or for the whole site. */
    private static function allowVisitorMail(): bool
    {
        $limits = ['window' => 3600, 'per_client' => 5, 'per_site' => 30];
        $limits = (array)apply_filters('grinds_visitor_mail_limits', $limits) + $limits;

        $dir = ROOT_PATH . '/data/tmp';
        if (!grinds_secure_dir($dir)) return false;
        $fp = @fopen($dir . '/visitor_mail.json', 'c+');
        if (!$fp) return false;
        if (!flock($fp, LOCK_EX)) {
            fclose($fp);
            return false;
        }

        $now = time();
        $client = hash_hmac('sha256', get_client_ip(), defined('APP_KEY') ? APP_KEY : ROOT_PATH);
        $sent = json_decode((string)stream_get_contents($fp), true);
        $sent = array_values(array_filter(
            is_array($sent) ? $sent : [],
            static fn($row) => is_array($row) && count($row) === 2 && $now - (int)$row[0] < (int)$limits['window']
        ));
        $fromClient = count(array_filter($sent, static fn($row) => $row[1] === $client));

        $allowed = count($sent) < (int)$limits['per_site'] && $fromClient < (int)$limits['per_client'];
        if ($allowed) {
            $sent[] = [$now, $client];
            $json = (string)json_encode($sent);
            // Mail that cannot be counted is not sent
            $allowed = rewind($fp) && ftruncate($fp, 0) && fwrite($fp, $json) === strlen($json) && fflush($fp);
        }
        flock($fp, LOCK_UN);
        fclose($fp);
        return $allowed;
    }

    /** Send email. */
    public function send(string $to, string $subject, string $body, string $replyTo = '')
    {
        $cleanFrom = str_replace(["\r", "\n"], '', $this->from);
        $cleanTo = str_replace(["\r", "\n"], '', $to);
        $cleanSubject = str_replace(["\r", "\n"], '', $subject);
        $cleanReplyTo = str_replace(["\r", "\n"], '', $replyTo);

        if (self::isVisitorAddress($cleanTo) && !self::allowVisitorMail()) {
            throw new Exception('Too many emails to visitors. This one was not sent.');
        }

        // Fallback to PHP mail
        if (empty($this->host)) {
            $headers = "";
            if (!empty($cleanFrom)) {
                $headers = "From: " . $cleanFrom . "\r\n";
            }
            if (!empty($cleanReplyTo)) {
                $headers .= "Reply-To: {$cleanReplyTo}\r\n";
            }
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $headers .= "X-Mailer: GrindsCMS\r\n";

            // Encode subject
            $encodedSubject = mb_encode_mimeheader($cleanSubject, 'UTF-8', 'B', "\r\n");

            $params = null;
            if (!empty($cleanFrom)) {
                $envelopeFrom = $cleanFrom;
                if (preg_match('/<([^>]+)>/', $cleanFrom, $matches)) {
                    $envelopeFrom = trim($matches[1]);
                }
                if (filter_var($envelopeFrom, FILTER_VALIDATE_EMAIL)) {
                    $params = "-f" . escapeshellarg($envelopeFrom);
                }
            }

            return mail($cleanTo, $encodedSubject, $body, $headers, $params);
        }

        // Connect to server
        $context = stream_context_create([
            'ssl' => [
                // Allow self-signed certificates based on system option
                'verify_peer' => !$this->allowSelfSigned,
                'verify_peer_name' => !$this->allowSelfSigned,
                'allow_self_signed' => $this->allowSelfSigned,
            ]
        ]);

        // "ssl" is implicit TLS (usually port 465): encrypt from the first byte.
        // "tls" connects in plain text and upgrades with STARTTLS below.
        $scheme = 'tcp';
        if ($this->encryption === 'ssl') {
            $scheme = 'ssl';
            stream_context_set_option($context, 'ssl', 'crypto_method', STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
        }

        $socket = @stream_socket_client("{$scheme}://{$this->host}:{$this->port}", $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $context);

        if (!$socket) throw new Exception("Connection failed: $errstr ($errno)");
        stream_set_timeout($socket, 5);

        $this->read($socket, "220");
        $hostFallback = function_exists('gethostname') && gethostname() ? gethostname() : 'localhost';
        $ehloHost = explode(':', $_SERVER['HTTP_HOST'] ?? $hostFallback)[0];
        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $ehloHost);
        $this->write($socket, "EHLO " . $ehloHost);
        $this->read($socket, "250");

        // Start TLS
        if ($this->encryption === 'tls') {
            $this->write($socket, "STARTTLS");
            $this->read($socket, "220");
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if (!stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
                throw new Exception("SMTP Error: Failed to establish secure TLS connection.");
            }
            $this->write($socket, "EHLO " . $ehloHost);
            $this->read($socket, "250");
        }

        // Authenticate
        if (!empty($this->user) && !empty($this->pass)) {
            $this->write($socket, "AUTH LOGIN");
            $this->read($socket, "334");
            $this->write($socket, base64_encode($this->user));
            $this->read($socket, "334");
            $this->write($socket, base64_encode($this->pass));
            $this->read($socket, "235");
        }

        // Send commands
        // Extract pure email address if "Name <email>" format is used
        $mailFromAddress = $cleanFrom;
        if (preg_match('/<([^>]+)>/', $cleanFrom, $matches)) {
            $mailFromAddress = trim($matches[1]);
        }

        $this->write($socket, "MAIL FROM: <{$mailFromAddress}>");
        $this->read($socket, "250");
        $this->write($socket, "RCPT TO: <$cleanTo>");
        $this->read($socket, "250");
        $this->write($socket, "DATA");
        $this->read($socket, "354");

        // Encode subject
        $encodedSubject = mb_encode_mimeheader($cleanSubject, 'UTF-8', 'B', "\r\n");

        $headers = "From: {$cleanFrom}\r\n";
        if (!empty($cleanReplyTo)) {
            $headers .= "Reply-To: {$cleanReplyTo}\r\n";
        }
        $headers .= "To: <$cleanTo>\r\n";
        $headers .= "Subject: " . $encodedSubject . "\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $headers .= "Content-Transfer-Encoding: 8bit\r\n";
        $headers .= "Date: " . date("r") . "\r\n";
        $headers .= "X-Mailer: GrindsCMS\r\n";

        $body = preg_replace('/(?<!\r)\n/', "\r\n", $body);
        $body = str_replace("\r\r\n", "\r\n", $body);
        $body = preg_replace('/^\./m', '..', $body);

        fwrite($socket, $headers . "\r\n" . $body . "\r\n.\r\n");
        $this->read($socket, "250");

        $this->write($socket, "QUIT");
        $this->read($socket, "221");
        fclose($socket);

        return true;
    }

    /** Write command. */
    private function write(mixed $socket, string $cmd)
    {
        fwrite($socket, $cmd . "\r\n");
    }

    /** Read response. */
    private function read(mixed $socket, string $expect)
    {
        $response = "";
        $startTime = time();

        while (!feof($socket)) {
            if (time() - $startTime > 5) {
                throw new Exception("SMTP Error: Read timeout waiting for {$expect}");
            }

            // RFC 5321 specifies maximum reply line length of 512 octets including CRLF
            $str = fgets($socket, 515);
            if ($str === false) {
                break;
            }
            $response .= $str;
            if (strlen($str) >= 4 && substr($str, 3, 1) === ' ') {
                break;
            }
        }

        $meta = stream_get_meta_data($socket);
        if ($meta['timed_out']) {
            throw new Exception("SMTP Error: Connection timed out while reading response.");
        }

        if (!str_starts_with($response, $expect)) {
            throw new Exception("SMTP Error: Expected {$expect}, got {$response}");
        }
        return $response;
    }
}
