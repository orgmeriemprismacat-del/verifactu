<?php

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\NoviceSecretaryDecisionJournalRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\NovicePromotionSecretaryDecisionProjector;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationService;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

// PAY must explicitly opt in as well as INTRA; HMAC alone does not activate this cutover.
if (getenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED') !== '1') {
    JsonResponse::send(['ok' => false, 'error' => 'UC111_SECRETARY_CUTOVER_PENDING'], 503);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);

    $internalApi = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($internalApi['key_id'] ?? ''),
        (string) ($internalApi['secret'] ?? ''),
        (int) ($internalApi['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER,
        $rawBody,
        'POST',
        (string) ($internalApi['novice_promotion_signed_path'] ?? '/api/novice-promotion/manage.php')
    );

    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }

    assertNoviceManageRole(
        $actor,
        (array) (($config['novice_promotion'] ?? [])['manage_roles'] ?? [])
    );

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if (!in_array($action, ['begin_decision', 'project_decision'], true)) {
        throw SifException::validation('Unknown novice promotion action');
    }

    $requestId = requiredRequestId($payload['request_id'] ?? null);
    $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid novice enrollment ID');
    $desiredValidat = $action === 'begin_decision'
        ? requiredNoviceDecision($payload['desired_validat'] ?? null)
        : null;

    $stmt = $db->prepare(
        "SELECT UUID_OPERATION
         FROM commercial_operation
         WHERE SOURCE_TYPE = 'CURS'
           AND SOURCE_ID = ?
           AND PRODUCT_TYPE = 'CURS'
           AND PRODUCT_CODE = 'JASOM'
         ORDER BY CREATED_AT, UUID_OPERATION"
    );
    $stmt->execute([(string) $idInsc]);
    $operations = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($operations) !== 1) {
        throw SifException::conflict('A single staged JASOM operation is required for novice decision projection.');
    }

    $legacyDb = ConnectionFactory::makeLegacy($config);
    $actorId = trim((string) ($actor['actor_id'] ?? ''));
    $journal = new NoviceSecretaryDecisionJournalRepository(
        new UuidGenerator(),
        new NoviceSecretaryDecisionJournalPolicy()
    );

    if ($action === 'begin_decision') {
        // Prevent a WEB commit for an unrelated or ambiguously mapped SIF
        // participant. This is a preflight, not a cross-DB atomic transaction.
        $legacyPreflight = $legacyDb->prepare(
            "SELECT i.DNI, r.VALIDAT
             FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC = i.ID
             WHERE i.ID = ? AND i.CURS = 'JASOM' LIMIT 2"
        );
        $legacyPreflight->execute([$idInsc]);
        $legacyRows = $legacyPreflight->fetchAll(PDO::FETCH_ASSOC);
        $partyPreflight = $db->prepare(
            "SELECT NIF_CIF FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PARTICIPANT' LIMIT 2"
        );
        $partyPreflight->execute([(string) $operations[0]]);
        $participants = $partyPreflight->fetchAll(PDO::FETCH_ASSOC);
        $legacyId = count($legacyRows) === 1
            ? strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) $legacyRows[0]['DNI'])))
            : '';
        $sifId = count($participants) === 1
            ? strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) $participants[0]['NIF_CIF'])))
            : '';
        if ($legacyId === '' || $sifId === '' || $legacyId !== $sifId
            || !in_array($legacyRows[0]['VALIDAT'], [0, 1, 2, '0', '1', '2'], true)
            || (int) $legacyRows[0]['VALIDAT'] !== 0
                && (int) $legacyRows[0]['VALIDAT'] !== $desiredValidat
        ) {
            throw SifException::conflict('JASOM preclaim identity or current decision is inconsistent.');
        }

        // Durable request goes before any WEB mutation.
        $preclaim = $journal->begin(
            $db, $requestId, (string) $operations[0], $idInsc,
            $desiredValidat, $actorId
        );
        JsonResponse::send(['ok' => true, 'journal' => $preclaim]);
        return;
    }

    // Completion requires an existing actor-bound preclaim; it must not
    // retroactively create one after the WEB commit.
    $legacyDecision = $legacyDb->prepare(
        "SELECT r.VALIDAT FROM recent_titulat r
         JOIN inscripcions i ON i.ID = r.ID_INSC
         WHERE r.ID_INSC = ? AND i.CURS = 'JASOM'"
    );
    $legacyDecision->execute([$idInsc]);
    $legacyRows = $legacyDecision->fetchAll(PDO::FETCH_COLUMN);
    if (count($legacyRows) !== 1
        || !in_array($legacyRows[0], [1, 2, '1', '2'], true)
    ) {
        throw SifException::conflict('Legacy JASOM secretary decision is not final.');
    }

    $journal->confirmLegacy($db, $legacyDb, $requestId, $actorId);
    $decision = (new NovicePromotionSecretaryDecisionProjector(new UuidGenerator()))
        ->projectDecision(
            $db, $legacyDb, (string) $operations[0], $actorId
        );
    $journal->confirmProjection($db, $legacyDb, $requestId, $actorId);

    $secretaryEmail = (string) (($config['novice_promotion'] ?? [])['secretary_notification_email'] ?? '');
    if (filter_var($secretaryEmail, FILTER_VALIDATE_EMAIL) === false) {
        throw SifException::conflict('UC111 secretary notification recipient is not configured.');
    }

    (new NovicePromotionSecretaryNotificationService(
        new NotificationOutboxRepository(new UuidGenerator()),
        new NovicePromotionSecretaryNotificationPlan(),
        $secretaryEmail
    ))->enqueueConfirmedDecision($db, $legacyDb, (string) $operations[0]);
    $journalState = $journal->confirmOutbox(
        $db, $legacyDb, $requestId, $actorId, $secretaryEmail
    );

    JsonResponse::send([
        'ok' => true,
        'decision' => $decision,
        'journal' => $journalState,
        'notification_outbox_queued' => true,
    ]);
} catch (Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}

function assertNoviceManageRole(array $actor, array $allowedRoles): void
{
    $actorRoles = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        (array) ($actor['roles'] ?? [])
    )));
    $allowed = array_values(array_filter(array_map(
        static fn (mixed $role): string => strtoupper(trim((string) $role)),
        $allowedRoles
    )));

    if ($allowed === [] || array_intersect($actorRoles, $allowed) === []) {
        throw SifException::forbidden('Novice promotion manage role is not authorized');
    }
}

function requiredRequestId(mixed $value): string
{
    // Never coerce an array, boolean, number or object into a durable
    // idempotency key. "Array" and "1" otherwise pass the ID regex.
    if (!is_string($value)
        || preg_match('/[\x00-\x1F\x7F]/', $value) !== 0) {
        throw SifException::validation('Invalid novice decision request id');
    }
    // Preserve established trimming of harmless outer spaces, but never
    // collapse control characters into an existing durable request ID.
    $requestId = trim($value);
    if (
        $requestId === ''
        || strlen($requestId) > 120
        || preg_match('/^[A-Za-z0-9._:-]+$/D', $requestId) !== 1
    ) {
        throw SifException::validation('Invalid novice decision request id');
    }

    return $requestId;
}

function positiveInt(mixed $value, string $message): int
{
    if (is_int($value) && $value > 0) {
        return $value;
    }
    if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parsed !== false) {
            return $parsed;
        }
    }
    throw SifException::validation($message);
}

function requiredNoviceDecision(mixed $value): int
{
    if (!in_array($value, [1, 2, '1', '2'], true)) {
        throw SifException::validation('Invalid desired JASOM secretary decision');
    }
    return (int) $value;
}
