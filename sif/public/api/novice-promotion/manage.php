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
use Prisma\Sif\Service\DiscountSectionIntranetAcl;
use Prisma\Sif\Service\NovicePromotionSecretaryDecisionProjector;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationService;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;
use Prisma\Sif\Service\NoviceSecretaryOperationResolver;
use Prisma\Sif\Service\NoviceSecretaryNotificationRecipient;
use Prisma\Sif\Service\NoviceSecretaryReviewEvidence;
use Prisma\Sif\Service\DiscountValidationPaymentAccess;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false) {
    JsonResponse::send(['ok' => false, 'error' => 'Could not read request body'], 400);
    return;
}

try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    // Private runtime is now loaded; HMAC alone never activates this cutover.
    if (getenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED') !== '1') {
        JsonResponse::send(['ok' => false, 'error' => 'UC111_SECRETARY_CUTOVER_PENDING'], 503);
        return;
    }
    if (in_array($config['env'] ?? null,['preproduction','production'],true)) {
        if (!\Prisma\Sif\Service\TransitionalBusinessRuntime::enabled('NOVICE',$config)
            || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER)
            || getenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED')!=='1'
            || (($config['env'] ?? null)==='production' && getenv('SIF_NOVICE_SECRETARY_PRODUCTION_ENABLED')!=='1'))
            throw SifException::unavailable('UC111 transitional business release disabled');
    }
    $db = ConnectionFactory::make($config);
    if (in_array($config['env'] ?? null,['preproduction','production'],true))
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($db,'sif');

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

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    if (!in_array($action, ['begin_decision', 'project_decision', 'review_evidence', 'payment_access'], true)) {
        throw SifException::validation('Unknown novice promotion action');
    }
    $acl = DiscountSectionIntranetAcl::authorize($config, $actor, 'uc111', $action);

    $idInsc = positiveInt($payload['id_insc'] ?? null, 'Invalid novice enrollment ID');
    $legacyDb = ConnectionFactory::makeLegacy($config);
    if (in_array($config['env'] ?? null,['preproduction','production'],true))
        \Prisma\Sif\Service\TransitionalBusinessRuntime::assertDatabase($legacyDb,'web');
    $actorId = trim((string) ($actor['actor_id'] ?? ''));
    if ($action === 'review_evidence') {
        $evidence = (new NoviceSecretaryReviewEvidence())->read(
            $db, $legacyDb, $idInsc, $actorId, (array) $actor['roles'], $acl->evidenceRolesByAction(),
            (string) getenv('SIF_NOVICE_EVIDENCE_PRIVATE_ROOT'),
            (string) getenv('SIF_NOVICE_EVIDENCE_RETENTION_POLICY_CODE'),
            isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : null
        );
        JsonResponse::send(['ok'=>true, 'evidence'=>$evidence]);
        return;
    }
    if ($action === 'payment_access') {
        \Prisma\Sif\Service\NoviceSecretaryPaymentReadiness::assertReady($db,$legacyDb,$idInsc,true);
        JsonResponse::send(['ok'=>true,'id_insc'=>$idInsc,
            'payment_access'=>(new DiscountValidationPaymentAccess())->create($db,$legacyDb,$idInsc)]);
        return;
    }
    $requestId = requiredRequestId($payload['request_id'] ?? null);
    $desiredValidat = $action === 'begin_decision'
        ? requiredNoviceDecision($payload['desired_validat'] ?? null)
        : null;

    // Resolve only the novice purpose, keeping documentary operations separate.
    // Outside JASOM the resolver creates an explicitly non-financial review.
    $secretaryEmail = NoviceSecretaryNotificationRecipient::fromConfig($config);
    $context = (new NoviceSecretaryOperationResolver(new UuidGenerator()))
        ->resolve($db, $legacyDb, $idInsc, $actorId);
    $operations = [$context['uuid_operation']];
    $journal = new NoviceSecretaryDecisionJournalRepository(
        new UuidGenerator(),
        new NoviceSecretaryDecisionJournalPolicy()
    );

    if ($action === 'begin_decision') {
        // Prevent a WEB commit for an unrelated or ambiguously mapped SIF
        // participant. This is a preflight, not a cross-DB atomic transaction.
        $legacyPreflight = $legacyDb->prepare(
            "SELECT i.DNI, i.CURS, r.VALIDAT
             FROM inscripcions i JOIN recent_titulat r ON r.ID_INSC = i.ID
             WHERE i.ID = ? LIMIT 2"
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
            || ($legacyRows[0]['CURS'] ?? null) !== $context['course_code']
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
         WHERE r.ID_INSC = ?"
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
        'course_code' => $context['course_code'],
        'promotion_eligible' => $context['promotion_eligible'],
    ]);
} catch (Throwable $exception) {
    JsonResponse::fromThrowable($exception);
}

function requiredRequestId(mixed $value): string
{
    // Same contract as the journal write/replay boundary: no conversion of
    // booleans, arrays or control characters to an existing idempotency key.
    return NoviceSecretaryDecisionJournalPolicy::canonicalRequestId($value);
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
