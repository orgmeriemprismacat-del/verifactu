<?php
declare(strict_types=1);

/**
 * Operator-only recovery of a COMMITTED UC029 credit settlement.
 *
 * This endpoint NEVER emits an invoice, applies another credit or creates
 * a Redsys order. It reconciles the exact original SIF command with WEB.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$reply = static function (array $body, int $code): void {
    http_response_code($code);
    echo json_encode($body, JSON_THROW_ON_ERROR);
};
$root = dirname(__DIR__, 3);
if (($_SERVER['HTTP_HOST'] ?? null) !== 'pay-dev.prisma.cat'
    || !in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on','1'], true)
    || ($_SERVER['REQUEST_METHOD'] ?? null) !== 'POST') {
    $reply(['ok'=>false,'code'=>'UC029_RECOVERY_DISABLED'], 503);
    return;
}
try {
    require_once $root . '/config/load-runtime-secrets.php';
    require_once $root . '/src/Service/Uc069DevHttpGate.php';
    if (!\Prisma\Sif\Service\Uc069DevHttpGate::permits(
        $_SERVER, (string)getenv('SIF_ENV'), (string)getenv('SIF_DB_DSN'),
        (string)getenv('SIF_UC069_DEV_HTTP_RELEASE_ENABLED')
    ) || getenv('SIF_UC029_REAL_CREDIT_DEV_ENABLED') !== '1') {
        throw new RuntimeException('UC029_RECOVERY_DISABLED', 503);
    }
    require_once $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException('UC029_RECOVERY_DISABLED', 503);
    }
    $length = $_SERVER['CONTENT_LENGTH'] ?? null;
    if (!is_string($length) || !ctype_digit($length)
        || (int)$length < 15 || (int)$length > 256) {
        throw new RuntimeException('UC029_INVALID_REQUEST', 400);
    }
    $body = file_get_contents('php://input', false, null, 0, 257);
    if (!is_string($body) || strlen($body) !== (int)$length) {
        throw new RuntimeException('UC029_INVALID_REQUEST', 400);
    }
    $api = (array)($config['internal_api'] ?? []);
    $actor = (new \Prisma\Sif\Service\InternalApiAuthenticator(
        $db, new \Prisma\Sif\Repository\InternalApiRequestRepository(),
        (string)($api['key_id'] ?? ''), (string)($api['secret'] ?? ''), 90
    ))->authenticate(
        $_SERVER, $body, 'POST', '/api/credits/reconcile-course-credit.php'
    );
    $actor = (new \Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver(
        (array)($config['invoice_before_payment']['write_roles'] ?? [])
    ))->resolve($actor);
    $allowed = array_values(array_filter(array_map(
        static fn(string $x):string => strtoupper(trim($x)),
        explode(',', (string)getenv('SIF_UC029_REAL_CREDIT_WRITE_ROLES'))
    )));
    $role = strtoupper(trim((string)($actor['invoice_before_payment_write_role'] ?? '')));
    if ($role === '' || !in_array($role, $allowed, true)) {
        throw new RuntimeException('UC029_ROLE_DENIED', 403);
    }
    $input = json_decode($body, true, 6, JSON_THROW_ON_ERROR);
    if (!is_array($input) || array_is_list($input)
        || array_keys($input) !== ['action','command_id']
        || ($input['action'] ?? null) !== 'reconcile'
        || !is_string($input['command_id'] ?? null)) {
        throw new RuntimeException('UC029_INVALID_REQUEST', 400);
    }
    $commandId = strtolower($input['command_id']);
    $existing = \Prisma\Sif\Service\Uc029CourseCreditHandoff::load($db, $commandId);
    if (($existing['STATUS'] ?? null) === 'REVIEW') {
        throw new RuntimeException('UC029_REQUIRES_MANUAL_REVIEW', 409);
    }
    try {
        $projected = \Prisma\Sif\Service\Uc029CourseCreditHandoff::project(
            \Prisma\Sif\Database\ConnectionFactory::make($config),
            \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config),
            $commandId
        );
        $reply($projected + ['command_id'=>$commandId], 200);
    } catch (Throwable $error) {
        try {
            \Prisma\Sif\Service\Uc029CourseCreditHandoff::markRetryableFailure(
                \Prisma\Sif\Database\ConnectionFactory::make($config), $commandId
            );
        } catch (Throwable $ignored) {}
        $reply([
            'ok'=>false, 'command_id'=>$commandId,
            'web_projection_status'=>'PENDING_WEB',
            'checkout_blocked'=>true, 'retry_same_command'=>true
        ], 202);
    }
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    $reply(['ok'=>false,'code'=>'UC029_RECOVERY_NOT_CONFIRMED'],
        in_array($status,[400,401,403,409],true) ? $status : 503);
}
