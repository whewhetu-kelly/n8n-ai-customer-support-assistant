<?php
// Chat proxy for the StyleHub assistant.
// The browser talks to this file. This file talks to n8n with a secret the browser never sees,
// and limits how many messages one visitor can send per minute.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$config = require __DIR__ . '/config.php';
define('N8N_URL', rtrim((string)$config['n8n_base'], '/') . '/support-chat');
define('N8N_SECRET', (string)$config['secret']);
define('SECRET_HEADER', (string)$config['secret_header']);
const MAX_BODY      = 4000;   // bytes accepted from the browser
const RATE_LIMIT    = 15;     // messages allowed per visitor
const RATE_WINDOW   = 60;     // per this many seconds
const TIMEOUT       = 70;     // seconds to wait for n8n

function respond(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['ok' => false, 'error_code' => 'METHOD_NOT_ALLOWED', 'error' => 'Use POST.']);
}
if (strpos(N8N_SECRET, 'PASTE_') === 0) {
    respond(500, ['ok' => false, 'error_code' => 'NOT_CONFIGURED', 'error' => 'The chat service is not configured yet.']);
}

$raw = file_get_contents('php://input', false, null, 0, MAX_BODY + 1);
if ($raw === false || $raw === '') {
    respond(400, ['ok' => false, 'error_code' => 'EMPTY_REQUEST', 'error' => 'Empty request.']);
}
if (strlen($raw) > MAX_BODY) {
    respond(413, ['ok' => false, 'error_code' => 'TOO_LARGE', 'error' => 'That message is too large.']);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    respond(400, ['ok' => false, 'error_code' => 'BAD_JSON', 'error' => 'Invalid request.']);
}

// Rate limit per visitor address, stored in a small temp file.
$ip   = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cs_rate_' . md5($ip) . '.json';
$now  = time();
$fh   = @fopen($file, 'c+');
if ($fh !== false && flock($fh, LOCK_EX)) {
    $prev = json_decode((string)stream_get_contents($fh), true);
    $hits = [];
    if (is_array($prev)) {
        foreach ($prev as $t) {
            if (is_int($t) && $t > $now - RATE_WINDOW) { $hits[] = $t; }
        }
    }
    if (count($hits) >= RATE_LIMIT) {
        flock($fh, LOCK_UN);
        fclose($fh);
        header('Retry-After: ' . RATE_WINDOW);
        respond(429, ['ok' => false, 'error_code' => 'RATE_LIMITED', 'error' => 'Too many messages. Please wait a minute and try again.']);
    }
    $hits[] = $now;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($hits));
    fflush($fh);
    flock($fh, LOCK_UN);
}
if ($fh !== false) { fclose($fh); }

// Pass on only the four fields n8n expects.
$payload = json_encode([
    'business_id'     => (string)($in['business_id'] ?? ''),
    'customer_id'     => (string)($in['customer_id'] ?? ''),
    'conversation_id' => (string)($in['conversation_id'] ?? ''),
    'message'         => (string)($in['message'] ?? ''),
]);

$ch = curl_init(N8N_URL);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', SECRET_HEADER . ': ' . N8N_SECRET],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT        => TIMEOUT,
]);
$body = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($body === false || $code === 0) {
    respond(502, ['ok' => false, 'error_code' => 'UPSTREAM_UNREACHABLE', 'error' => 'The support service is not reachable right now. Please try again.']);
}
if ($code === 401 || $code === 403) {
    respond(502, ['ok' => false, 'error_code' => 'UPSTREAM_REJECTED', 'error' => 'The support service rejected the request.']);
}
http_response_code($code);
echo $body;
