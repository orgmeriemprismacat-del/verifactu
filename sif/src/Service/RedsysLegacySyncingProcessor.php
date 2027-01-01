<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

final class RedsysLegacySyncingProcessor implements RedsysJobProcessor
{
    public function __construct(
        private RedsysJobProcessor $inner,
        private \PDO $legacyDb,
        private LegacySyncService $legacySync,
        private ?CourseLegacyPaymentSyncService $coursePaymentSync = null,
        private ?CoursePaymentNotificationService $courseNotifications = null,
        private ?\PDO $summaryWriterDb = null
    ) {
    }

    public function process(\PDO $sifDb, array $job): array
    {
        return (new RedsysCancellationCallbackFence())->run(
            $this->legacyDb, $job, fn (): array => $this->processWithProjection($sifDb, $job), $sifDb
        );
    }

    private function processWithProjection(\PDO $sifDb, array $job): array
    {
        $result = $this->inner->process($sifDb, $job);
        $this->assertJournalWriterReady($sifDb, $job, $result);

        if (strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? ''))) === 'INVOICE_COLLECTION') {
            if (($result['no_new_invoice']??null)!==true||!is_array($result['invoice_collection_idpags']??null))throw SifException::conflict('Missing invoice collection projection scope');
            if(($result['invoice_collection_kind']??null)===GiftInvoiceLinkScope::KIND){
                // REGAL has no enrollment balance. UC047 is the sole
                // postcommit WEB summary owner; never project into PAGAMENT.
                $result['legacy_sync_executed']=false;
                $this->maybeProjectSummary($sifDb,$result);
                return $result;
            }
            if(($result['invoice_collection_kind']??null)===UsocEntityInvoiceLinkScope::KIND){
                // The entity charge is not a student's enrollment fund or WEB PAGAMENT.
                $result['legacy_sync_executed']=false;
                $result['entity_case_reconciled']=true;
                return $result;
            }
            if(in_array($result['invoice_collection_kind']??null,['PACK','GRUP'],true)){
                $result['legacy_invoice_collection_sync']=(new SharedReceiptLegacyProjectionService())->sync($sifDb,$this->legacyDb,$result['shared_invoice_collection']);
                $result['legacy_sync_executed']=true;$this->maybeProjectSummary($sifDb,$result);return $result;
            }
            $result['legacy_invoice_collection_sync']=(new OrdinaryEnrollmentPaymentProjection())->sync($sifDb,$this->legacyDb,$result['uuid_factura'],$result['invoice_collection_idpags']);
            $result['legacy_sync_executed']=true;
            $this->maybeProjectSummary($sifDb,$result);
            return $result;
        }
        if (strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? ''))) === 'WITHDRAWN_COURSE_DEBT') {
            // Only after the SIF atomic CHARGE + fund commit. Failure leaves
            // the worker retryable; the receipt replays without another F1.
            $snapshot = json_decode((string) ($job['SNAPSHOT_JSON'] ?? ''), true);
            $debt = is_array($snapshot) ? ($snapshot['withdrawn_course'] ?? null) : null;
            if (!is_array($debt)
                || !is_int($debt['id_insc'] ?? null)
                || !is_int($debt['idpag'] ?? null)
                || (string) ($debt['uuid_factura'] ?? '') !== (string) ($result['uuid_factura'] ?? '')
                || ($result['no_new_invoice'] ?? null) !== true
            ) {
                throw SifException::conflict('Withdrawn-debt SIF settlement projection scope is incomplete');
            }
            $result['legacy_withdrawn_debt_sync'] =
                (new WithdrawnDebtLegacyPaymentSyncService())->sync(
                    $sifDb, $this->legacyDb,
                    $debt['id_insc'], $debt['idpag'],
                    (string) $result['uuid_factura'],
                    (string) ($result['uuid_payment'] ?? ''),
                    (string) ($debt['amount'] ?? '')
                );
            $result['legacy_sync_executed'] = true;
            $this->maybeProjectSummary($sifDb, $result);
            return $result;
        }

        $shared = $result['shared_receipt_sync'] ?? null;
        if (is_array($shared)) {
            // Executed strictly AFTER the SIF settlement commits. Any
            // failure keeps the callback retryable; replay of DS_ORDER never
            // emits a second invoice/CHARGE.
            $result['legacy_shared_receipt_sync'] = (new SharedReceiptLegacyProjectionService())
                ->sync($sifDb, $this->legacyDb, $shared);
            $result['legacy_sync_executed'] = true;
            $this->maybeProjectSummary($sifDb, $result);
            return $result;
        }
        if (strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? ''))) === 'USOC_ALUMNE') {
            $snapshot=json_decode((string)($job['SNAPSHOT_JSON'] ?? ''),true);
            if (!is_array($snapshot)) throw SifException::conflict('Missing frozen USOC student projection snapshot');
            $result['legacy_payment_sync']=(new UsocStudentLegacyPaymentSyncService())->sync(
                $sifDb,$this->legacyDb,(string)$job['DS_ORDER'],$snapshot,$result);
            $result['legacy_sync_executed']=true;
            $this->maybeProjectSummary($sifDb,$result);
            if ($this->courseNotifications!==null) $result['notification_outbox']=$this->courseNotifications->enqueue(
                $sifDb,(string)$job['DS_ORDER'],$snapshot,$result,$result['legacy_payment_sync']);
            return $result;
        }
        $sync = $result['legacy_sync'] ?? null;

        if (!is_array($sync)) {
            if (strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? ''))) !== 'CURS'
                || $this->coursePaymentSync === null
            ) {
                return $result;
            }

            $snapshot = json_decode((string) ($job['SNAPSHOT_JSON'] ?? ''), true);
            $inscription = is_array($snapshot) ? ($snapshot['inscription'] ?? null) : null;
            if (!is_array($inscription)) {
                throw SifException::validation('Missing Redsys course inscription snapshot');
            }

            $idpagRaw = $snapshot['payment']['idpag'] ?? $inscription['IDPAG'] ?? null;
            $idInscRaw = $inscription['ID'] ?? null;
            if (!ctype_digit((string) $idpagRaw) || !ctype_digit((string) $idInscRaw)) {
                throw SifException::validation('Invalid Redsys course identity for legacy payment sync');
            }

            $uuidFactura = trim((string) ($result['uuid_factura'] ?? ''));
            $numVisible = trim((string) ($result['num_visible'] ?? ''));
            if ($uuidFactura === '' || $numVisible === '') {
                throw SifException::conflict('SIF course result lacks invoice identity for legacy payment sync');
            }

            $result['legacy_payment_sync'] = $this->coursePaymentSync->sync(
                $sifDb,
                $this->legacyDb,
                (int) $idpagRaw,
                (int) $idInscRaw,
                $uuidFactura,
                $numVisible,
                array_key_exists('uc130_commercial_snapshot', $snapshot)
                    ? (string) ($job['DS_ORDER'] ?? '') : null
            );
            $result['legacy_sync_executed'] = true;
            $this->maybeProjectSummary($sifDb, $result);

            if ($this->courseNotifications !== null) {
                $result['notification_outbox'] = $this->courseNotifications->enqueue(
                    $sifDb,
                    (string) ($job['DS_ORDER'] ?? ''),
                    $snapshot,
                    $result,
                    $result['legacy_payment_sync']
                );
            }

            return $result;
        }

        $uuidFactura = trim((string) ($result['uuid_factura'] ?? ''));
        $numVisible = trim((string) ($result['num_visible'] ?? ''));
        $relations = $sync['relations'] ?? null;
        $estatCobrament = trim((string) ($sync['estat_cobrament'] ?? ''));

        if ($uuidFactura === '' || $numVisible === '' || !is_array($relations)
            || $estatCobrament === ''
        ) {
            throw SifException::conflict('Incomplete Redsys legacy sync payload');
        }

        if (($sync['mode'] ?? '') === 'PACK_FULL_PAYMENT') {
            $movementDate = trim((string) ($sync['movement_date'] ?? ''));
            if ($movementDate === '') {
                throw SifException::conflict('Missing pack payment movement date for legacy sync');
            }

            $uuidPayment = trim((string) ($result['uuid_payment'] ?? ''));
            if ($uuidPayment === '') {
                throw SifException::conflict('PACK legacy WEB projection has no SIF payment UUID');
            }
            $this->legacySync->syncPackFullPayment(
                $sifDb, $this->legacyDb, $relations, $movementDate,
                $uuidFactura, $uuidPayment
            );
        }

        if (($sync['mode'] ?? '') === 'GROUP_PAYMENT') {
            $movementDate = trim((string) ($sync['movement_date'] ?? ''));
            $paidTotal = trim((string) ($sync['paid_total'] ?? ''));
            $idpag = (int) ($sync['idpag'] ?? 0);
            if ($movementDate === '' || $paidTotal === '' || $idpag <= 0) {
                throw SifException::conflict(
                    'Incomplete group payment projection for legacy sync'
                );
            }

            $this->legacySync->syncGroupPaymentProjection(
                $sifDb, $this->legacyDb, $relations, $paidTotal,
                $movementDate, $idpag, $uuidFactura
            );
        }

        if (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1') {
            // Journaled projection uses the independent writer; never update
            // legacy summary markers first or project the same receipt twice.
            $result['legacy_summary_projection'] = $this->legacySync->syncAfterSifSuccess(
                $this->summaryWriterDb, $relations, $uuidFactura, $numVisible,
                $estatCobrament, $sifDb, $result['uuid_payment']
            );
        } elseif (ManualLinkedRuntime::fenceEnabled()) {
            // Explicit UC047 OFF on the qualified shared PROD cron only.
            // Keep the legacy notes/links on an independent, SQL-restricted
            // session. The versioned journal is not a dependency in this lane.
            $summary = $this->summaryWriterDb;
            if (!$summary instanceof \Prisma\Sif\Database\RedsysSharedWebSession
                || !$summary->isLegacySummarySession()
                || $summary === $this->legacyDb || $summary === $sifDb
                || $summary->inTransaction() || $sifDb->inTransaction()
                || $this->legacyDb->inTransaction()
                || ($result['ok'] ?? null) !== true
                || !is_string($result['uuid_payment'] ?? null)
                || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $result['uuid_payment']) !== 1
                || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $uuidFactura) !== 1) {
                throw SifException::unavailable('UC047 dedicated summary projection requires recovery');
            }
            // Same non-versioned legacy projection as DEV, but atomic and
            // verified using existing UC047 verifier without a journal version.
            // No charge, invoice or balance is created by the summary.
            $result['legacy_summary_projection'] = $this->legacySync->syncLegacyVerified(
                $summary, $relations, $uuidFactura, $numVisible, $estatCobrament
            );
        } else {
            $this->legacySync->syncAfterSifSuccess(
                $this->legacyDb, $relations, $uuidFactura, $numVisible, $estatCobrament
            );
        }
        $result['legacy_sync_executed'] = true;

        return $result;
    }

    /**
     * Joint UC-047 postcommit path, opt-in only: existing Redsys callbacks
     * follow their legacy behavior unchanged until explicitly enabled.
     */
    private function assertJournalWriterReady(\PDO $sifDb, array $job, array $result): void
    {
        if (getenv('SIF_UC047_WEB_WRITE_ENABLED') !== '1') {
            return;
        }
        $source = strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? '')));
        $projectable = is_array($result['legacy_sync'] ?? null)
            || is_array($result['shared_receipt_sync'] ?? null)
            || $source === 'WITHDRAWN_COURSE_DEBT'
            || ($source === 'INVOICE_COLLECTION' && ($result['invoice_collection_kind']??null)!==UsocEntityInvoiceLinkScope::KIND)
            || $source === 'USOC_ALUMNE'
            || ($source === 'CURS' && $this->coursePaymentSync !== null);
        if (!$projectable) {
            return;
        }
        if (($result['ok'] ?? null) !== true || $sifDb->inTransaction()
            || !is_string($result['uuid_payment'] ?? null)
            || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $result['uuid_payment']) !== 1
            || !is_string($result['uuid_factura'] ?? null)
            || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $result['uuid_factura']) !== 1) {
            throw SifException::conflict('UC047 summary requires committed confirmed invoice/payment');
        }
        if ($this->summaryWriterDb === null) {
            throw SifException::unavailable('UC047_WEB_SUMMARY_WRITER_NOT_READY');
        }
        if ($this->summaryWriterDb === $this->legacyDb
            || $this->summaryWriterDb === $sifDb
            || $this->legacyDb === $sifDb
            || $this->summaryWriterDb->inTransaction()
            || $this->legacyDb->inTransaction()) {
            throw SifException::conflict('UC047_WEB_SUMMARY_WRITER_NOT_READY');
        }
    }

    private function maybeProjectSummary(\PDO $sifDb, array &$result): void
    {
        if (getenv('SIF_UC047_WEB_WRITE_ENABLED') !== '1') {
            return;
        }
        if ($this->summaryWriterDb === null || $sifDb->inTransaction()) {
            throw SifException::unavailable('UC047_WEB_SUMMARY_WRITER_NOT_READY');
        }
        $payment = $result['uuid_payment'] ?? null;
        if (!is_string($payment) || $payment === '') {
            throw SifException::conflict('UC047 confirmed receipt identity is missing');
        }
        // No invoice, CHARGE or external receipt is created by this projection.
        $result['legacy_summary_projection'] = $this->legacySync->refreshPaymentSummaries(
            $sifDb, $this->summaryWriterDb, $payment
        );
    }
}
