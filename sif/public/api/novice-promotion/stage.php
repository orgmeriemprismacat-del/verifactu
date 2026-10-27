<?php

declare(strict_types=1);

/**
 * UC-111 A111-01: HMAC-only, SERVER-TRUSTED enrollment staging after WEB
 * committed BOTH enrollment and recent_titulat. No browser or payment callback.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NovicePromotionEnrollmentStager;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405);
    return;
}
if (getenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED') !== '1') {
    JsonResponse::send(['ok' => false, 'error' => 'UC111_STAGE_DISABLED'], 503);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $signedPath = '/api/novice-promotion/stage.php';
    $internal = $config['internal_api'] ?? [];
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || $raw === '' || strlen($raw) > 8192) {
        throw SifException::validation('Invalid staged JASOM request.');
    }
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', $signedPath);

    // Separate explicit stage-role policy: no implied secretary/editor rights.
    $permitted = array_values(array_filter(array_map(
        static fn (string $role): string => strtoupper(trim($role)),
        explode(',', (string) getenv('SIF_NOVICE_ENROLLMENT_STAGE_ROLES'))
    )));
    $actorRoles = array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    );
    if ($permitted === [] || array_intersect($permitted, $actorRoles) === []) {
        throw SifException::forbidden('Novice enrollment staging role denied.');
    }

    $payload = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload)
        || ($payload['action'] ?? null) !== 'stage_jasom'
        || ($payload['source'] ?? null) !== 'WEB_SERVER_CANONICAL') {
        throw SifException::validation('Invalid trusted novice staging action.');
    }
    $idInsc = uc111StageId($payload['id_insc'] ?? null);
    $partyKey = uc111StagePartyKey($payload['canonical_party_key'] ?? null);
    $price = uc111StagePriceSnapshot($payload['trusted_price_snapshot'] ?? null);

    // This service re-reads WEB.inscripcions/recent_titulat and rechecks
    // canonical participant, net price, pending decision and idempotency.
    $webDb = ConnectionFactory::makeLegacy($config);
    $result = (new NovicePromotionEnrollmentStager(new UuidGenerator()))
        ->stage($db, $webDb, $idInsc, $partyKey, $price, 'WEB');

    JsonResponse::send(['ok' => true, 'operation' => $result]);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 409, 422, 503], true) ? $code : 503;
    // Never disclose private WEB identity, SQL or trusted tax snapshots.
    JsonResponse::send(['ok' => false, 'error' => 'UC111_STAGE_UNAVAILABLE'], $status);
}

function uc111StageId(mixed $raw): int
{
    if (is_int($raw) && $raw > 0) return $raw;
    if (is_string($raw) && preg_match('/^[1-9][0-9]*$/D', $raw) === 1) {
        $id = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id !== false) return $id;
    }
    throw SifException::validation('Invalid JASOM enrollment ID.');
}

function uc111StagePartyKey(mixed $raw): string
{
    if (!is_string($raw) || $raw === '' || strlen($raw) > 100
        || preg_match('/^[A-Za-z0-9][A-Za-z0-9:_-]*$/D', $raw) !== 1) {
        throw SifException::validation('Invalid server-side canonical party key.');
    }
    return $raw;
}

function uc111StagePriceSnapshot(mixed $raw): array
{
    if (!is_array($raw) || array_is_list($raw)
        || count($raw) > 16) {
        throw SifException::validation('Canonical price snapshot is missing.');
    }
    foreach (['gross_amount', 'discount_amount', 'net_amount'] as $key) {
        $value = $raw[$key] ?? null;
        if (!is_string($value)
            || preg_match('/^(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('Invalid canonical JASOM monetary amount.');
        }
    }
    if (!is_string($raw['price_rule_version'] ?? null)
        || preg_match('/^[A-Za-z0-9._:-]{1,100}$/D', $raw['price_rule_version']) !== 1
        || !is_array($raw['tax_snapshot'] ?? null)
        || $raw['tax_snapshot'] === []
        || strlen(json_encode($raw, JSON_THROW_ON_ERROR)) > 4096) {
        throw SifException::validation('Invalid canonical JASOM price/tax provenance.');
    }
    return $raw;
}
