<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/support/Uc111FaultPdo.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\NoviceSecretaryDecisionJournalRepository;
use Prisma\Sif\Service\NovicePromotionGrantReconciler;
use Prisma\Sif\Service\NovicePromotionGrantService;
use Prisma\Sif\Service\NovicePromotionSecretaryDecisionProjector;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationPlan;
use Prisma\Sif\Service\NovicePromotionSecretaryNotificationService;
use Prisma\Sif\Service\NoviceSecretaryDecisionJournalPolicy;

const OP = '11111111-1111-4111-8111-111111111111';
const VALIDATION = '22222222-2222-4222-8222-222222222222';
const ENTITLEMENT = '33333333-3333-4333-8333-333333333333';
const HOLDER = 'legacy-dni-sha256:offline-fixture';

$passed = 0;
function verify(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
}
function refuses(callable $run, int $code = 503): void
{
    try { $run(); }
    catch (SifException $e) { verify($e->getCode() === $code, 'exact failure classification'); return; }
    catch (RuntimeException $e) { verify($code === 503 && $e->getCode() === 0, 'technical outbox failure remains unavailable'); return; }
    throw new RuntimeException('A failed/ambiguous phase returned success');
}
function selectRows(string $source, array|Closure $rows): array { return ['sql' => $source, 'rows' => $rows]; }
function writeRow(string $source): array { return ['sql' => $source, 'write' => true]; }
function journalRow(string $state = 'REQUESTED'): array
{
    return ['REQUEST_ID' => 'offline-request', 'UUID_OPERATION' => OP, 'ID_INSC' => 77,
        'DESIRED_VALIDAT' => 1, 'ACTOR_ID' => 'offline-secretary', 'STATE' => $state,
        'REQUEST_FINGERPRINT' => hash('sha256', json_encode([
            'request_id' => 'offline-request', 'uuid_operation' => OP, 'id_insc' => 77,
            'desired_validat' => 1, 'actor_id' => 'offline-secretary',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))];
}
function participant(): array { return ['PARTY_KEY' => HOLDER, 'NIF_CIF' => '12345678Z',
    'PRODUCT_CODE'=>'JASOM','SOURCE_ID'=>'77']; }
function projected(): array
{
    return ['SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '77', 'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'JASOM',
        'OPERATION_STATUS' => 'READY_FOR_PAYMENT', 'DECISION_STATUS' => 'VALIDATED',
        'SUBJECT_PARTY_KEY' => HOLDER] + participant();
}
function messages(): array
{
    return (new NovicePromotionSecretaryNotificationPlan())->build(
        OP, 77, 'VALIDATED', 'student@example.invalid', 'secretary@example.invalid'
    );
}
function messageRow(array $message): array
{
    return ['UUID_NOTIFICATION' => ENTITLEMENT, 'IDEMPOTENCY_KEY' => $message['idempotency_key'],
        'TEMPLATE_CODE' => $message['template_code'], 'TEMPLATE_VERSION' => $message['template_version'],
        'RECIPIENT_TYPE' => $message['recipient_type'], 'RECIPIENT_HASH' => $message['recipient_hash'],
        'PAYLOAD_JSON' => json_encode($message['payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        'UUID_FACTURA' => null, 'UUID_PAYMENT' => null, 'STATUS' => 'PENDING',
        'CORRELATION_ID' => $message['correlation_id']];
}

$journal = new NoviceSecretaryDecisionJournalRepository(new UuidGenerator(), new NoviceSecretaryDecisionJournalPolicy());
$projector = new NovicePromotionSecretaryDecisionProjector(new UuidGenerator());
$notification = new NovicePromotionSecretaryNotificationService(
    new NotificationOutboxRepository(new UuidGenerator()), new NovicePromotionSecretaryNotificationPlan(),
    'secretary@example.invalid'
);
$grant = new NovicePromotionGrantService(new UuidGenerator());
$journalRun = static fn($s, $w) => $journal->begin($s, 'offline-request', OP, 77, 1, 'offline-secretary');
$cases = [];
$cases['journal begin'] = [
    'sif' => [selectRows('WHERE ID_INSC', []), selectRows('WHERE REQUEST_ID', []),
        selectRows('FROM commercial_operation', [['SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '77',
            'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'JASOM', 'STATUS' => 'PENDING_VALIDATION']]),
        writeRow('INSERT INTO novice_secretary'), selectRows('WHERE REQUEST_ID', [journalRow()])],
    'web' => [], 'run' => $journalRun, 'expect' => static fn($r) => $r['state'] === 'REQUESTED',
];
$cases['journal replay'] = ['sif' => [selectRows('WHERE ID_INSC', [journalRow()])], 'web' => [],
    'run' => $journalRun, 'expect' => static fn($r) => $r['idempotency_reused'] === true];
foreach (['confirmLegacy' => ['REQUESTED', 'LEGACY_COMMITTED'],
    'confirmProjection' => ['LEGACY_COMMITTED', 'SIF_PROJECTED'],
    'confirmOutbox' => ['SIF_PROJECTED', 'OUTBOX_QUEUED']] as $method => [$from, $to]) {
    foreach ([false, true] as $replay) {
        $sif = [selectRows('WHERE REQUEST_ID', [journalRow($replay ? $to : $from)]),
            selectRows('FROM commercial_operation_party', [participant()])];
        $web = [selectRows('FROM recent_titulat', [['VALIDAT' => 1, 'DNI' => '12345678Z','CURS'=>'JASOM']])];
        if ($method !== 'confirmLegacy') $sif[] = selectRows('FROM commercial_operation op', [projected()]);
        if ($method === 'confirmOutbox') {
            $web[] = selectRows('SELECT i.CORREU', [['CORREU' => 'student@example.invalid','CURS'=>'JASOM']]);
            $sif[] = selectRows('FROM notification_outbox', array_map('messageRow', messages()));
        }
        if (!$replay) $sif[] = writeRow('UPDATE novice_secretary');
        $sif[] = selectRows('WHERE REQUEST_ID', [journalRow($to)]);
        $cases['journal ' . $method . ($replay ? ' replay' : '')] = [
            'sif' => $sif, 'web' => $web,
            'run' => static fn($s, $w) => $method === 'confirmOutbox'
                ? $journal->$method($s, $w, 'offline-request', 'offline-secretary', 'secretary@example.invalid')
                : $journal->$method($s, $w, 'offline-request', 'offline-secretary'),
            'expect' => static fn($r) => $r['state'] === $to,
        ];
    }
}
$review = journalRow('REVIEW_REQUIRED') + ['REVIEW_REASON' => 'OFFLINE_REVIEW'];
$cases['journal review'] = ['sif' => [selectRows('WHERE REQUEST_ID', [journalRow()]),
    writeRow('UPDATE novice_secretary'), selectRows('WHERE REQUEST_ID', [$review])], 'web' => [],
    'run' => static fn($s, $w) => $journal->requireManualReview($s, 'offline-request', 'offline-secretary', 'OFFLINE_REVIEW'),
    'expect' => static fn($r) => $r['state'] === 'REVIEW_REQUIRED'];

foreach ([1, 2] as $decision) {
    foreach (['pending', 'missing', 'replay'] as $mode) {
        $status = $decision === 1 ? 'VALIDATED' : 'REJECTED';
        $op = ['UUID_OPERATION' => OP, 'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '77',
            'PRODUCT_TYPE' => 'CURS', 'PRODUCT_CODE' => 'JASOM', 'CREATED_AT' => '2026-10-27 00:00:00',
            'STATUS' => $mode === 'replay' ? 'READY_FOR_PAYMENT' : 'PENDING_VALIDATION'];
        $validation = ['UUID_VALIDATION' => VALIDATION, 'SUBJECT_PARTY_KEY' => HOLDER,
            'STATUS' => $mode === 'replay' ? $status : 'PENDING'];
        $sif = [selectRows('FROM commercial_operation WHERE', [$op]),
            selectRows('FROM commercial_operation_party', [participant()]),
            selectRows('FROM discount_validation', $mode === 'missing' ? [] : [$validation])];
        if ($mode !== 'replay') {
            $sif[] = writeRow($mode === 'missing' ? 'INSERT INTO discount_validation' : 'UPDATE discount_validation');
            $sif[] = writeRow('UPDATE commercial_operation');
        }
        $cases['project ' . $decision . ' ' . $mode] = [
            'sif' => $sif, 'web' => [selectRows('FROM inscripcions', [['ID' => 77, 'CURS' => 'JASOM',
                'DNI' => '12345678Z', 'VALIDAT' => $decision]])],
            'run' => static fn($s, $w) => $projector->projectDecision($s, $w, OP, 'offline-secretary'),
            'expect' => static fn($r) => $r['decision'] === $status && $r['idempotency_reused'] === ($mode === 'replay'),
        ];
    }
}

foreach ([false, true] as $replay) {
    $sif = [selectRows('FROM commercial_operation op', [projected()])];
    foreach (messages() as $index => $message) {
        $sif[] = selectRows('FROM notification_outbox', $replay ? [messageRow($message)] : []);
        if (!$replay) {
            $sif[] = writeRow('INSERT INTO notification_outbox') + ['capture'=>'notification-'.$index];
            $sif[] = selectRows('FROM notification_outbox', static fn(Uc111FaultPdo $db): array => [
                array_replace(messageRow($message),['UUID_NOTIFICATION'=>$db->captured['notification-'.$index][0]])
            ]);
        }
    }
    $cases['notifications' . ($replay ? ' replay' : '')] = [
        'sif' => $sif, 'web' => [selectRows('FROM inscripcions', [['ID' => 77, 'CURS' => 'JASOM',
            'DNI' => '12345678Z', 'CORREU' => 'student@example.invalid', 'VALIDAT' => 1]])],
        'run' => static fn($s, $w) => $notification->enqueueConfirmedDecision($s, $w, OP),
        'expect' => static fn($r) => count($r['notifications']) === 2
            && $r['notifications'][0]['idempotency_reused'] === $replay
            && $r['notifications'][1]['idempotency_reused'] === $replay,
    ];
}

$grantOp = ['SOURCE_TYPE' => 'CURS', 'PRODUCT_CODE' => 'JASOM', 'CURRENCY' => 'EUR', 'STATUS' => 'PAID',
    'UUID_FACTURA' => 'offline-invoice', 'SOURCE_ID' => '77', 'NET_AMOUNT' => '90.00'];
$grantRow = ['UUID_ENTITLEMENT' => ENTITLEMENT, 'ORIGIN_UUID_OPERATION' => OP,
    'ORIGINAL_CASH_AMOUNT' => '90.00', 'EXPIRES_AT' => '2027-10-27 00:00:00', 'STATUS' => 'ISSUED'];
$grantNew = [selectRows('FROM commercial_operation WHERE', [$grantOp]),
    selectRows('FROM novice_promotion_grant', []),
    selectRows('FROM discount_validation', [['STATUS' => 'VALIDATED', 'VALIDATED_AT' => '2026-10-27 00:00:00',
        'VALIDATED_BY' => 'offline-secretary', 'SUBJECT_PARTY_KEY' => HOLDER,
        'UUID_VALIDATION' => VALIDATION, 'FUTURE_ENTITLEMENT_REF' => null]]),
    selectRows('FROM commercial_operation_party', [['PARTY_KEY' => HOLDER]]),
    selectRows('FROM novice_promotion_grant', []),
    selectRows('FROM factura f', [['UUID_FACTURA' => 'offline-invoice', 'TOTAL' => '90.00',
        'ESTAT_COBRAMENT' => 'PAID', 'ESTAT_FACTURA' => 'ISSUED']]),
    selectRows('FROM commercial_operation op', []),
    selectRows('FROM usoc_validation_decision', []),
    selectRows('FROM payment_allocation', [['NET_CASH' => '90.00']]),
    writeRow('INSERT INTO commercial_entitlement'), writeRow('INSERT INTO novice_promotion_grant'),
    writeRow('INSERT INTO commercial_entitlement_event'), writeRow('UPDATE discount_validation')];
foreach (['new' => $grantNew, 'replay' => [selectRows('FROM commercial_operation WHERE', [$grantOp]),
    selectRows('FROM novice_promotion_grant', [$grantRow])],
    'holder replay' => array_merge(array_slice($grantNew, 0, 4), [selectRows('FROM novice_promotion_grant', [$grantRow])])]
    as $name => $plans) {
    $cases['grant ' . $name] = ['sif' => $plans, 'web' => [],
        'run' => static fn($s, $w) => $grant->issueForOperation($s, OP),
        'expect' => static fn($r) => $r['original_amount'] === '90.00' && $r['idempotency_reused'] === ($name !== 'new')];
}

foreach ($cases as $name => $case) {
    $sif = new Uc111FaultPdo($case['sif']); $web = new Uc111FaultPdo($case['web']);
    $result = $case['run']($sif, $web);
    verify($case['expect']($result), $name . ' result');
    verify($sif->commits === 1 && !$sif->active && $sif->rollbacks === 0
        && $sif->plans === [] && $web->plans === [], $name . ' confirmed independent transaction');
    foreach (['begin_false', 'commit_false', 'commit_false_closed', 'lost_commit'] as $fault) {
        $sif = new Uc111FaultPdo($case['sif'], [$fault => true]); $web = new Uc111FaultPdo($case['web']);
        if ($fault === 'lost_commit') {
            try { $case['run']($sif, $web); throw new LogicException('Lost commit became success'); }
            catch (RuntimeException $e) { verify($e->getMessage() === 'OFFLINE_LOST_COMMIT_CONFIRMATION', $name . ' uncertainty'); }
            verify($sif->rollbacks === 0, 'do not claim rollback after server commit');
        } else {
            refuses(static fn() => $case['run']($sif, $web));
            verify(!$sif->active && ($fault !== 'begin_false' || $sif->queries === []), $name . ' fail closed');
            if ($fault === 'commit_false_closed') verify($sif->rollbacks === 0, 'closed uncertain commit is not rolled back');
        }
    }
    foreach (['sif', 'web'] as $connection) {
        foreach ($case[$connection] as $index => $plan) {
            foreach (['prepare_ok', 'execute_ok'] as $fault) {
                $plans = $case; $plans[$connection][$index][$fault] = false;
                $sif = new Uc111FaultPdo($plans['sif']); $web = new Uc111FaultPdo($plans['web']);
                refuses(static fn() => $case['run']($sif, $web));
                verify($sif->commits === 0 && !$sif->active, $name . ' SQL failure cannot confirm phase');
            }
        }
    }
    $sif = new Uc111FaultPdo($case['sif']); $sif->active = true;
    $web = new Uc111FaultPdo($case['web']);
    try { $case['run']($sif, $web); throw new RuntimeException('Caller SIF transaction accepted'); }
    catch (LogicException $e) { verify($sif->queries === [] && $sif->rollbacks === 0, 'never take ownership of caller SIF'); }
    if ($case['web'] !== []) {
        $sif = new Uc111FaultPdo($case['sif']); $web = new Uc111FaultPdo($case['web']); $web->active = true;
        try { $case['run']($sif, $web); throw new RuntimeException('Uncommitted WEB accepted'); }
        catch (LogicException $e) { verify($sif->queries === [] && $web->queries === [], 'reject uncommitted WEB before SQL'); }
    }
}

// Zero-row CAS must not advance the journal or open payment.
foreach (['journal confirmLegacy', 'journal confirmProjection', 'journal confirmOutbox', 'journal review',
    'project 1 pending', 'project 2 pending', 'grant new'] as $name) {
    foreach ($cases[$name]['sif'] as $at => $plan) {
        if (!($plan['write'] ?? false) || !str_starts_with($plan['sql'], 'UPDATE')) continue;
        $plans = $cases[$name]; $plans['sif'][$at]['affected'] = 0;
        $sif = new Uc111FaultPdo($plans['sif']); $web = new Uc111FaultPdo($plans['web']);
        refuses(static fn() => $plans['run']($sif, $web), 409);
        verify($sif->commits === 0 && $sif->rollbacks === 1, 'zero-row transition is a conflict');
    }
}
// Uniqueness is a checked contract, including replay reads.
foreach (['journal replay', 'project 1 pending', 'grant replay', 'notifications replay'] as $name) {
    $plans = $cases[$name]; $at = $name === 'notifications replay' ? 1 : 0;
    $plans['sif'][$at]['rows'][] = $plans['sif'][$at]['rows'][0];
    $sif = new Uc111FaultPdo($plans['sif']); $web = new Uc111FaultPdo($plans['web']);
    refuses(static fn() => $plans['run']($sif, $web), 409);
    verify($sif->commits === 0, 'ambiguous replay cannot become confirmed');
}

// Financial entitlements must fail closed even when PDO silently reports
// execute()=true/fetchAll([]) while errorCode() is HY000 or 01000.
// Check every SELECT, INSERT and the final validation-link UPDATE, plus replay.
foreach (['grant new', 'grant replay', 'grant holder replay'] as $name) {
    foreach ($cases[$name]['sif'] as $at => $plan) {
        foreach (['HY000', '01000'] as $sqlState) {
            $plans = $cases[$name];
            $plans['sif'][$at]['sql_state'] = $sqlState;
            $sif = new Uc111FaultPdo($plans['sif']);
            refuses(static fn() => $plans['run']($sif, new Uc111FaultPdo([])), 503);
            verify($sif->commits === 0 && $sif->rollbacks === 1 && !$sif->active,
                $name . ' ' . $at . ' ' . $sqlState . ' cannot commit on silent SQL failure');
        }
    }
}
// Neither a malformed result set nor an unconfirmed rollback can be
// mistaken for a missing grant/participant or an eligible operation.
foreach ([[0 => $grantOp, 3 => $grantOp], ['INVALID_ROW']] as $rows) {
    $plans = $cases['grant new'];
    $plans['sif'][0]['rows'] = $rows;
    $sif = new Uc111FaultPdo($plans['sif']);
    refuses(static fn() => $plans['run']($sif, new Uc111FaultPdo([])), 503);
    verify($sif->commits === 0 && $sif->rollbacks === 1,
        'malformed grant source is not trusted');
}
$plans = $cases['grant new'];
$plans['sif'][0]['sql_state'] = 'HY000';
$sif = new Uc111FaultPdo($plans['sif'], ['rollback_false' => true]);
refuses(static fn() => $plans['run']($sif, new Uc111FaultPdo([])), 503);
verify($sif->commits === 0 && $sif->active && $sif->rollbacks === 1,
    'failed grant rollback requires connection quarantine');

$reconciler = new NovicePromotionGrantReconciler($grant);
// A successful fetchAll([]) in ERRMODE_SILENT may conceal an SQLSTATE error.
// Zero grant candidates must only be reported from a clean statement.
foreach (['HY000', '01000'] as $sqlState) {
    $sif = new Uc111FaultPdo([[
        'sql' => 'SELECT op.UUID_OPERATION', 'rows' => [], 'sql_state' => $sqlState,
    ]]);
    refuses(static fn() => $reconciler->run($sif), 503);
    verify(count($sif->queries) === 1 && $sif->begins === 0,
        'silent grant selection fault did not issue or open a transaction');
}
foreach (['prepare_ok', 'bind_ok', 'execute_ok'] as $fault) {
    $sif = new Uc111FaultPdo([['sql' => 'SELECT op.UUID_OPERATION', $fault => false]]);
    refuses(static fn() => $reconciler->run($sif));
    verify(count($sif->queries) === 1 && $sif->begins === 0, 'failed selection never issues');
    $sif = new Uc111FaultPdo([['sql' => 'SELECT REQUEST_ID', $fault => false]]);
    refuses(static fn() => $journal->findOpen($sif));
}
$sif = new Uc111FaultPdo([selectRows('SELECT op.UUID_OPERATION', [OP, VALIDATION]),
    ['sql' => 'FROM commercial_operation WHERE', 'execute_ok' => false]], ['rollback_false' => true]);
refuses(static fn() => $reconciler->run($sif));
verify($sif->active && $sif->begins === 1 && count($sif->queries) === 2,
    'batch aborts before second candidate after failed rollback');

// A technical availability error is not reported as a business conflict.
$sif = new Uc111FaultPdo([selectRows('SELECT op.UUID_OPERATION', [OP]),
    ['sql' => 'FROM commercial_operation WHERE', 'execute_ok' => false]]);
$summary = $reconciler->run($sif);
verify($summary['errors'] === 1 && $summary['conflicts'] === 0 && $summary['issued'] === 0,
    'technical failure remains an error');

// Simulate a concurrent UNIQUE-holder winner. Only a confirmed rollback
// permits the committed winner read, and another origin must still conflict.
foreach ([OP, VALIDATION] as $winnerOrigin) {
    $plans = array_slice($grantNew, 0, 11);
    $plans[10]['exception'] = new PDOException('OFFLINE_UNIQUE_HOLDER', 23000);
    $winner = $grantRow; $winner['ORIGIN_UUID_OPERATION'] = $winnerOrigin;
    $plans[] = selectRows('FROM novice_promotion_grant', [$winner]);
    $sif = new Uc111FaultPdo($plans);
    if ($winnerOrigin === OP) {
        $result = $grant->issueForOperation($sif, OP);
        verify($result['idempotency_reused'] && $result['uuid_entitlement'] === ENTITLEMENT,
            'equivalent concurrent winner is reused');
    } else refuses(static fn() => $grant->issueForOperation($sif, OP), 409);
    verify($sif->rollbacks === 1 && $sif->commits === 0 && !$sif->active && $sif->plans === [],
        'winner observed only after confirmed rollback');
    $sif = new Uc111FaultPdo($plans, ['rollback_false' => true]);
    refuses(static fn() => $grant->issueForOperation($sif, OP));
    verify(count($sif->queries) === 11 && count($sif->plans) === 1 && $sif->active,
        'failed rollback forbids concurrent winner resolution');
}

// A successful batch uses the real grant service; no stand-in grant issuer.
$plans = [selectRows('SELECT op.UUID_OPERATION', [OP]), ...$grantNew];
$sif = new Uc111FaultPdo($plans);
$summary = $reconciler->run($sif);
verify($summary['candidates'] === 1 && $summary['issued'] === 1 && $summary['errors'] === 0
    && $summary['conflicts'] === 0 && $sif->commits === 1, 'actual successful batch path');
$sif = new Uc111FaultPdo([selectRows('SELECT op.UUID_OPERATION', [OP]),
    selectRows('FROM commercial_operation WHERE', [])]);
$summary = $reconciler->run($sif);
verify($summary['conflicts'] === 1 && $summary['errors'] === 0 && $summary['issued'] === 0,
    'missing business source is a conflict');

echo "UC111 durable secretary/outbox/grant phases: {$passed} PASS / 0 FAIL; scripted PDO, no DB/SMTP/fiscal effects.\n";

