<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalRectificationScopeResolver;
use Prisma\Sif\Service\LateDiscountFiscalHttpPolicy;
use Prisma\Sif\Service\LateDiscountFiscalRuntime;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'], 405);
    return;
}
try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true) || getenv('SIF_UC090_FISCAL_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 fiscal bridge disabled.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 32769);
    if (!is_string($raw) || strlen($raw) > 32768) throw SifException::validation('UC090 fiscal request too large.');
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
        (string)($internal['key_id'] ?? ''), (string)($internal['secret'] ?? ''),
        (int)($internal['max_clock_skew_seconds'] ?? 300)))
        ->authenticate($_SERVER, $raw, 'POST', '/api/late-discount/fiscal.php');
    try { $input = LateDiscountFiscalHttpPolicy::parse($raw); }
    catch (InvalidArgumentException|JsonException) { throw SifException::validation('UC090 fiscal command malformed.'); }
    if (in_array($input['action'], ['settlement-preview','open-choice'], true)
        && getenv('SIF_UC090_CHOICE_OPEN_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 post-fiscal reconciliation/opening is disabled.');
    }
    // Canonical fiscal ACL and case-specific UC090 ACL are both mandatory.
    (new InternalRectificationScopeResolver((array)($config['rectification']['write_roles'] ?? [])))
        ->resolve($actor);
    $roles = array_values(array_unique(array_filter(array_map('trim',
        explode(',', (string)(getenv('SIF_UC090_APPROVAL_ROLES') ?: ''))))));
    if ($roles === []) throw SifException::unavailable('UC090 case role policy missing.');
    $schema = $db->prepare('SELECT DATABASE()');
    if (!$schema instanceof PDOStatement || !$schema->execute() || $schema->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 fiscal bridge requires the isolated SIF DEV database.');
    }
    $workflow = LateDiscountFiscalRuntime::make($db, $config, $actor, $roles, $input);
    if (in_array($input['action'], ['settlement-preview','open-choice'], true)) {
        $choices = new \Prisma\Sif\Service\LateDiscountPostFiscalChoiceApplication($db,
            new \Prisma\Sif\Service\LateDiscountPostFiscalReconciliation($db, $workflow));
        $result = $input['action'] === 'settlement-preview'
            ? $choices->preview($input['approval_id'], $input['invoice_uuid'])
            : $choices->open($input['approval_id'], $input['invoice_uuid'],
                $input['expected_reconciliation_fingerprint']);
        JsonResponse::send(['ok'=>true,'result'=>$result]);
        return;
    }
    $result = match ($input['action']) {
        'preview' => $workflow->preview($actor, $input['approval_id'], $input['invoice_uuid']),
        'confirm' => $workflow->confirm($actor, $input['approval_id'], $input['invoice_uuid'],
            $input['expected_fingerprint'], $input['expected_binding_fingerprint']),
        'status' => $workflow->status($input['approval_id'], $input['invoice_uuid']),
    };
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (SifException $error) {
    JsonResponse::fromThrowable($error);
} catch (DomainException|InvalidArgumentException|JsonException) {
    JsonResponse::send(['ok'=>false,'status'=>'FISCAL_REVIEW_REQUIRED'], 409);
} catch (Throwable) {
    // No raw SQL, private evidence or false failure-of-commit assertion.
    JsonResponse::send(['ok'=>false,'status'=>'FISCAL_STATUS_RECONCILIATION_REQUIRED'], 503);
}
