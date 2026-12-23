<?php
// Staff reply page: read a customer's chat and answer it. The reply appears in the customer's chat.
declare(strict_types=1);
require __DIR__ . '/lib.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();
$c = cfg();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

if (strpos((string)$c['secret'], 'PASTE_') === 0 || strpos((string)$c['agent_password'], 'CHANGE_') === 0) {
    http_response_code(500);
    echo 'Set the secret and the staff password in config.php first.';
    exit;
}

if (($_GET['logout'] ?? '') === '1') {
    $_SESSION = [];
    session_destroy();
    header('Location: agent.php');
    exit;
}

$error = '';
$notice = '';
$method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = (string)($_POST['action'] ?? '');

if ($method === 'POST' && $action === 'login') {
    if (hash_equals((string)$c['agent_password'], (string)($_POST['password'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['ok'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        $to = 'agent.php';
        if (isset($_GET['c']) && valid_id((string)$_GET['c'])) { $to .= '?c=' . rawurlencode((string)$_GET['c']); }
        header('Location: ' . $to);
        exit;
    }
    sleep(2);
    $error = 'Wrong password.';
}

function page_start(string $title): void {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . h($title) . '</title><style>
      body{font-family:"Segoe UI",system-ui,Arial,sans-serif;background:#F5F6FA;color:#161B33;margin:0;padding:16px}
      .box{max-width:720px;margin:0 auto;background:#fff;border:1px solid #D9DCE8;border-radius:14px;overflow:hidden}
      header{background:#1F2A6B;color:#fff;padding:16px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px}
      header h1{margin:0;font-size:1.1rem} header a{color:#C9CEEA;font-size:.9rem}
      .body{padding:18px 20px} .msg{padding:10px 14px;border-radius:12px;margin:8px 0;max-width:85%;overflow-wrap:anywhere}
      .customer{background:#1F2A6B;color:#fff;margin-left:auto} .assistant{background:#fff;border:1px solid #D9DCE8}
      .agent{background:#E9F7EF;border:1px solid #A9D8BC;color:#14532D} .who{display:block;font-size:.75rem;opacity:.8;margin-bottom:2px}
      input[type=text],input[type=password],textarea{width:100%;box-sizing:border-box;font:inherit;padding:10px 12px;border:1px solid #D9DCE8;border-radius:10px}
      button{background:#1F2A6B;color:#fff;border:0;border-radius:10px;padding:10px 18px;font:inherit;font-weight:600;cursor:pointer;margin-top:10px}
      .err{background:#FDECEC;color:#8A1C1C;border:1px solid #F0BCBC;padding:10px 14px;border-radius:10px;margin-bottom:12px}
      .ok{background:#E9F7EF;color:#14532D;border:1px solid #A9D8BC;padding:10px 14px;border-radius:10px;margin-bottom:12px}
      .small{font-size:.82rem;color:#5B6280}
    </style></head><body><div class="box">';
}
function page_end(): void { echo '</div></body></html>'; }

if (empty($_SESSION['ok'])) {
    page_start('Staff login');
    echo '<header><h1>Support team login</h1></header><div class="body">';
    if ($error !== '') { echo '<div class="err">' . h($error) . '</div>'; }
    echo '<form method="post"><input type="hidden" name="action" value="login">
          <label>Password<br><input type="password" name="password" autofocus autocomplete="current-password"></label>
          <button type="submit">Log in</button></form></div>';
    page_end();
    exit;
}

$cid = (string)($_GET['c'] ?? '');
if ($method === 'POST' && $action === 'reply') {
    $cid = (string)($_POST['c'] ?? '');
    $csrf = (string)($_POST['csrf'] ?? '');
    $biz  = (string)($_POST['business_id'] ?? '');
    $ref  = (string)($_POST['reference'] ?? '');
    $msg  = trim((string)($_POST['message'] ?? ''));
    if (!hash_equals((string)$_SESSION['csrf'], $csrf)) {
        $error = 'The page expired. Reload it and try again.';
    } elseif (!valid_id($cid)) {
        $error = 'That conversation ID does not look right.';
    } elseif ($msg === '') {
        $error = 'Type a reply first.';
    } else {
        $res = n8n_post('agent-reply', ['conversation_id' => $cid, 'business_id' => $biz, 'message' => $msg, 'reference' => $ref], $code);
        if ($res !== null && $code === 200 && ($res['ok'] ?? false) === true) {
            header('Location: agent.php?c=' . rawurlencode($cid) . '&sent=1');
            exit;
        }
        $error = 'The reply could not be sent. Check that n8n is running and try again.';
    }
}
if ($cid !== '' && !valid_id($cid)) { $error = 'That conversation ID does not look right.'; $cid = ''; }
if (($_GET['sent'] ?? '') === '1') { $notice = 'Reply sent. The customer will see it within a few seconds.'; }

page_start('Support replies');
echo '<header><h1>Support replies</h1><a href="agent.php?logout=1">Log out</a></header><div class="body">';
if ($error !== '') { echo '<div class="err">' . h($error) . '</div>'; }
if ($notice !== '') { echo '<div class="ok">' . h($notice) . '</div>'; }

if ($cid === '') {
    echo '<form method="get"><label>Conversation ID (from the Telegram alert)<br><input type="text" name="c" placeholder="c_abc123..." autofocus></label>
          <button type="submit">Open chat</button></form>';
} else {
    $data = n8n_post('reply-poll', ['conversation_id' => $cid, 'since' => '', 'mode' => 'all'], $code);
    if ($data === null || $code >= 400 || ($data['ok'] ?? false) !== true) {
        echo '<div class="err">Could not load this chat. Check that n8n is running.</div>';
    } else {
        $messages = is_array($data['messages'] ?? null) ? $data['messages'] : [];
        $biz = '';
        $ref = '';
        if (count($messages) === 0) { echo '<p class="small">No messages found for this conversation ID.</p>'; }
        foreach ($messages as $m) {
            if (!is_array($m)) { continue; }
            $role = (string)($m['role'] ?? '');
            $label = $role === 'customer' ? 'Customer' : ($role === 'agent' ? 'Support team' : 'Assistant');
            $cls = in_array($role, ['customer', 'agent'], true) ? $role : 'assistant';
            if (!empty($m['business_id'])) { $biz = (string)$m['business_id']; }
            if (!empty($m['reference']))   { $ref = (string)$m['reference']; }
            echo '<div class="msg ' . $cls . '"><span class="who">' . h($label) . '</span>' . nl2br(h((string)($m['message'] ?? ''))) . '</div>';
        }
        if ($biz !== '') {
            echo '<form method="post"><input type="hidden" name="action" value="reply">
                  <input type="hidden" name="csrf" value="' . h((string)$_SESSION['csrf']) . '">
                  <input type="hidden" name="c" value="' . h($cid) . '">
                  <input type="hidden" name="business_id" value="' . h($biz) . '">
                  <input type="hidden" name="reference" value="' . h($ref) . '">
                  <label>Your reply to the customer<br><textarea name="message" rows="4" maxlength="1000"></textarea></label>
                  <button type="submit">Send reply</button>
                  <p class="small">The customer sees this as a message from the support team.</p></form>';
        }
        echo '<p class="small"><a href="agent.php?c=' . h(rawurlencode($cid)) . '">Refresh this chat</a></p>';
    }
}
echo '</div>';
page_end();
