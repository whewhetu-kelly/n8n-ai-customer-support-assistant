<?php
// The customer's chat page calls this to check for replies from a person on the support team.
declare(strict_types=1);
require __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(405, ['ok' => false, 'error' => 'Use POST.']);
}
$c = cfg();
if (strpos((string)$c['secret'], 'PASTE_') === 0) {
    json_out(500, ['ok' => false, 'error' => 'Not configured.']);
}
if (!rate_ok('poll', (int)$c['poll_limit'], 60)) {
    header('Retry-After: 60');
    json_out(429, ['ok' => false, 'error' => 'Too many requests.']);
}
$raw = file_get_contents('php://input', false, null, 0, 2001);
$in  = json_decode((string)$raw, true);
if (!is_array($in)) {
    json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
}
$cid   = (string)($in['conversation_id'] ?? '');
$since = (string)($in['since'] ?? '');
if (!valid_id($cid) || !preg_match('/^[0-9TZ:.+\-]{0,40}$/', $since)) {
    json_out(400, ['ok' => false, 'error' => 'Invalid request.']);
}

$data = n8n_post('reply-poll', ['conversation_id' => $cid, 'since' => $since, 'mode' => 'agent'], $code);
if ($data === null || $code >= 400 || ($data['ok'] ?? false) !== true) {
    json_out(502, ['ok' => false, 'error' => 'Unavailable.']);
}
$out = [];
foreach (($data['messages'] ?? []) as $m) {
    if (is_array($m) && ($m['role'] ?? '') === 'agent') {
        $out[] = ['timestamp' => (string)($m['timestamp'] ?? ''), 'message' => (string)($m['message'] ?? '')];
    }
}
json_out(200, ['ok' => true, 'messages' => $out]);
