<?php

declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\Uc047LegacyWebWriterConnection;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Service\LegacyReconciliationWorkflow;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $session = new IncidentPanelSession($config['panel']['session_name'] ?? 'SIFPANELSESSID');
    $session->start();
    $actor = $session->actor();
    if ((int) ($actor['authenticated_at'] ?? 0) < time() - 1800) throw SifException::unauthorized('Panel session expired');
    $session->assertCsrf((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    $body = file_get_contents('php://input', false, null, 0, 65537);
    if (!is_string($body) || strlen($body) > 65536) throw SifException::validation('Request too large');
    $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)) throw SifException::validation('Invalid request');
    if (!in_array($config['env'] ?? '', ['test', 'development', 'preproduction'], true)) throw SifException::forbidden('Reconciliation environment disabled');
    $db = ConnectionFactory::make($config);
    $reader = ConnectionFactory::makeLegacy($config);
    $roles = $config['legacy_reconciliation'] ?? [];
    $service = new LegacyReconciliationWorkflow($db, $reader, $roles['read_roles'] ?? [], $roles['manage_roles'] ?? [],
        $config['env'], static fn(): PDO => Uc047LegacyWebWriterConnection::open($config, $reader));
    JsonResponse::send($service->dispatch($actor, $payload));
} catch (Throwable $error) {
    $status = $error instanceof JsonException ? 422 : ($error instanceof SifException && in_array($error->getCode(), [401,403,404,409,422], true) ? $error->getCode() : 503);
    JsonResponse::send(['ok' => false, 'error' => match ($status) {
        401 => 'Cal tornar a obrir el panell des de la intranet.',
        403 => 'Acció no autoritzada o writer de resums desactivat.',
        404 => 'No s’ha trobat el lot o la divergència.',
        409 => 'Les dades han canviat o la divergència continua pendent. Actualitza la previsualització.',
        422 => 'Revisa les dades de la petició.',
        default => 'Servei de conciliació no disponible. Les accions confirmades es conserven.',
    }], $status);
}
