<?php

declare(strict_types=1);

/**
 * Comvive no-argument, DEV-only SMTP worker for PACK/GRUP payment receipts.
 *
 * - Credentials: original WEB_DEV.params/autentificacioPagament through the
 *   same CoursePaymentLegacySmtpProfile already used by CURS.
 * - DEV recipients are redirected to QA; PRE/PROD REGAL require explicit authorization.
 * - Scope: PACK/GRUP normally; REGAL only through its exact named cron alias.
 *   Never claims CURS or UC049.
 * - Delivery: canonical idempotent private notification outbox worker.
 * - This script never mutates payment, invoice, AEAT or PDF queues.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) {
    if (PHP_SAPI !== 'cli') {
        http_response_code(404);
    } else {
        fwrite(STDERR, "RECEIPT_MAIL_CLI_NO_ARGUMENTS_ONLY\n");
    }
    exit(1);
}

$root = dirname(__DIR__);
// The only additional scope is selected by the exact private cron alias,
// not an argument, environment-controlled filename, or HTTP parameter.
$giftAlias = $root . '/scripts/cron/correus-confirmacio-pagament-regal.php';
$entry = $_SERVER['SCRIPT_FILENAME'] ?? '';
$isGift = is_file($giftAlias) && !is_link($giftAlias)
    && is_string($entry) && $entry !== ''
    && realpath($entry) === realpath($giftAlias);
$role = $isGift ? 'GIFT_SMTP_QA' : 'RECEIPT_SMTP_QA';
$recorder = null;
$armed = false;
try {
    require_once $root . '/src/Service/PostPaymentCronResultRecorder.php';
    $recorder = \Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
    $config = require $root . '/config/sif.php';
    $productionGift = $isGift && ($config['env'] ?? null) === 'production' && getenv('SIF_ENV') === 'production';
    require_once $root . '/src/autoload.php';
    $policy = \Prisma\Sif\Service\TransitionalCronEnvironment::class;
    $env = $policy::environment($config);
    $productionReceipt = !$isGift && $env === 'production';
    if ($productionReceipt && !$policy::productionMailReady('RECEIPT')) {
        $recorder::blocked($root, $role, 'RECEIPT_PROD_DISABLED'); exit(0);
    }
    if (!$productionGift && !$productionReceipt && !in_array($env, ['development','preproduction'], true)) {
        throw new \RuntimeException('DEV_ONLY');
    }
    if ($isGift ? getenv('SIF_POSTPAYMENT_GIFT_SMTP_ENABLED') !== '1'
        : (!$productionReceipt && getenv('SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED') !== '1')) {
        $recorder::blocked($root, $role, $isGift ? 'GIFT_SMTP_DISABLED' : 'RECEIPT_SMTP_DEV_DISABLED');
        exit(0);
    }
    // The QA recipient policy is a SIF class: register its autoloader first.
    // Keep every SMTP/recipient gate and the no-arguments CLI fence intact.
    require_once $root . '/src/autoload.php';
    if ($isGift && !\Prisma\Sif\Service\PrivatePaymentNotificationWorker::giftSmtpReady()) {
        $recorder::blocked($root, $role, 'GIFT_SMTP_NOT_READY');
        exit(1);
    }
    $qa = trim((string) getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
    if (getenv('SIF_NOTIFICATION_SMTP_ENABLED') !== '1'
        || (!$productionGift && !$productionReceipt && !\Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady())
        || (getenv('SIF_ENV') === 'development' && strpbrk($qa, "\r\n\0") !== false)) {
        $recorder::blocked($root, $role, 'RECEIPT_SMTP_QA_NOT_READY');
        exit(1);
    }

    if ($productionReceipt) { $policy::assertTransitional($config); $policy::assertDatabases($config,true); }
    $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    // DB name, date range and uniqueness of original WEB params are verified
    // inside this server-owned resolver. Only the exact REGAL alias may opt into PROD.
    $smtp = (new \Prisma\Sif\Service\CoursePaymentLegacySmtpProfile())
        ->resolve($web, (string)getenv('SIF_ENV'), false, $productionGift, false, $productionReceipt ? 'RECEIPT' : null);
    $smtp['env'] = (string)getenv('SIF_ENV');
    $smtp['dev_test_recipient'] = $qa;
    $smtp['gift_receipt_scope'] = $isGift;
    $transport = new \Prisma\Sif\Service\NotificationPhpMailerTransport($smtp);

    // Required private heartbeat BEFORE outbox enumeration, claim or SMTP.
    if (!$recorder::arm($root, $role)) {
        throw new \RuntimeException('Private receipt SMTP recorder unavailable');
    }
    $armed = true;

    $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
    if ($productionGift) {
        $schema = $sif->query('SELECT DATABASE()');
        if (!$schema instanceof \PDOStatement || $schema->fetchColumn() !== 'factures') {
            throw new \RuntimeException('REGAL production SIF database mismatch');
        }
    }
    $codes = $isGift
        ? \Prisma\Sif\Service\PrivatePaymentNotificationWorker::GIFT_RECEIPT_CODES
        : \Prisma\Sif\Service\PrivatePaymentNotificationWorker::PAYMENT_RECEIPT_CODES;
    $worker = new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationMailComposer(),
        $transport,
        $codes
    );
    $results = $worker->runBatch(
        $sif, $web, (string) ($config['documents']['root'] ?? ''), 20, true
    );

    $sent = 0;
    $archiveCopies = 0;
    $waiting = 0;
    $review = 0;
    foreach ($results as $result) {
        $status = is_array($result) ? ($result['status'] ?? null) : null;
        if ($status === 'SENT' && ($result['sent'] ?? null) === true) {
            ++$sent;
            if (($result['archive_copy_with_smtp'] ?? null) === true) ++$archiveCopies;
        } elseif (in_array($status, ['WAIT_DOCUMENT', 'WAIT_SETTLEMENT', 'NOT_DUE', 'WAIT_AEAT'], true)
            && ($result['sent'] ?? null) === false) {
            ++$waiting;
        } else {
            ++$review;
        }
    }

    // A selected=0 report is not proof that no notifications exist. A
    // document-waiting PENDING row can have NEXT_ATTEMPT_AT in the future;
    // expose that safely, and never conceal a FAILED/SENDING ambiguity.
    $safeSqlCodes = implode(', ', array_map(
        static fn (string $code): string => "'" . $code . "'", $codes
    ));
    $sql = "SELECT STATUS, COUNT(*) AS TOTAL,
                   SUM(CASE WHEN STATUS = 'PENDING' AND NEXT_ATTEMPT_AT > ? THEN 1 ELSE 0 END) AS DEFERRED
              FROM notification_outbox
             WHERE TEMPLATE_CODE IN (" . $safeSqlCodes . ")
               AND STATUS IN ('PENDING', 'SENDING', 'FAILED')
             GROUP BY STATUS";
    $statusQuery = $sif->prepare($sql);
    $nowMadrid = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))
        ->format('Y-m-d H:i:s.u');
    if (!$statusQuery instanceof \PDOStatement || !$statusQuery->execute([$nowMadrid])) {
        throw new \RuntimeException('Receipt mail backlog cannot be inspected');
    }
    $backlog = ['pending' => 0, 'deferred' => 0, 'inflight' => 0, 'failed_existing' => 0];
    $rows = $statusQuery->fetchAll(\PDO::FETCH_ASSOC);
    if (!is_array($rows) || !in_array($statusQuery->errorCode(), ['00000', '02000'], true)) {
        throw new \RuntimeException('Receipt mail backlog fetch failed');
    }
    foreach ($rows as $row) {
        $total = (int) ($row['TOTAL'] ?? 0);
        if ($total < 0) throw new \RuntimeException('Invalid receipt mail backlog result');
        switch ($row['STATUS'] ?? '') {
            case 'PENDING':
                $backlog['pending'] += $total;
                $backlog['deferred'] += (int) ($row['DEFERRED'] ?? 0);
                break;
            case 'SENDING': $backlog['inflight'] += $total; break;
            case 'FAILED': $backlog['failed_existing'] += $total; break;
        }
    }
    $review += $backlog['inflight'] + $backlog['failed_existing'];
    // The existing REGAL cron runs the fiscal phase only after processing
    // and measuring the original commercial queue. A fiscal failure cannot
    // roll back a commercial receipt, and PACK/GRUP never enters this phase.
    $fiscal = ['fiscal_scanned'=>0,'fiscal_enqueued'=>0,'fiscal_waiting'=>0,
        'fiscal_buyer_scope'=>0,'fiscal_review'=>0,'fiscal_blocked'=>0,
        'fiscal_selected'=>0,'fiscal_sent'=>0,'fiscal_pending'=>0,
        'fiscal_inflight'=>0,'fiscal_failed_existing'=>0];
    if ($isGift && \Prisma\Sif\Service\GiftFiscalDeliveryProducer::enabled()) {
        $documentRoot=(string)($config['documents']['root']??'');
        try {
            $sweep=(new \Prisma\Sif\Service\GiftFiscalDeliverySweep())->run(
                \Prisma\Sif\Database\ConnectionFactory::make($config),
                static fn(): \PDO=>\Prisma\Sif\Database\ConnectionFactory::make($config),
                $root,$documentRoot,20
            );
            foreach ($sweep as $key=>$value) $fiscal['fiscal_'.$key]=$value;
        } catch (\Throwable) {
            ++$fiscal['fiscal_review'];
        }
        // Recover already-enqueued messages even if discovery failed. Fresh
        // PDO avoids inheriting a failed scan/producer transaction or lock.
        try {
            $fiscalWorker=new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
                new \Prisma\Sif\Service\NotificationOutboxDeliveryService(new \Prisma\Sif\Domain\UuidGenerator()),
                new \Prisma\Sif\Service\NotificationMailComposer(),
                $transport,\Prisma\Sif\Service\PrivatePaymentNotificationWorker::GIFT_FISCAL_CODES
            );
            $fiscalDb=\Prisma\Sif\Database\ConnectionFactory::make($config);
            $fiscalResults=$fiscalWorker->runBatch($fiscalDb,$web,$documentRoot,20,true);
            $fiscal['fiscal_selected']=count($fiscalResults);
            // No pending or ambiguous fiscal row disappears from reporting
            // merely because the delivery batch did not select it.
            $fiscalBacklog=$fiscalDb->prepare("SELECT STATUS, COUNT(*) AS TOTAL
                FROM notification_outbox WHERE TEMPLATE_CODE=?
                AND STATUS IN ('PENDING','SENDING','FAILED') GROUP BY STATUS");
            if (!$fiscalBacklog || !$fiscalBacklog->execute([\Prisma\Sif\Service\GiftFiscalDeliveryPlanner::TEMPLATE])) {
                throw new \RuntimeException('Fiscal backlog unavailable');
            }
            $fiscalRows=$fiscalBacklog->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($fiscalRows) || !in_array($fiscalBacklog->errorCode(),['00000','02000'],true)) {
                throw new \RuntimeException('Fiscal backlog fetch failed');
            }
            foreach ($fiscalRows as $item) {
                $bucket=match ($item['STATUS']??null) {
                    'PENDING'=>'fiscal_pending','SENDING'=>'fiscal_inflight',
                    'FAILED'=>'fiscal_failed_existing',default=>null,
                };
                $raw=$item['TOTAL']??null;
                if ($bucket===null || (!is_int($raw)&&!is_string($raw))
                    || preg_match('/^(?:0|[1-9][0-9]*)$/D',(string)$raw)!==1) {
                    throw new \RuntimeException('Fiscal backlog invalid');
                }
                $fiscal[$bucket]=(int)$raw;
            }
            foreach ($fiscalResults as $item) {
                if (($item['status']??null)==='SENT' && ($item['sent']??null)===true) {
                    ++$fiscal['fiscal_sent'];
                } elseif (in_array($item['status']??null,['WAIT_DOCUMENT','NOT_DUE','WAIT_AEAT'],true)) {
                    ++$fiscal['fiscal_waiting'];
                } else {
                    ++$fiscal['fiscal_review'];
                }
            }
        } catch (\Throwable) {
            ++$fiscal['fiscal_review'];
        }
    }
    $review += $fiscal['fiscal_review'] + $fiscal['fiscal_blocked']
        + $fiscal['fiscal_inflight'] + $fiscal['fiscal_failed_existing'];
    $status = $review !== 0 ? 'BATCH_REVIEW'
        : ($backlog['pending'] > 0 && $sent === 0 ? 'BATCH_DEFERRED' : 'BATCH_COMPLETED');
    echo json_encode([
        'ok' => $review === 0,
        'status' => $status,
        'selected' => count($results),
        'processed' => $sent,
        'archive_copies' => $archiveCopies,
        'failed' => $review,
        'not_sent' => $waiting,
        'pending' => $backlog['pending'],
        'deferred' => $backlog['deferred'],
        'inflight' => $backlog['inflight'],
        'failed_existing' => $backlog['failed_existing'],
    ] + ($isGift ? $fiscal : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($review === 0 ? 0 : 1);
} catch (\Throwable) {
    if (!$armed && $recorder !== null) {
        $recorder::blocked($root, $role, 'RECEIPT_SMTP_SETUP_FAILED');
    }
    if ($armed) {
        echo json_encode([
            'ok' => false,
            'status' => 'BATCH_REVIEW',
            'error_stage' => 'RECEIPT_SMTP_WORKER',
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    }
    fwrite(STDERR, "POSTPAYMENT_RECEIPT_SMTP_BLOCKED_OR_FAILED\n");
    exit(1);
}
