<?php
declare(strict_types=1);

// UC-023 internal READ-ONLY scope preflight. Explicit cutover gate remains
// hard-503; setting a flag can NEVER open this endpoint implicitly.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok'=>false,'status'=>'UNAVAILABLE',
    'fiscal_confirmation'=>false,'payment_authorized'=>false,
    'mutation_performed'=>false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
return;

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\Uc023CommercialScopeReadModel;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'], 405);
    return;
}
try {
    $env = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
    if (!in_array($env, ['development','test','preproduction'], true)
        || getenv('SIF_UC023_FROZEN_SCOPE_READ_ENABLED') !== '1') {
        throw SifException::unavailable('UC023 commercial read path disabled');
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw SifException::validation('Invalid UC023 read request size');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''), (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/payments/uc023-frozen-scope.php');

    $roles = $actor['roles'] ?? null;
    $allowed = array_values(array_filter(array_map(
        static fn(string $v): string => strtoupper(trim($v)),
        explode(',', (string) (getenv('SIF_UC023_FROZEN_SCOPE_READ_ROLES') ?: ''))
    ), static fn(string $v): bool => $v !== ''));
    if (!is_array($roles) || !array_is_list($roles) || $allowed === []
        || array_intersect($allowed, $roles) === []) {
        throw SifException::forbidden('UC023 read requires an authorized fiscal payment role');
    }
    if (strtolower(trim(explode(';',(string) ($_SERVER['CONTENT_TYPE'] ?? ''),2)[0]))
        !== 'application/json') {
        throw SifException::validation('UC023 read requires JSON');
    }
    $input = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input) || !is_string($input['action'] ?? null)) {
        throw SifException::validation('UC023 read requires a typed action');
    }
    $reader = new Uc023CommercialScopeReadModel();
    if ($input['action'] === 'INSPECT_SCOPE'
        && array_keys($input) === ['action','uuid_operation','amount']
        && is_string($input['uuid_operation']) && is_string($input['amount'])) {
        $scope = $reader->inspect($db, $input['uuid_operation'], $input['amount']);
    } elseif ($input['action'] === 'RESOLVE_ENROLLMENT'
        && array_keys($input) === ['action','id_insc','idpag','amount']
        && is_int($input['id_insc']) && is_int($input['idpag'])
        && is_string($input['amount'])) {
        $scope = $reader->resolveEnrollment($db, $input['id_insc'], $input['idpag'],
            $input['amount']);
    } else {
        throw SifException::validation('Unsupported or incomplete UC023 scope observation');
    }
    JsonResponse::send(['ok'=>true,'scope'=>$scope,
        'mutation_performed'=>false,'can_register_payment'=>false,
        'can_issue_invoice'=>false], 200);
} catch (\Throwable $error) {
    JsonResponse::fromThrowable($error);
}
