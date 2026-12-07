<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    require_once dirname(__DIR__) . '/inc/CampusUC090PayerSession.php';
    $principal = CampusUC090PayerSession::principal(true);
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw new RuntimeException('UC090_REQUEST_TOO_LARGE', 422);
    }
    $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)
        || !in_array($payload['action'] ?? null, ['view','choose'], true)
        || !is_string($payload['case_id'] ?? null)
        || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $payload['case_id']) !== 1) {
        throw new RuntimeException('UC090_PAYER_COMMAND_INVALID', 422);
    }
    $allowed = $payload['action'] === 'view'
        ? ['action','case_id'] : ['action','case_id','choice','confirmed'];
    $keys = array_keys($payload);
    sort($keys, SORT_STRING);
    sort($allowed, SORT_STRING);
    if ($keys !== $allowed) {
        throw new RuntimeException('UC090_PAYER_COMMAND_UNEXPECTED_FIELD', 422);
    }
    $case = $payload['case_id'];
    $sessionKey = hash('sha256',
        $principal['origin'] . '|' . $principal['user_id'] . '|' . $case);
    $command = ['action'=>$payload['action'], 'case_id'=>$case];
    if ($payload['action'] === 'choose') {
        $saved = $_SESSION['uc090_payer_previews'][$sessionKey] ?? null;
        if (($payload['confirmed'] ?? null) !== true
            || !in_array($payload['choice'] ?? null, ['REFUND','CREDIT_BALANCE'], true)
            || !is_array($saved)
            || !is_int($saved['at'] ?? null)
            || $saved['at'] > time() || time() - $saved['at'] > 1800
            || !is_string($saved['request_id'] ?? null)
            || !is_string($saved['fingerprint'] ?? null)
            || ($saved['case_id'] ?? null) !== $case) {
            throw new RuntimeException('UC090_DISPLAYED_CHOICE_REQUIRED', 409);
        }
        $command += [
            'request_id'=>$saved['request_id'],
            'choice'=>$payload['choice'],
            'expected_fingerprint'=>$saved['fingerprint'],
            'terms_version'=>$saved['terms_version'],
        ];
    }

    require_once dirname(__DIR__) . '/inc/CampusUC090PayerClient.php';
    $result = (new CampusUC090PayerClient(
        (string)(getenv('SIF_UC090_PORTAL_KEY_ID') ?: ''),
        (string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET') ?: '')
    ))->call($principal, $command);
    $safe = CampusUC090PayerSession::safe($result, $case);
    if ($payload['action'] === 'view' && $safe['status'] === 'AWAITING_CHOICE') {
        $old = $_SESSION['uc090_payer_previews'][$sessionKey] ?? null;
        $reusable = is_array($old)
            && ($old['fingerprint'] ?? null) === $result['view_fingerprint']
            && ($old['terms_version'] ?? null) === $result['terms_version'];
        $request = $reusable ? $old['request_id'] : CampusUC090PayerSession::requestId();
        $previews = $_SESSION['uc090_payer_previews'] ?? [];
        if (!is_array($previews)) $previews = [];
        if (count($previews) >= 20 && !isset($previews[$sessionKey])) array_shift($previews);
        $previews[$sessionKey] = [
            'case_id'=>$case, 'at'=>time(), 'request_id'=>$request,
            'fingerprint'=>$result['view_fingerprint'],
            'terms_version'=>$result['terms_version'],
        ];
        $_SESSION['uc090_payer_previews'] = $previews;
    }
    // A lost ACK retains the original request ID for explicit recovery.
    echo json_encode(['ok'=>true,'result'=>$safe],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $code = (int)$error->getCode();
    http_response_code(in_array($code, [401,403,405,409,422,503], true) ? $code : 503);
    echo '{"ok":false,"status":"CHOICE_UNAVAILABLE_OR_ACK_UNKNOWN"}';
}
