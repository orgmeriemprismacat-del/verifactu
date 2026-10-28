<?php

declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Http\LegacyDivergencePanel;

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
    $actor = LegacyDivergencePanel::authorize($config, $session, true);
    $body = file_get_contents('php://input', false, null, 0, 65537);
    if (!is_string($body) || strlen($body) > 65536) throw SifException::validation('Request too large');
    $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($payload) || array_is_list($payload)) throw SifException::validation('Invalid request');
    JsonResponse::send(LegacyDivergencePanel::service($config)->dispatch($actor, $payload));
} catch (Throwable $error) {
    $status = $error instanceof JsonException ? 422
        : ($error instanceof SifException && in_array($error->getCode(), [401, 403, 404, 409, 422], true) ? $error->getCode() : 503);
    JsonResponse::send(['ok' => false, 'error' => match ($status) {
        401 => 'Cal tornar a obrir el panell des de la intranet.',
        403 => 'Acció no autoritzada o writer de resums desactivat.',
        404 => 'No s’ha trobat el lot o la divergència.',
        409 => 'Cal revisar l’evidència actual. Conserva la comanda pendent per comprovar-ne el resultat.',
        422 => 'Revisa les dades de la petició.',
        default => 'Investigació no disponible. Conserva la comanda pendent abans de tornar-ho a provar.',
    }], $status);
}
