<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/**
 * Reconciles issued CURS invoices with AEAT + immutable PDF and stages ONE
 * separate fiscal email for a matched invoice-bound contact. Never sends SMTP,
 * emits invoices, mutates Redsys or requeues an existing uncertain delivery.
 *
 * No automatic mail to a different company/fiscal recipient: UC049's signed
 * operator flow must handle those cases.
 */
final class CourseFiscalInvoiceOutboxPlanner
{
    public function __construct(
        private ?NotificationOutboxRepository $outbox = null,
        private ?AeatInvoiceDeliveryGate $aeat = null
    ) {
        $this->outbox ??= new NotificationOutboxRepository(new UuidGenerator());
        $this->aeat ??= new AeatInvoiceDeliveryGate();
    }

    /** @return array<string, int|bool|string> */
    public function run(\PDO $db, int $limit = 20, bool $dryRun = true): array
    {
        if ($limit < 1 || $limit > 50 || $db->inTransaction()
            || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::validation('Course invoice delivery planner requires safe autocommit and limit 1..50');
        }
        // All candidates have exactly one immutable fiscal invoice and a
        // documented CURS receipt source. Earliest receipt owns invoice mail;
        // later instalments cannot generate a second delivery.
        $sql = "SELECT n.UUID_NOTIFICATION AS SOURCE_NOTIFICATION,
                       n.UUID_FACTURA, n.UUID_PAYMENT,
                       n.RECIPIENT_HASH AS SOURCE_RECIPIENT_HASH,
                       JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.recipient_resolution')) AS SOURCE_RECIPIENT_RESOLUTION,
                       JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.source_type')) AS SOURCE_KIND,
                       JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.ds_order')) AS SOURCE_ORDER,
                       f.BILLING_EMAIL, f.NUM_VISIBLE,
                       fd.ID AS DOCUMENT_ID, fd.HASH_FITXER AS DOCUMENT_HASH
                FROM notification_outbox n
                JOIN factura f ON f.UUID_FACTURA = n.UUID_FACTURA
                JOIN payment_transaction p ON p.UUID_PAYMENT = n.UUID_PAYMENT
                  AND p.TIPUS_MOVIMENT = 'CHARGE' AND p.ESTAT = 'CONFIRMED'
                JOIN factura_documents fd ON fd.ID = (
                    SELECT d.ID FROM factura_documents d
                    WHERE d.UUID_FACTURA = f.UUID_FACTURA AND d.TIPUS = 'PDF'
                      AND d.ESTAT = 'READY' ORDER BY d.ID DESC LIMIT 1
                )
                WHERE n.TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED'
                  AND f.ESTAT_FACTURA = 'ISSUED' AND f.ESTAT_AEAT = 'ACCEPTED'
                  AND EXISTS (
                      SELECT 1 FROM payment_allocation pa
                      WHERE pa.UUID_PAYMENT = n.UUID_PAYMENT
                        AND pa.UUID_FACTURA = n.UUID_FACTURA
                  )
                  AND EXISTS (
                      SELECT 1 FROM course_payment_fiscal_link cfl
                      WHERE cfl.DS_ORDER = JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON, '$.ds_order'))
                        AND cfl.UUID_PAYMENT = n.UUID_PAYMENT
                        AND cfl.UUID_FACTURA = n.UUID_FACTURA
                  )
                  AND n.ID = (
                      SELECT MIN(firstn.ID) FROM notification_outbox firstn
                      WHERE firstn.UUID_FACTURA = n.UUID_FACTURA
                        AND firstn.TEMPLATE_CODE = 'COURSE_PAYMENT_CONFIRMED'
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM notification_outbox prior
                      WHERE prior.IDEMPOTENCY_KEY = CONCAT('COURSE_FISCAL_INVOICE|FACTURA:', f.UUID_FACTURA)
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM notification_outbox manual
                      WHERE manual.UUID_FACTURA = f.UUID_FACTURA
                        AND manual.TEMPLATE_CODE = 'UC049_FISCAL_INVOICE'
                  )
                ORDER BY n.ID ASC LIMIT " . $limit;
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || $stmt->execute() !== true) {
            throw SifException::unavailable('Course invoice delivery candidate selection failed');
        }
        $candidates = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($candidates) || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::unavailable('Course invoice delivery candidates unavailable');
        }
        $counts = [
            'scanned' => 0, 'eligible' => 0, 'queued' => 0,
            'recipient_review' => 0, 'aeat_review' => 0, 'pdf_review' => 0,
        ];
        foreach ($candidates as $candidate) {
            ++$counts['scanned'];
            $uuid = strtolower((string) ($candidate['UUID_FACTURA'] ?? ''));
            $mail = strtolower(trim((string) ($candidate['BILLING_EMAIL'] ?? '')));
            $hash = filter_var($mail, FILTER_VALIDATE_EMAIL) !== false
                ? hash('sha256', $mail) : '';
            $sourceOrder = (string) ($candidate['SOURCE_ORDER'] ?? '');
            // Main/UC-058 canonically resolves the payment email from PAY's
            // frozen billing confirmation, never from WEB.inscripcions.CORREU.
            // Old pending notices with LEGACY_INSCRIPTION_EMAIL_HASH are not
            // safe sources for automatic fiscal attachment.
            $sourceRecipientHash = strtolower((string) ($candidate['SOURCE_RECIPIENT_HASH'] ?? ''));
            if ($hash === ''
                || ($candidate['SOURCE_RECIPIENT_RESOLUTION'] ?? null) !== 'FROZEN_PAY_BILLING_EMAIL_HASH'
                || ($candidate['SOURCE_KIND'] ?? null) !== 'CURS'
                || preg_match('/^[a-f0-9]{64}$/D', $sourceRecipientHash) !== 1
                || !hash_equals($hash, $sourceRecipientHash)
                || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $sourceOrder) !== 1) {
                ++$counts['recipient_review'];
                continue;
            }
            $status = $this->aeat->inspect($db, $uuid);
            if ($status['ready'] !== true) {
                ++$counts['aeat_review'];
                continue;
            }
            $docId = filter_var($candidate['DOCUMENT_ID'] ?? null, FILTER_VALIDATE_INT);
            $sha = strtolower(trim((string) ($candidate['DOCUMENT_HASH'] ?? '')));
            if (!is_int($docId) || $docId < 1
                || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1) {
                ++$counts['pdf_review'];
                continue;
            }
            // Prevent an ALUMNE receipt being mistaken for authorization to
            // send another person's invoice, including enterprise invoices.
            try {
                (new Uc049FiscalAttachmentRecipientGuard())->assertCanAttach($db, $uuid, $mail);
                // The email must come from the original trusted fiscal checkout,
                // not the academic recipient hash of the payment receipt.
                (new CourseFiscalCheckoutContactGuard())->assertConfirmed($db, $sourceOrder, $uuid, $mail);
            } catch (SifException) {
                ++$counts['recipient_review'];
                continue;
            }
            $source = (string) ($candidate['SOURCE_NOTIFICATION'] ?? '');
            $payment = (string) ($candidate['UUID_PAYMENT'] ?? '');
            if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $source) !== 1
                || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $payment) !== 1) {
                ++$counts['recipient_review'];
                continue;
            }
            ++$counts['eligible'];
            if ($dryRun) continue;

            $key = 'COURSE_FISCAL_INVOICE|FACTURA:' . $uuid;
            $message = [
                'idempotency_key' => $key,
                'template_code' => 'COURSE_FISCAL_INVOICE_READY',
                'template_version' => 'v1',
                'recipient_type' => 'FISCAL_CONTACT',
                'recipient_hash' => $hash,
                'uuid_factura' => $uuid,
                'uuid_payment' => $payment,
                'correlation_id' => $key,
                'payload' => [
                    'purpose' => 'COURSE_FISCAL_INVOICE_READY',
                    'invoice_uuid' => $uuid,
                    'source_notification_uuid' => $source,
                    'source_payment_uuid' => $payment,
                    'source_ds_order' => $sourceOrder,
                    'document_id' => $docId,
                    'document_sha256' => $sha,
                ],
            ];
            if ($db->beginTransaction() !== true) {
                throw SifException::unavailable('Course invoice email enqueue BEGIN failed');
            }
            try {
                // UQ IDEMPOTENCY_KEY protects concurrent cron runs; it cannot
                // overwrite an existing mail or replay an SMTP-uncertain SENDING.
                $result = $this->outbox->enqueue($db, $message);
                if ($db->commit() !== true) {
                    throw SifException::unavailable('Course invoice email enqueue COMMIT failed');
                }
                if (($result['idempotency_reused'] ?? false) !== true) {
                    ++$counts['queued'];
                }
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
        }
        return [
            'ok' => true,
            'read_only' => $dryRun,
            'operation' => $dryRun ? 'PREFLIGHT' : 'ENQUEUE',
        ] + $counts;
    }
}
