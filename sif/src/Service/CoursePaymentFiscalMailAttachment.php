<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014/049/058. Payment email is allowed to leave the outbox only when
 * its existing invoice has an acknowledged registration (or proven, never-attempted
 * transitional issuance while AEAT is explicitly paused) and its
 * original immutable fiscal PDF is present and hash-verified in private custody.
 *
 * Do not create or send anything here. Not-ready is a read-only PENDING result.
 * Errors/ambiguous documents fail closed; no provisional PDF or invoice replay.
 */
final class CoursePaymentFiscalMailAttachment
{
    /**
     * @return array{ready:bool,reason:string}|array{ready:bool,name:string,bytes:string,sha256:string}
     */
    public function prepare(\PDO $sif, string $invoiceUuid, string $email, string $documentRoot): array
    {
        if ($sif->inTransaction()) {
            throw SifException::conflict('Course fiscal mail requires committed SIF reads');
        }
        $uuid = strtolower(trim($invoiceUuid));
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid) !== 1) {
            throw SifException::validation('Course invoice mail UUID invalid');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::validation('Course invoice mail address invalid');
        }

        $stmt = $sif->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA, ESTAT_AEAT
             FROM factura WHERE UUID_FACTURA = ?'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
            throw SifException::unavailable('Course invoice mail status lookup unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::conflict('Course invoice mail invoice missing or ambiguous');
        }
        $invoice = $rows[0];
        if (($invoice['ESTAT_FACTURA'] ?? null) !== 'ISSUED') {
            throw SifException::conflict('Course mail invoice is not fiscally issued');
        }
        $aeat = strtoupper(trim((string) ($invoice['ESTAT_AEAT'] ?? '')));
        // AEAT has registered both statuses. ACCEPTED_WITH_ERRORS still
        // requires fiscal subsanation, but must not withhold the already
        // confirmed payment receipt and verified, immutable invoice PDF.
        // REJECTED / REVIEW and historical/attempted PENDING remain blocked.
        if (!self::isAeatRegistered($aeat) && !self::canDeliverDuringPause($sif, $uuid, $aeat)) {
            return ['ready' => false, 'reason' => self::aeatHoldReason($aeat)];
        }

        $stmt = $sif->prepare(
            "SELECT STORAGE_REF, PATH_FITXER, HASH_FITXER
             FROM factura_documents
             WHERE UUID_FACTURA = ? AND TIPUS = 'PDF' AND ESTAT = 'READY'
             ORDER BY ID DESC LIMIT 2"
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
            throw SifException::unavailable('Course invoice PDF lookup unavailable');
        }
        $documents = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($documents) || count($documents) > 1) {
            throw SifException::conflict('Course invoice has ambiguous verified PDF custody');
        }
        if ($documents === []) {
            return ['ready' => false, 'reason' => 'WAIT_PDF'];
        }
        $document = $documents[0];
        $ref = $document['STORAGE_REF'] ?? null;
        $legacy = $document['PATH_FITXER'] ?? null;
        $hash = $document['HASH_FITXER'] ?? null;
        if ($ref !== null && !is_string($ref)) {
            throw SifException::conflict('Course PDF custody reference invalid');
        }
        $path = is_string($ref) && trim($ref) !== '' ? $ref : $legacy;
        if (!is_string($path) || trim($path) === ''
            || !is_string($hash)
            || preg_match('/^[a-f0-9]{64}$/iD', trim($hash)) !== 1) {
            throw SifException::conflict('Course PDF custody proof incomplete');
        }

        // A billing email is not automatically evidence of the immutable
        // legal recipient: verify fiscal ALTA, invoice current fields and email.
        (new Uc049FiscalAttachmentRecipientGuard())->assertCanAttach($sif, $uuid, $email);
        $bytes = (new PrivateDocumentStore($documentRoot))->readVerified($path, $hash);
        if (!str_starts_with($bytes, '%PDF-')
            || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
            throw SifException::conflict('Course PDF attachment has invalid PDF structure');
        }

        $visible = trim((string) ($invoice['NUM_VISIBLE'] ?? ''));
        if ($visible === '' || strlen($visible) > 80) {
            throw SifException::conflict('Course PDF invoice number unavailable');
        }
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', $visible);
        if (!is_string($safeName) || $safeName === '') {
            throw SifException::conflict('Course PDF filename unavailable');
        }

        return [
            'ready' => true,
            'name' => 'factura-' . $safeName . '.pdf',
            'bytes' => $bytes,
            'sha256' => strtolower(trim($hash)),
        ];
    }

    /**
     * Read-only, fail-closed exception for new transitional invoices.
     * Never treat an old pending, rejected, uncertain or previously attempted
     * submission as registered. The immutable ALTA marker and current pause
     * are separate from QR policy. Existing recipient/custody gates still run.
     */
    public static function canDeliverDuringPause(\PDO $db, string $uuid, string $status): bool
    {
        if ($status !== 'PENDING' || FiscalRuntimeFlags::aeatEnabled()) {
            return false;
        }
        $frozen = (new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db, $uuid);
        if (($frozen['invoice']['invoice_status'] ?? null) !== 'ISSUED'
            || ($frozen['invoice']['aeat_status'] ?? null) !== 'PENDING'
            || ($frozen['payload']['aeat_send_enabled_at_issue'] ?? null) !== false) {
            return false;
        }
        $stmt = $db->prepare(
            "SELECT q.STATUS, q.ATTEMPTS, q.LOCKED_AT,
                    (SELECT COUNT(*) FROM aeat_submission_attempt a WHERE a.FISCAL_QUEUE_ID = q.ID) AS PRIOR_ATTEMPTS,
                    (SELECT COUNT(*) FROM factura_registres r WHERE r.UUID_FACTURA = q.UUID_FACTURA) AS RECORD_COUNT
             FROM fiscal_queue q WHERE q.UUID_FACTURA = ? ORDER BY q.ID LIMIT 2"
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$uuid])) {
            throw SifException::unavailable('Transitional fiscal mail queue proof unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows) && self::isNeverAttemptedQueue($rows);
    }

    /** Pure queue predicate; missing/null/ambiguous evidence is never accepted. */
    public static function isNeverAttemptedQueue(array $rows): bool
    {
        if (count($rows) !== 1 || !is_array($rows[0] ?? null)) {
            return false;
        }
        $row = $rows[0];
        return ($row['STATUS'] ?? null) === 'PENDING'
            && in_array($row['ATTEMPTS'] ?? null, [0, '0'], true)
            && in_array($row['PRIOR_ATTEMPTS'] ?? null, [0, '0'], true)
            && in_array($row['RECORD_COUNT'] ?? null, [1, '1'], true)
            && array_key_exists('LOCKED_AT', $row) && $row['LOCKED_AT'] === null;
    }

    /**
     * Successful AEAT registration status, distinct from clean fiscal data.
     * An accepted-with-errors record is still a registered record; its
     * incident/subsanation workflow continues independently of SMTP.
     */
    public static function isAeatRegistered(string $status): bool
    {
        return in_array(
            strtoupper(trim($status)),
            ['ACCEPTED', 'ACCEPTED_WITH_ERRORS'],
            true
        );
    }

    public static function aeatHoldReason(string $status): string
    {
        // A registered invoice must never be labelled as a blocked mail.
        if (self::isAeatRegistered($status)) {
            throw new \LogicException('An AEAT-registered invoice has no mail hold reason');
        }
        return match (strtoupper(trim($status))) {
            'PENDING', 'QUEUED', 'RETRY', 'PROCESSING' => 'WAIT_AEAT',
            'REJECTED', 'REVIEW', 'DEAD_LETTER',
            'ERROR', 'NO_VERIFACTU' => 'REVIEW_AEAT',
            default => 'REVIEW_AEAT',
        };
    }
}
