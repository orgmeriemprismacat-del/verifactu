<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
try {
    $uc035GrantLoader = dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    if (!is_file($uc035GrantLoader)) throw new RuntimeException('Auditor grant runtime unavailable');
    require_once $uc035GrantLoader;
} catch (Throwable) {
    http_response_code(503);
    echo '{"ok":false,"error":"UC035_RUNTIME_UNAVAILABLE"}';
    return;
}
$uc035GrantEnvironment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
if (getenv('SIF_UC035_READ_ENABLED') !== '1' || getenv('SIF_UC035_GRANTS_ENABLED') !== '1'
    || !in_array($uc035GrantEnvironment, ['dev', 'development', 'test'], true)) {
    http_response_code(503);
    echo '{"ok":false,"error":"UC035_GRANTS_NOT_ENABLED"}';
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405); header('Allow: POST');
    echo '{"ok":false,"error":"Method not allowed"}';
    return;
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Service\FiscalAuditGrantQueryHandler;

try {
    $uc035GrantAutoload = dirname(__DIR__, 3) . '/src/autoload.php';
    if (!is_file($uc035GrantAutoload) || !is_readable($uc035GrantAutoload)) {
        throw new RuntimeException('Auditor grant bootstrap unavailable');
    }
    require $uc035GrantAutoload;
    if (!class_exists(JsonResponse::class)) throw new RuntimeException('Auditor grant response unavailable');
    $uc035GrantBody = file_get_contents('php://input', false, null, 0, FiscalAuditGrantQueryHandler::MAX_BODY_BYTES + 1);
    if (!is_string($uc035GrantBody)) throw SifException::validation('Invalid auditor grant request');
    if (strlen($uc035GrantBody) > FiscalAuditGrantQueryHandler::MAX_BODY_BYTES) {
        throw new SifException('Auditor grant request too large', 413);
    }
    $uc035GrantConfig = dirname(__DIR__, 3) . '/config/sif.php';
    if (!is_file($uc035GrantConfig) || !is_readable($uc035GrantConfig)) {
        throw new RuntimeException('Auditor grant config unavailable');
    }
    $config = require $uc035GrantConfig;
    $db = ConnectionFactory::make($config);
    JsonResponse::send((new FiscalAuditGrantQueryHandler())->handle($db, $config, $_SERVER, $uc035GrantBody));
} catch (Throwable $exception) {
    if ($exception instanceof SifException && class_exists(JsonResponse::class, false)) {
        JsonResponse::fromThrowable($exception);
    } else {
        http_response_code(503);
        echo '{"ok":false,"error":"Auditor grant administration unavailable"}';
    }
}
