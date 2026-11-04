<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); http_response_code(405); echo '{"ok":false,"status":"UNAVAILABLE"}'; return;
}
try {
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/UC090SecretaryFiscalAccess.php';
    UC090SecretaryFiscalAccess::assertEnabled();
    require dirname((dirname(__DIR__, 2) . '/ajax')) . '/inc/comprovarSessio.php';
    [$actor, $roles] = UC090SecretaryFiscalAccess::actor((bool)($configOk ?? false));
    UC090SecretaryFiscalAccess::assertCsrf($_POST['csrf'] ?? null);
    $action = $_POST['action'] ?? null;
    if (!in_array($action, ['preview','confirm','status','settlement-preview','open-choice'], true)) throw new RuntimeException('INVALID_ACTION', 422);
    if (in_array($action, ['settlement-preview','open-choice'], true)
        && getenv('SIF_UC090_CHOICE_OPEN_DEV_ENABLED') !== '1') {
        throw new RuntimeException('UC090_CHOICE_OPEN_DISABLED', 503);
    }
    $p = ['action'=>$action];
    foreach (['intake_request_id','invoice_uuid','classification_event_uuid'] as $key) {
        $v = $_POST[$key] ?? null;
        if (!is_string($v) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $v) !== 1) {
            throw new RuntimeException('INVALID_UUID', 422);
        }
        $p[$key] = $v;
    }
    $grant = $_POST['approval_id'] ?? null;
    $raw = $_POST['correction_json'] ?? null;
    if (!is_string($grant) || preg_match('/^[A-Za-z0-9._:-]{8,100}$/D', $grant) !== 1
        || !is_string($raw) || strlen($raw) > 24576) throw new RuntimeException('INVALID_CORRECTION', 422);
    $p['approval_id'] = $grant;
    $p['correction'] = json_decode($raw, true, 24, JSON_THROW_ON_ERROR);
    if (!is_array($p['correction']) || array_is_list($p['correction']) || $p['correction'] === []) {
        throw new RuntimeException('INVALID_CORRECTION_OBJECT', 422);
    }
    $source = $p; unset($source['action']);
    $sourceHash = hash('sha256', json_encode([$actor,$source], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    if ($action === 'confirm') {
        $saved = $_SESSION['uc090_fiscal_displayed_preview'] ?? null;
        if (($_POST['confirm_fiscal'] ?? null) !== '1' || !is_array($saved)
            || ($saved['source_hash'] ?? null) !== $sourceHash
            || !is_int($saved['at'] ?? null) || $saved['at'] > time() || time() - $saved['at'] > 1800) {
            throw new RuntimeException('DISPLAYED_PREVIEW_REQUIRED', 409);
        }
        $p['expected_fingerprint'] = $saved['fingerprint'];
        $p['expected_binding_fingerprint'] = $saved['binding_fingerprint'];
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/UC090SecretarySettlementPreview.php';
    if ($action === 'open-choice') {
        $p['expected_reconciliation_fingerprint'] = UC090SecretarySettlementPreview::proofForOpen(
            $_SESSION, $sourceHash, $_POST['open_choice'] ?? null, time()
        );
    }
    require_once dirname((dirname(__DIR__, 2) . '/ajax')) . '/SifInternalLateDiscountFiscalClient.php';
    $result = (new SifInternalLateDiscountFiscalClient(
        (string)(getenv('SIF_INTERNAL_API_KEY_ID') ?: ''),
        (string)(getenv('SIF_INTERNAL_API_SECRET') ?: '')
    ))->call($actor, $roles, $p);
    if (($result['financial_effect_authorized'] ?? null) !== false) throw new RuntimeException('INVALID_FINANCIAL_ACK', 503);
    if (in_array($action, ['settlement-preview','open-choice'], true)) {
        $safe = UC090SecretarySettlementPreview::safeResult($result, $grant, $p['invoice_uuid'], $action);
        if ($action === 'settlement-preview') {
            UC090SecretarySettlementPreview::remember($_SESSION, $sourceHash, $result, time());
        }
        echo json_encode(['ok'=>true,'result'=>$safe], JSON_THROW_ON_ERROR);
        return;
    }
    if ($action === 'preview') {
        if (($result['uc090_case_id'] ?? null) !== $grant || ($result['uuid_factura_rectificada'] ?? null) !== $p['invoice_uuid']
            || !is_int($result['approved_reduction_cents'] ?? null) || $result['approved_reduction_cents'] < 1) {
            throw new RuntimeException('INVALID_PREVIEW_BINDING', 503);
        }
        foreach (['fingerprint','uc090_binding_fingerprint'] as $key) {
            if (!is_string($result[$key] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $result[$key]) !== 1) {
                throw new RuntimeException('INVALID_PREVIEW_FINGERPRINT', 503);
            }
        }
        $_SESSION['uc090_fiscal_displayed_preview'] = ['source_hash'=>$sourceHash,'at'=>time(),
            'fingerprint'=>$result['fingerprint'],'binding_fingerprint'=>$result['uc090_binding_fingerprint']];
        $safe = ['status'=>'FISCAL_PREVIEW_PENDING_REVIEW',
            'approved_reduction_cents'=>$result['approved_reduction_cents'],
            'invoice_type'=>$result['classification']['invoice_type'],
            'mode'=>$result['classification']['rectification_mode'], 'financial_effect_authorized'=>false];
    } else {
        if (($result['case_id'] ?? null) !== $grant || ($result['invoice_uuid'] ?? null) !== $p['invoice_uuid']
            || !in_array($result['status'] ?? null, ['FISCAL_NOT_RECORDED','FISCAL_CORRECTION_RECORDED'], true)) {
            throw new RuntimeException('INVALID_FISCAL_ACK', 503);
        }
        $safe = ['status'=>$result['status'],'rectification_uuid'=>$result['rectification_uuid'] ?? null,
            'fiscal_effect_cents'=>$result['fiscal_effect_cents'] ?? null,
            'aeat_status'=>$result['aeat_status'] ?? null,'reused'=>$result['reused'] ?? false,
            'financial_effect_authorized'=>false];
    }
    echo json_encode(['ok'=>true,'result'=>$safe], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int)$error->getCode();
    http_response_code(in_array($code, [401,403,409,422,503], true) ? $code : 503);
    echo '{"ok":false,"status":"FISCAL_REVIEW_OR_STATUS_REQUIRED"}';
}
