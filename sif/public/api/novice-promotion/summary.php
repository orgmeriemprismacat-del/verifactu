<?php

declare(strict_types=1);

/** UC-111 internal HMAC read route. No browser access or legacy fallback. */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (getenv('SIF_NOVICE_PROMOTION_READ_ENABLED') !== '1') {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'NOVICE_PROMOTION_READ_DISABLED']);
    return;
}
if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    return;
}

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NovicePromotionStudentSummaryService;

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $rawBody = file_get_contents('php://input');
    if (!is_string($rawBody)) {
        throw SifException::validation('Invalid request body.');
    }
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $rawBody, 'POST', '/api/novice-promotion/summary.php');

    // Reuse the existing, explicitly configured NOVICE manage-role policy.
    // No public GET or anonymous privilege; no additional default role.
    $allowed = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) (($config['novice_promotion'] ?? [])['manage_roles'] ?? [])
    )));
    $roles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    if ($allowed === [] || array_intersect($allowed, $roles) === []) {
        throw SifException::forbidden('Novice summary role denied.');
    }

    $data = json_decode($rawBody, true);
    $identity = is_array($data) ? ($data['identity'] ?? null) : null;
    if (!is_array($data) || ($data['action'] ?? null) !== 'summary_by_identity'
        || !is_string($identity)
        || ($identity = trim($identity)) === ''
        || strlen($identity) > 30
        || preg_match('/^[[:alnum:]. _-]+$/uD', $identity) !== 1
    ) {
        throw SifException::validation('Invalid promotion lookup request.');
    }

    $summary = (new NovicePromotionStudentSummaryService())->byIdentity($db, $identity);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        ['ok' => true, 'rights' => $summary['rights']],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [401, 403, 422, 503], true) ? $code : 503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'NOVICE_PROMOTION_SUMMARY_UNAVAILABLE']);
}
