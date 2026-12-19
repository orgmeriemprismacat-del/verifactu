<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';

// Keep legacy invocation [UUID] valid. Dry-run is explicit and never claims.
$uuidRequested = '';
$dryRun = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--dry-run' && !$dryRun) {
        $dryRun = true;
        continue;
    }
    if ($uuidRequested === '' && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $argument)) {
        $uuidRequested = $argument;
        continue;
    }
    fwrite(STDERR, "Usage: process-course-notification-outbox.php [UUID] [--dry-run]\n");
    exit(1);
}

try {
    $sifDb = ConnectionFactory::make($config);
    $delivery = new NotificationOutboxDeliveryService(new UuidGenerator());
    $uuids = $uuidRequested !== '' ? [$uuidRequested] : pendingCourseNotifications($sifDb);
    if ($uuids === []) {
        echo json_encode(['ok' => true, 'status' => 'IDLE'], JSON_UNESCAPED_SLASHES), PHP_EOL;
        exit(0);
    }

    $results = [];
    $exitCode = 0;
    $failed = 0;
    $stopped = false;
    foreach ($uuids as $uuid) {
        $claimAttempted = false;
        try {
            $outcome = processCourseNotification($sifDb, $delivery, $config, $uuid, $dryRun, $claimAttempted);
        } catch (\Throwable $error) {
            error_log('COURSE_NOTIFICATION_WORKER_FAILED ' . get_class($error));
            $outcome = ['exit_code' => 1, 'result' => [
                'ok' => false,
                'status' => 'ERROR',
                'error_code' => 'COURSE_NOTIFICATION_WORKER_FAILED',
                'uuid_notification' => $uuid,
                'reason' => $claimAttempted
                    ? 'DELIVERY_OUTCOME_REQUIRES_REVIEW'
                    : 'PRECLAIM_FAILED',
            ]];
        }
        $results[] = $outcome['result'];
        $exitCode = max($exitCode, $outcome['exit_code']);
        if ($outcome['exit_code'] !== 0) {
            $failed++;
            if ($claimAttempted) {
                $stopped = true;
                break;
            }
        }
        // A preclaim failure only affects this in-memory batch result.
        // Never change PENDING, NEXT_ATTEMPT_AT or create a delivery attempt.
    }

    if ($uuidRequested !== '') {
        echo json_encode($results[0], JSON_UNESCAPED_SLASHES), PHP_EOL;
    } else {
        echo json_encode([
            'ok' => $failed === 0,
            'status' => $stopped ? 'BATCH_STOPPED' : 'BATCH_COMPLETED',
            'batch_limit' => 20,
            'selected' => count($uuids),
            'processed' => count($results),
            'failed' => $failed,
            'results' => $results,
        ], JSON_UNESCAPED_SLASHES), PHP_EOL;
    }
    exit($exitCode);
} catch (\Throwable $error) {
    error_log('COURSE_NOTIFICATION_WORKER_FAILED ' . get_class($error));
    echo json_encode([
        'ok' => false,
        'status' => 'ERROR',
        'error_code' => 'COURSE_NOTIFICATION_WORKER_FAILED',
    ], JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function processCourseNotification(
    \PDO $sifDb,
    NotificationOutboxDeliveryService $delivery,
    array $config,
    string $uuid,
    bool $dryRun,
    bool &$claimAttempted
): array {
    $row = loadCourseNotification($sifDb, $uuid);
    $status = strtoupper(trim((string) ($row['STATUS'] ?? '')));
    // A CLI status query for an already terminal message is read-only.
    // It must not require SMTP credentials, WEB access or attempt another claim.
    // PENDING messages still go through the original locked claim before send.
    $terminalReasons = [
        'SENT' => 'ALREADY_SENT',
        'SENDING' => 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW',
        'FAILED' => 'FAILED_REQUIRES_REVIEW',
        'CANCELLED' => 'CANCELLED_OBSOLETE',
    ];
    if (isset($terminalReasons[$status])) {
        return ['exit_code' => 0, 'result' => [
            'ok' => true,
            'status' => $status,
            'reason' => $terminalReasons[$status],
            'uuid_notification' => $uuid,
        ]];
    }
    if ($status !== 'PENDING') {
        throw SifException::conflict('Course notification is not in a sendable state');
    }

    // The fiscal UUIDs are mandatory only on a sendable PENDING notice.
    // Historical SENT/SENDING/FAILED/CANCELLED rows can be inspected without
    // treating missing old fiscal fields as permission to send or retry.
    if (trim((string) ($row['UUID_FACTURA'] ?? '')) === ''
        || trim((string) ($row['UUID_PAYMENT'] ?? '')) === '') {
        throw SifException::conflict('Pending course notification lacks fiscal identity');
    }

    // A persisted template version is part of the immutable message contract.
    // Terminal observations remain read-only, even for historical versions.
    if (($row['TEMPLATE_VERSION'] ?? null) !== 'v1') {
        throw new RuntimeException('COURSE_NOTIFICATION_TEMPLATE_VERSION_NOT_SUPPORTED');
    }

    // A targeted status lookup of a future PENDING notice must not require
    // WEB/SMTP access or attempt a claim before the frozen due time. This is
    // only an optimistic early return; the locked claim still enforces due.
    $dueAt = trim((string) ($row['NEXT_ATTEMPT_AT'] ?? ''));
    $nowMadrid = (new \DateTimeImmutable(
        'now', new \DateTimeZone('Europe/Madrid')
    ))->format('Y-m-d H:i:s.u');
    if (!$dryRun && $dueAt !== '' && $dueAt > $nowMadrid) {
        return ['exit_code' => 0, 'result' => [
            'ok' => true,
            'status' => 'PENDING',
            'reason' => 'NOT_DUE_YET',
            'uuid_notification' => $uuid,
        ]];
    }

    // Only terminal status lookup or explicit dry-run is allowed in local/test.
    // Normalize environment before applying the DEV QA-recipient rule so that
    // mixed-case DEVELOPMENT can never bypass redirection to the QA inbox.
    $deliveryEnv = strtolower(trim((string) ($config['env'] ?? '')));
    if (!$dryRun && !in_array($deliveryEnv, ['development', 'preproduction', 'production'], true)) {
        throw new RuntimeException('COURSE_NOTIFICATION_DELIVERY_ENV_NOT_ALLOWED');
    }
    // Reuse the notification transport opt-in already enforced by the PAY
    // supplemental worker. A CLI invocation is not a release authorization.
    // Reject BEFORE opening WEB, loading PHPMailer or claiming PENDING.
    if (!$dryRun && getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1') {
        throw new RuntimeException('COURSE_NOTIFICATION_SMTP_DISABLED');
    }
    if (!$dryRun && in_array($deliveryEnv, ['preproduction', 'production'], true)
        && getenv('SIF_NOTIFICATION_ALLOW_PRODUCTION') !== '1') {
        throw new RuntimeException('COURSE_NOTIFICATION_ENV_NOT_AUTHORIZED');
    }

    // Billing contact is frozen by PAY/SIF at checkout. The academic WEB
    // email is not the payment-confirmation recipient.
    $payload = json_decode((string) $row['PAYLOAD_JSON'], true);
    if (!is_array($payload)) {
        throw SifException::conflict('Course notification payload is invalid');
    }

    $recipient = resolveRecipient($sifDb, $payload, (string) $row['RECIPIENT_HASH']);

    // Read-only inspection: validate the existing renderers but do not load
    // PHPMailer, require SMTP credentials, claim, complete or contact SMTP.
    // This observes one snapshot; it is not a locked delivery authorisation.
    if ($dryRun) {
        renderCoursePaymentHtml($payload, $recipient['name']);
        renderCoursePaymentText($payload, $recipient['name']);
        return ['exit_code' => 0, 'result' => [
            'ok' => true,
            'status' => 'DRY_RUN_READY',
            'uuid_notification' => $uuid,
            'template_code' => 'COURSE_PAYMENT_CONFIRMED',
            'template_version' => 'v1',
            'readiness_scope' => 'TEMPLATE_AND_RECIPIENT_ONLY',
            'transport_verified' => false,
            'smtp_attempted' => false,
            'delivery_attempt_created' => false,
            'document_attached' => false,
        ]];
    }

    // The outbox is not proof of money. Before claiming a PENDING email,
    // revalidate the committed SIF CHARGE against the frozen CURS receipt.
    // Dry-run deliberately stops above: it is recipient/template-only.
    assertConfirmedCourseReceipt($sifDb, $row, $payload);

    // Older PENDING notices also regain the original course dates. Resolve
    // from the ORIGINAL signed SIF intent, not from current mutable WEB.
    // The payment time is the verified Redsys date/hour matching DATA_MOVIMENT.
    // This is a read-only render context; the outbox is never changed.
    $mailEvidence = new \Prisma\Sif\Service\CoursePaymentMailEvidence();
    $mailPayload = $mailEvidence->forConfirmed(
        $sifDb, $row, $payload, $recipient['email']
    );
    // A payment confirmation email must carry its actual fiscal PDF, with
    // an acknowledged AEAT registration. WAIT states preserve PENDING and
    // never claim an SMTP delivery attempt. This is a distinct workflow
    // from the fiscal issue/AEAT and document workers.
    $attachmentGuard = new \Prisma\Sif\Service\CoursePaymentFiscalMailAttachment();
    $preparedAttachment = $attachmentGuard->prepare(
        $sifDb,
        (string) $row['UUID_FACTURA'],
        $recipient['email'],
        (string) ($config['documents']['root'] ?? '')
    );
    if (($preparedAttachment['ready'] ?? false) !== true) {
        return ['exit_code' => 0, 'result' => [
            'ok' => true,
            'status' => 'PENDING',
            'reason' => (string) ($preparedAttachment['reason'] ?? 'WAIT_FISCAL_DOCUMENT'),
            'uuid_notification' => $uuid,
        ]];
    }

    // WEB.params is read using the configured readonly legacy connection.
    // Its historical enrollment-window policy determines which original
    // campus paragraphs are applicable at the confirmed payment date.
    // An installment link is minted only after proving current payable
    // enrollment ownership and the SIF payment-source revocation gate.
    // Neither WEB nor notification_outbox is mutated by these reads.
    $mailWeb = null;
    try {
        $mailWeb = ConnectionFactory::makeLegacy($config);
    } catch (\Throwable $webAccessError) {
        // A missing optional historic registration policy must never delay
        // a legally required paid-invoice confirmation in PRE/PROD. In DEV
        // buildMailer() still requires WEB's original SMTP profile.
        error_log('COURSE_MAIL_OPTIONAL_WEB_READ_UNAVAILABLE '
            . get_class($webAccessError));
    }
    $mailPresenter = new \Prisma\Sif\Service\CoursePaymentMailPresentation();
    $mailPayload = $mailWeb instanceof \PDO
        ? $mailPresenter->enrich($sifDb, $mailWeb, $mailPayload, $deliveryEnv, hash('sha256',strtolower(trim($recipient['email']))))
        : \Prisma\Sif\Service\CoursePaymentMailPresentation::withoutWeb($mailPayload);

    // Prevalidate DEV delivery BEFORE claiming the outbox row; otherwise
    // a bad test address can leave an item stuck in ambiguous SENDING state.
    $devRecipient = null;
    if ($deliveryEnv === 'development') {
        $devRecipient = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
        if ($devRecipient === '' || filter_var($devRecipient, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($devRecipient, "\r\n") !== false) {
            throw new RuntimeException('SIF_DEV_SMTP_TEST_RECIPIENT_REQUIRED');
        }
    }

    // UC-058: prepare SMTP and render the complete message before claiming.
    // A deterministic configuration/template failure must leave PENDING intact.
    // PAY/SIF owns an independent vendored copy of PHPMailer. FTP deploys the
    // five files from sif/vendor/phpmailer into htdocs/vendor/phpmailer,
    // never within htdocs/public and without reaching across to WEB.
    $mailerDir = dirname(__DIR__) . '/vendor/phpmailer/src';
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $sourceFile) {
        if (!is_file($mailerDir . '/' . $sourceFile)) {
            throw new RuntimeException('COURSE_NOTIFICATION_PHPMAILER_NOT_DEPLOYED');
        }
        require_once $mailerDir . '/' . $sourceFile;
    }
    $mail = buildMailer($config);
    // The original realitzaPagamentAutomatic.php sends identical text and
    // subject to the student and the archive. Render ONCE from the confirmed,
    // frozen SIF receipt; keep the unchanged fiscal-PDF attachment guard.
    $rendered = \Prisma\Sif\Service\OriginalPaymentMailTemplate::course(
        $mailPayload, $recipient['name']
    );
    if ($devRecipient !== null) {
        // DEV always redirects the buyer to the configured QA mailbox.
        $mail->addAddress($devRecipient, 'Proves PrisMa');
        $mail->Subject = '[DEV] ' . $rendered['subject'];
        $original = htmlspecialchars($recipient['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mail->isHTML(true);
        $mail->Body = str_replace('<body>',
            '<body><p style="font:15px/1.6 Arial,Helvetica,sans-serif;'
                . 'color:#30343b;margin:0 0 12px 0;">'
                . '<strong>Simulació DEV · destinatari original previst:</strong> '
                . $original . '</p>', $rendered['html']);
        $mail->AltBody = 'DEV · destinatari original previst: '
            . $recipient['email'] . "\n" . $rendered['text'];
    } else {
        $mail->addAddress($recipient['email'], $recipient['name']);
        $mail->Subject = $rendered['subject'];
        $mail->isHTML(true);
        $mail->Body = $rendered['html'];
        $mail->AltBody = $rendered['text'];
    }

    // Single PHPMailer handoff and single durable outbox attempt: the same
    // payment email is also delivered to the mandatory internal resguard.
    // Non-production REAL archive BCC requires explicit private opt-in.
    // If the selected buyer inbox already IS the archive, do not duplicate.
    $archiveAddress = \Prisma\Sif\Service\PaymentResguardCopyPolicy::address(
        $deliveryEnv, true
    );
    if ($archiveAddress !== null
        && !\Prisma\Sif\Service\PaymentResguardCopyPolicy::matchesRecipient(
            $devRecipient ?? $recipient['email']
        )
        && $mail->addBCC($archiveAddress, 'Resguard Gestió PrisMa') !== true) {
        throw new RuntimeException('COURSE_ARCHIVE_BCC_UNAVAILABLE');
    }


    // Attach only the private hash-verified fiscal PDF, never a recomputed
    // invoice or a file supplied by WEB/browser. This is prepared BEFORE
    // claiming the SMTP delivery, so deterministic errors keep PENDING.
    if ($mail->addStringAttachment(
        $preparedAttachment['bytes'],
        $preparedAttachment['name'],
        'base64',
        'application/pdf'
    ) !== true) {
        throw new RuntimeException('COURSE_PAYMENT_FISCAL_PDF_ATTACH_FAILED');
    }

    // Match the payer administration/worker lock order. In DEV, when a
    // checkout link is included, do not release these locks until SMTP has
    // accepted or the attempt has been left in review.
    $invitationLocks=[];
    try {
        if ($deliveryEnv==='development' && isset($mailPayload['payment_continue_url'])) {
            $id=$payload['inscription_id']??null;
            if (!is_int($id)||$id<1) throw SifException::conflict('Missing invitation scope');
            foreach (['prisma:payment-otp:'.$id,'sif:uc014:course:'.$id] as $lock) {
                $stmt=$sifDb->prepare('SELECT GET_LOCK(?,3)');
                if (!$stmt||!$stmt->execute([$lock])||(int)$stmt->fetchColumn()!==1) {
                    throw SifException::unavailable('Payment invitation busy');
                }
                $invitationLocks[]=$lock;
            }
        }
    // From this boundary onward, a failure stops the batch conservatively.
    $claimAttempted = true;
    $claim = $delivery->claim($sifDb, $uuid, 'SMTP');
    if (($claim['should_send'] ?? false) !== true) {
        return ['exit_code' => 0, 'result' => [
            'ok' => true,
            'status' => (string) ($claim['status'] ?? 'UNKNOWN'),
            'reason' => (string) ($claim['reason'] ?? ''),
            'uuid_notification' => $uuid,
        ]];
    }

    // The preparation snapshot belongs to a PENDING row. The locked claim
    // has now committed SENDING; re-read SIF and the actual WEB contact before
    // handing anything to SMTP. A modified outbox or recipient must not
    // result in sending a stale/unauthorized email.
    //
    // This is a second optimistic validation, not a cross-DB transaction:
    // it narrows the drift window but cannot make WEB changes atomic with SMTP.
    // A definite pre-transport mismatch is terminal FAILED for manual review;
    // if completion itself fails, the ambiguous SENDING is left untouched.
    try {
        $afterClaim = loadCourseNotification($sifDb, $uuid);
        if (($afterClaim['STATUS'] ?? '') !== 'SENDING') {
            throw SifException::conflict('Claimed course notification status changed');
        }
        foreach ([
            'UUID_NOTIFICATION', 'IDEMPOTENCY_KEY', 'CORRELATION_ID',
            'TEMPLATE_CODE', 'TEMPLATE_VERSION', 'RECIPIENT_TYPE',
            'RECIPIENT_HASH', 'PAYLOAD_JSON', 'UUID_FACTURA', 'UUID_PAYMENT',
        ] as $field) {
            if ((string) ($row[$field] ?? '') !== (string) ($afterClaim[$field] ?? '')) {
                throw SifException::conflict('Course notification changed after preparation');
            }
        }
        $latestPayload = json_decode((string) $afterClaim['PAYLOAD_JSON'], true);
        if (!is_array($latestPayload)) {
            throw SifException::conflict('Claimed course notification payload is invalid');
        }
        $latestRecipient = resolveRecipient(
            $sifDb,
            $latestPayload,
            (string) $afterClaim['RECIPIENT_HASH']
        );
        if ($recipient['email'] !== $latestRecipient['email']
            || $recipient['name'] !== $latestRecipient['name']) {
            throw SifException::conflict('Course notification recipient changed before SMTP');
        }
        // The original CHARGE may change independently of the outbox row.
        // This second SIF read narrows the race before an SMTP handoff.
        assertConfirmedCourseReceipt($sifDb, $afterClaim, $latestPayload);
        // The same exact original snapshot, bank timestamp and contact must
        // still be true after the exclusive SMTP claim. Never send HTML
        // prepared from a different payment/callback than the claimed row.
        $latestMailPayload = $mailEvidence->forConfirmed(
            $sifDb, $afterClaim, $latestPayload, $latestRecipient['email']
        );
        $latestMailPayload = $mailWeb instanceof \PDO
            ? $mailPresenter->enrich(
                $sifDb, $mailWeb, $latestMailPayload, $deliveryEnv,
                hash('sha256',strtolower(trim($latestRecipient['email'])))
            )
            : \Prisma\Sif\Service\CoursePaymentMailPresentation::withoutWeb($latestMailPayload);
        // Each valid AES link has a fresh random IV: verify the *scope*,
        // current eligibility and campus decision, not byte-identical URLs.
        // A newly paid/revoked source cannot receive a stale checkout link.
        $preparedUrl = isset($mailPayload['payment_continue_url']);
        $recheckedUrl = isset($latestMailPayload['payment_continue_url']);
        $beforeLink=$mailPayload['payment_continue_url']??'';
        $afterLink=$latestMailPayload['payment_continue_url']??'';
        // Unlike a random-IV legacy locator, cp2 binds the exact journal version.
        if ((str_contains($beforeLink,'/#cp2.') || str_contains($afterLink,'/#cp2.'))
            && !hash_equals($beforeLink,$afterLink)) {
            throw SifException::conflict('Payer invitation version changed before SMTP');
        }
        unset($latestMailPayload['payment_continue_url'], $mailPayload['payment_continue_url']);
        if ($latestMailPayload !== $mailPayload || $preparedUrl !== $recheckedUrl) {
            throw SifException::conflict('Course payment email evidence or continuation eligibility changed before SMTP');
        }
        // After the durable SENDING claim, repeat the AEAT/fiscal recipient
        // and immutable PDF custody checks. A changed or missing PDF must
        // fail before SMTP and be reconciled, not silently resent.
        $latestAttachment = $attachmentGuard->prepare(
            $sifDb,
            (string) $afterClaim['UUID_FACTURA'],
            $latestRecipient['email'],
            (string) ($config['documents']['root'] ?? '')
        );
        if (($latestAttachment['ready'] ?? false) !== true
            || !hash_equals(
                (string) $preparedAttachment['sha256'],
                (string) ($latestAttachment['sha256'] ?? '')
            )) {
            throw SifException::conflict(
                'Course payment fiscal PDF or AEAT state changed before SMTP'
            );
        }
    } catch (\Throwable $preSendFailure) {
        error_log('COURSE_NOTIFICATION_POSTCLAIM_PRE_SEND_FAILED ' . get_class($preSendFailure));
        // SMTP has NOT been invoked. Reconcile the claimed delivery attempt
        // as definitively failed; no automatic retry or second send.
        $completed = $delivery->complete(
            $sifDb,
            $uuid,
            (string) $claim['uuid_delivery_attempt'],
            false,
            null,
            'PRE_SEND_CONFLICT'
        );
        return ['exit_code' => 1, 'result' => [
            'ok' => false,
            'status' => (string) $completed['status'],
            'reason' => 'PRE_SEND_CONFLICT_REQUIRES_REVIEW',
            'uuid_notification' => $uuid,
        ]];
    }

    try {
        $accepted = $mail->send();
    } catch (\Throwable $smtpFailure) {
        // Deliberately keep SENDING: after a transport exception we cannot
        // prove whether the provider accepted the message. Automatic resend
        // could duplicate an already accepted email.
        error_log('COURSE_NOTIFICATION_SMTP_AMBIGUOUS ' . get_class($smtpFailure));
        return ['exit_code' => 2, 'result' => [
            'ok' => false,
            'status' => 'SENDING',
            'reason' => 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'uuid_notification' => $uuid,
        ]];
    }

    if ($accepted !== true) {
        // SMTP handoff was attempted: false is NOT proof that the provider
        // rejected the message before accepting DATA. Treat it exactly as an
        // exception/timeout. No complete(FAILED), no automatic resend.
        error_log('COURSE_NOTIFICATION_SMTP_FALSE_AMBIGUOUS_REQUIRES_REVIEW');
        return ['exit_code' => 2, 'result' => [
            'ok' => false,
            'status' => 'SENDING',
            'reason' => 'SMTP_OUTCOME_AMBIGUOUS_REQUIRES_REVIEW',
            'uuid_notification' => $uuid,
        ]];
    }

    $providerRef = trim((string) $mail->getLastMessageID());
    $completed = $delivery->complete(
        $sifDb,
        $uuid,
        (string) $claim['uuid_delivery_attempt'],
        true,
        $providerRef !== '' ? $providerRef : null
    );

    return ['exit_code' => 0, 'result' => [
        'ok' => true,
        'uuid_notification' => $uuid,
        'status' => (string) $completed['status'],
        'template_code' => 'COURSE_PAYMENT_CONFIRMED',
        // BCC, when authorized, traveled in the SAME accepted SMTP envelope.
        // This means SMTP acknowledged it, not that a mailbox delivered it.
        'archive_copy_with_smtp' => $archiveAddress !== null,
        // Diagnostic only: no token, payer email or fiscal identifiers in
        // the operational summary. False includes paid/revoked/unavailable.
        'installment_link_included' => $preparedUrl,
    ]];
    } finally {
        foreach (array_reverse($invitationLocks) as $lock) {
            try {
                $stmt=$sifDb->prepare('SELECT RELEASE_LOCK(?)');
                if (!$stmt||!$stmt->execute([$lock])||(int)$stmt->fetchColumn()!==1) {
                    throw new RuntimeException('Invitation lock release unavailable');
                }
            } catch (\Throwable) {
                // Still attempt every release; never misreport accepted SMTP.
                error_log('COURSE_NOTIFICATION_INVITATION_LOCK_RELEASE_UNAVAILABLE');
            }
        }
    }
}

function pendingCourseNotifications(\PDO $db): array
{
    // Match NotificationOutboxDeliveryService::claim()'s due-date clock.
    // The MySQL connection may use UTC while the SIF claim gate uses Madrid.
    $nowMadrid = (new \DateTimeImmutable(
        'now', new \DateTimeZone('Europe/Madrid')
    ))->format('Y-m-d H:i:s.u');
    $stmt = $db->prepare(
        "SELECT UUID_NOTIFICATION
         FROM notification_outbox
         WHERE STATUS = 'PENDING'
           AND TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED'
           AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= ?)
         ORDER BY CREATED_AT, ID
         LIMIT 20"
    );
    $stmt->execute([$nowMadrid]);

    // Fixed bounded snapshot: a bad first PENDING cannot be selected again
    // within this invocation, and no SQL state is changed merely to skip it.
    return array_map(
        static fn ($uuid): string => (string) $uuid,
        $stmt->fetchAll(\PDO::FETCH_COLUMN)
    );
}

function loadCourseNotification(\PDO $db, string $uuid): array
{
    $stmt = $db->prepare(
        "SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, CORRELATION_ID,
                TEMPLATE_CODE, TEMPLATE_VERSION,
                RECIPIENT_TYPE, RECIPIENT_HASH, PAYLOAD_JSON,
                UUID_FACTURA, UUID_PAYMENT, STATUS, NEXT_ATTEMPT_AT
         FROM notification_outbox
         WHERE UUID_NOTIFICATION = ?"
    );
    $stmt->execute([$uuid]);
    $row = $stmt->fetch(\PDO::FETCH_ASSOC);
    if (!is_array($row)
        || (string) $row['TEMPLATE_CODE'] !== 'COURSE_PAYMENT_CONFIRMED'
        || (string) $row['RECIPIENT_TYPE'] !== 'ALUMNE'
    ) {
        throw SifException::conflict('Notification is not an executable course payment message');
    }

    return $row;
}

function resolveRecipient(\PDO $sifDb, array $payload, string $expectedHash): array
{
    // The outbox carries only a recipient hash, not a plaintext email.
    // Resolve against the immutable bank intent before SMTP; reject any
    // historical outbox record that selected academic WEB/CORREU.
    return \Prisma\Sif\Service\CoursePaymentBillingRecipient::resolveFromSif(
        $sifDb, $payload, $expectedHash
    );
}

/**
 * Read-only proof that the frozen CURS mail describes a real, confirmed
 * Redsys CHARGE. Invoice/payment creation is never performed here.
 */
function assertConfirmedCourseReceipt(\PDO $db, array $row, array $payload): void
{
    $order = $payload['ds_order'] ?? null;
    $idpag = $payload['idpag'] ?? null;
    $uuidPayment = $row['UUID_PAYMENT'] ?? null;
    if (!is_string($order)
        || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
        || !is_int($idpag) || $idpag < 1
        || !is_string($uuidPayment)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuidPayment) !== 1
        || ($row['CORRELATION_ID'] ?? null) !== 'REDSYS|' . $order
        || ($row['IDEMPOTENCY_KEY'] ?? null) !== 'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:' . $order
    ) {
        throw SifException::conflict('Course notice lacks frozen SIF payment identity');
    }

    $cents = static function (mixed $value): ?int {
        if (!is_string($value) && !is_int($value)) {
            return null; // Floating-point values cannot prove exact money.
        }
        if (preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m) !== 1) {
            return null;
        }
        return ((int) $m[1] * 100) + (int) str_pad($m[2] ?? '', 2, '0');
    };
    $amount = $cents($payload['payment_amount'] ?? null);
    if ($amount === null || $amount <= 0) {
        throw SifException::conflict('Course notice lacks exact confirmed amount');
    }

    $statement = $db->prepare(
        'SELECT TIPUS_MOVIMENT, ESTAT, DS_ORDER, IDPAG, IMPORT, METODE
         FROM payment_transaction WHERE UUID_PAYMENT = ?'
    );
    $statement->execute([$uuidPayment]);
    $charge = $statement->fetch(\PDO::FETCH_ASSOC);
    if (!is_array($charge)
        || (string) ($charge['TIPUS_MOVIMENT'] ?? '') !== 'CHARGE'
        || (string) ($charge['ESTAT'] ?? '') !== 'CONFIRMED'
        || (string) ($charge['DS_ORDER'] ?? '') !== $order
        || (string) ($charge['IDPAG'] ?? '') !== (string) $idpag
        || (string) ($charge['METODE'] ?? '') !== 'REDSYS'
        || $cents($charge['IMPORT'] ?? null) !== $amount
    ) {
        throw SifException::conflict('Course notice payment is not a matching confirmed CHARGE');
    }

    if (($payload['source_type'] ?? null) === 'USOC_ALUMNE') {
        (new \Prisma\Sif\Service\UsocStudentPaymentNoticeVerifier())->assertMatches($db, $row, $payload);
        return;
    }

    // UC-014 settles the CHARGE and its immutable fiscal link before any
    // post-commit WEB projection/outbox enqueue. Proving CHARGE alone cannot
    // establish that this course and its primary invoice own the receipt.
    // This SELECT neither issues an invoice nor alters fiscal persistence.
    $inscriptionId = $payload['inscription_id'] ?? null;
    $uuidFactura = $row['UUID_FACTURA'] ?? null;
    if (!is_int($inscriptionId) || $inscriptionId < 1
        || !is_string($uuidFactura)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuidFactura) !== 1
    ) {
        throw SifException::conflict('Course notice has no frozen fiscal ownership identity');
    }

    $linkStatement = $db->prepare(
        'SELECT ID_INSC, IDPAG, UUID_FACTURA, UUID_PAYMENT, IMPORT
         FROM course_payment_fiscal_link WHERE DS_ORDER = ?'
    );
    $linkStatement->execute([$order]);
    $link = $linkStatement->fetch(\PDO::FETCH_ASSOC);
    if (!is_array($link)
        || (string) ($link['ID_INSC'] ?? '') !== (string) $inscriptionId
        || (string) ($link['IDPAG'] ?? '') !== (string) $idpag
        || (string) ($link['UUID_FACTURA'] ?? '') !== $uuidFactura
        || (string) ($link['UUID_PAYMENT'] ?? '') !== $uuidPayment
        || $cents($link['IMPORT'] ?? null) !== $amount
    ) {
        throw SifException::conflict('Course notice lacks matching immutable fiscal receipt ownership');
    }
}

