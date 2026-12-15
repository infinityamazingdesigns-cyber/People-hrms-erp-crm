<?php
/**
 * JSON API for the web front end (`api/v1/*.php`). One pattern for every endpoint:
 *
 *   require __DIR__ . '/../../lib/bootstrap.php'; require_once WN_ROOT . '/lib/api.php';
 *   api_start('GET');                                  // or 'GET,POST'; JSON headers, method check
 *   $u = module_require('<key>', true);                // the module's own gate — the same as its classic page
 *   $in = api_input();                                 // POST only: JSON body, X-CSRF header checked
 *   api_out([...]);                                    // or api_fail('Message', 400)
 *
 * Rules:
 *  - Every endpoint passes the same gate as the classic page it mirrors; nothing in the API widens access.
 *  - Writes are POST with the session's CSRF token in the X-CSRF header; an access preview is refused by va_guard().
 *  - Responses are no-store; errors are {ok:false, error}; messages never echo ID numbers, bank details or amounts.
 */
declare(strict_types=1);

const API_MAX_BODY = 200000;

/** Pure: is this method allowed by the list ("GET,POST")? */
function api_method_ok(string $method, string $allowed): bool {
    return in_array(strtoupper($method), array_map('trim', explode(',', strtoupper($allowed))), true);
}

function api_start(string $allowed = 'GET'): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    if (!api_method_ok((string)($_SERVER['REQUEST_METHOD'] ?? ''), $allowed)) api_fail('Method not allowed', 405);
}

function api_out(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_fail(string $msg, int $code = 400): never { api_out(['ok' => false, 'error' => $msg], $code); }

/** JSON body of a POST, after the CSRF header check. */
function api_input(): array {
    if (!hash_equals(csrf_token(), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) api_fail('Your session changed. Reload the page and try again.', 403);
    $in = json_decode((string)file_get_contents('php://input', false, null, 0, API_MAX_BODY), true);
    if (!is_array($in)) api_fail('Bad request');
    return $in;
}
