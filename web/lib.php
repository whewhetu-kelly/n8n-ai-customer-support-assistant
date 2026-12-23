<?php
declare(strict_types=1);

function cfg(): array {
    static $c = null;
    if ($c === null) { $c = require __DIR__ . '/config.php'; }
    return $c;
}

function json_out(int $code, array $data): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function valid_id(string $s): bool {
    return (bool)preg_match('/^[A-Za-z0-9_-]{8,64}$/', $s);
}

// Allow at most $limit calls per $window seconds for each visitor address.
function rate_ok(string $bucket, int $limit, int $window): bool {
    $ip   = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cs_rate_' . $bucket . '_' . md5($ip) . '.json';
    $now  = time();
    $fh   = @fopen($file, 'c+');
    if ($fh === false) { return true; }
    $allowed = true;
    if (flock($fh, LOCK_EX)) {
        $prev = json_decode((string)stream_get_contents($fh), true);
        $hits = [];
        if (is_array($prev)) {
            foreach ($prev as $t) {
                if (is_int($t) && $t > $now - $window) { $hits[] = $t; }
            }
        }
        if (count($hits) >= $limit) {
            $allowed = false;
        } else {
            $hits[] = $now;
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($hits));
            fflush($fh);
        }
        flock($fh, LOCK_UN);
    }
    fclose($fh);
    return $allowed;
}

// Call an n8n webhook with the shared secret. Returns the decoded reply, or null if it failed.
function n8n_post(string $path, array $payload, ?int &$code = null): ?array {
    $c  = cfg();
    $ch = curl_init(rtrim((string)$c['n8n_base'], '/') . '/' . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', $c['secret_header'] . ': ' . $c['secret']],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => (int)$c['timeout'],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false) { return null; }
    $data = json_decode((string)$body, true);
    return is_array($data) ? $data : null;
}