function buildMailer(array $config): PHPMailer
{
    if (in_array(($config['env'] ?? ''), ['development', 'preproduction'], true)) {
        // The original CURS payment email does not store SMTP credentials
        // in the runtime INI: WEB_DEV.params has the active, dated profile.
        // Fail closed on missing/overlapping credentials; no fallback to
        // mutable academic email, production WEB or untrusted request data.
        $web = ConnectionFactory::makeLegacy($config);
        $smtp = (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
            ->resolve($web, (string)getenv('SIF_ENV'));
        unset($web);
        $host = $smtp['host'];
        $port = $smtp['port'];
        $username = $smtp['username'];
        $password = $smtp['password'];
        $fromEmail = $smtp['from_email'];
        $fromName = $smtp['from_name'];
        $replyTo = $smtp['reply_to'];
        $security = $smtp['security'];
    } else {
        // PRE/PROD keep the existing explicit/private transport policy until
        // a separately approved migration of their credential source.
        $host = trim((string) getenv('SIF_SMTP_HOST'));
        $port = (int) (getenv('SIF_SMTP_PORT') ?: 587);
        $username = trim((string) getenv('SIF_SMTP_USERNAME'));
        $password = (string) getenv('SIF_SMTP_PASSWORD');
        $fromEmail = trim((string) getenv('SIF_SMTP_FROM_EMAIL'));
        $fromName = trim((string) (getenv('SIF_SMTP_FROM_NAME') ?: 'Secretaria PrisMa'));
        $replyTo = trim((string) (getenv('SIF_SMTP_REPLY_TO') ?: $fromEmail));
        $security = trim((string) (getenv('SIF_SMTP_ENCRYPTION') ?: 'tls'));
    }

    if ($host === '' || $port < 1 || $port > 65535 || $username === ''
        || $password === '' || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false
    ) {
        throw new RuntimeException('SIF_SMTP_NOT_CONFIGURED');
    }

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->Port = $port;
    $mail->SMTPAuth = true;
    $mail->Username = $username;
    $mail->Password = $password;
    $mail->SMTPSecure = $security;
    $mail->Timeout = 15;
    $mail->setFrom($fromEmail, $fromName);
    $mail->addReplyTo($replyTo, $fromName);

    return $mail;
}

function renderCoursePaymentHtml(array $payload, string $recipientName): string
{
    return \Prisma\Sif\Service\OriginalPaymentMailTemplate::course(
        $payload, $recipientName
    )['html'];
}

function renderCoursePaymentText(array $payload, string $recipientName): string
{
    return \Prisma\Sif\Service\OriginalPaymentMailTemplate::course(
        $payload, $recipientName
    )['text'];
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
