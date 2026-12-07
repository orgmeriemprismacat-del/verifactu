<?php

declare(strict_types=1);

// Load the existing private environment loader before inspecting flags stored
// in runtime-secrets.ini. No session, application config or DB is opened here.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
try {
    $uc035RuntimeLoader = dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    if (!is_file($uc035RuntimeLoader)) {
        throw new RuntimeException('Fiscal audit runtime loader unavailable');
    }
    require_once $uc035RuntimeLoader;
} catch (Throwable $exception) {
    http_response_code(503);
    echo '{"ok":false,"error":"UC035_RUNTIME_UNAVAILABLE"}';
    return;
}
// OFF by default. No API request can enable this gate.
$uc035Environment = strtolower(trim((string) (getenv('SIF_ENV') ?: '')));
if (getenv('SIF_UC035_READ_ENABLED') !== '1'
    || !in_array($uc035Environment, ['dev', 'development', 'test'], true)
) {
    http_response_code(503);
    echo '{"ok":false,"error":"UC035_READ_NOT_ENABLED"}';
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo '{"ok":false,"error":"Method not allowed"}';
    return;
}

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Service\FiscalAuditQueryHandler;

try {
    $uc035Autoload = dirname(__DIR__, 3) . '/src/autoload.php';
    if (!is_file($uc035Autoload) || !is_readable($uc035Autoload)) {
        throw new RuntimeException('Fiscal audit bootstrap unavailable');
    }
    require $uc035Autoload;
    if (!class_exists(JsonResponse::class)) {
        throw new RuntimeException('Fiscal audit response dependency unavailable');
    }
    $rawBody = file_get_contents('php://input', false, null, 0, FiscalAuditQueryHandler::MAX_BODY_BYTES + 1);
    if (!is_string($rawBody)) {
        throw SifException::validation('Invalid fiscal audit request');
    }
    if (strlen($rawBody) > FiscalAuditQueryHandler::MAX_BODY_BYTES) {
        throw new SifException('Fiscal audit request too large', 413);
    }
    $uc035ConfigPath = dirname(__DIR__, 3) . '/config/sif.php';
    if (!is_file($uc035ConfigPath) || !is_readable($uc035ConfigPath)) {
        throw new RuntimeException('Fiscal audit config unavailable');
    }
    $config = require $uc035ConfigPath;
    $db = ConnectionFactory::make($config);
    JsonResponse::send((new FiscalAuditQueryHandler())->handle($db, $config, $_SERVER, $rawBody));
} catch (\Throwable $exception) {
    if ($exception instanceof SifException && class_exists(JsonResponse::class, false)) {
        JsonResponse::fromThrowable($exception);
    } else {
        // An incomplete package must also produce a controlled response; this
        // fallback deliberately has no autoload/config/response-helper dependency.
        http_response_code(503);
        echo '{"ok":false,"error":"Fiscal audit unavailable"}';
    }
}
