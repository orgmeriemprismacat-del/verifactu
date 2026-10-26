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
        $result = $this->inner->process($sifDb, $job);

        $source = strtoupper(trim((string) ($job['SOURCE_TYPE'] ?? '')));
        // UC-047 is opt-in. OFF must not require a third WEB writer session
        // after a confirmed SIF PACK charge.
        $uc047Enabled = getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1';
        $projects = is_array($result['legacy_sync'] ?? null) || is_array($result['shared_receipt_sync'] ?? null)
            || $source === 'WITHDRAWN_COURSE_DEBT' || ($source === 'CURS' && $this->coursePaymentSync !== null);
        // The extra SIF-success/UUID preflight belongs to the versioned
        // projector. The legacy OFF path keeps its existing per-channel
        // checks, rather than unexpectedly rejecting historic callbacks.
        if ($uc047Enabled && $projects && (($result['ok'] ?? null) !== true || $sifDb->inTransaction()
            || !is_string($result['uuid_factura'] ?? null) || trim($result['uuid_factura']) === ''
            || !is_string($result['uuid_payment'] ?? null) || trim($result['uuid_payment']) === '')) {
            throw SifException::conflict('UC-047 projection requires committed invoice/payment success');
        }

        if ($uc047Enabled && $projects) {
            // Require a distinct, non-transactional WEB summary writer *before*
            // any commercial legacy update. Otherwise a settled SIF receipt
            // could leave WEB money projected while the summary is blocked.
            $writer = $this->summaryWriter();
            if ($writer === $sifDb || $this->legacyDb === $sifDb) {
                throw SifException::conflict('UC047_WEB_SESSION_MUST_DIFFER_FROM_SIF');
            }
            if ($this->legacyDb->inTransaction()) {
                throw SifException::conflict('UC047_WEB_COMMERCIAL_READER_TRANSACTION_ACTIVE');
            }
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
            if ($uc047Enabled) {
                $result['legacy_summary_projection'] = $this->legacySync->refreshPaymentSummaries(
                    $sifDb, $this->summaryWriter(), $result['uuid_payment']
                );
            }
            $result['legacy_sync_executed'] = true;
            return $result;
        }

        $shared = $result['shared_receipt_sync'] ?? null;
        if (is_array($shared)) {
            // Executed strictly AFTER the SIF settlement commits. Any
            // failure keeps the callback retryable; replay of DS_ORDER never
            // emits a second invoice/CHARGE.
            $result['legacy_shared_receipt_sync'] = (new SharedReceiptLegacyProjectionService())
                ->sync($sifDb, $this->legacyDb, $shared);
            if ($uc047Enabled) {
                $result['legacy_summary_projection'] = $this->legacySync->refreshPaymentSummaries(
                    $sifDb, $this->summaryWriter(), $result['uuid_payment']
                );
            }
            $result['legacy_sync_executed'] = true;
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
                $numVisible
            );
            if ($uc047Enabled) {
                $result['legacy_summary_projection'] = $this->legacySync->refreshPaymentSummaries(
                    $sifDb, $this->summaryWriter(), $result['uuid_payment']
                );
            }
            $result['legacy_sync_executed'] = true;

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

        if ($uc047Enabled) {
            // Versioned summary: SIF committed; independent WEB writer.
            $result['legacy_summary_projection'] = $this->legacySync->syncAfterSifSuccess(
                $this->summaryWriter(),
                $relations,
                $uuidFactura,
                $numVisible,
                $estatCobrament,
                $sifDb,
                $result['uuid_payment']
            );
        } else {
            // Historical WEB summary while new UC-047 projector is disabled.
            $this->legacySync->syncAfterSifSuccess(
                $this->legacyDb, $relations, $uuidFactura, $numVisible, $estatCobrament
            );
        }

        $result['legacy_sync_executed'] = true;

        return $result;
    }

    /** Summary persistence has its own WEB credentials; never reuse the snapshot reader. */
    private function summaryWriter(): \PDO
    {
        if ($this->summaryWriterDb === null) {
            throw SifException::unavailable('UC047_WEB_SUMMARY_WRITER_NOT_CONFIGURED');
        }
        if ($this->summaryWriterDb === $this->legacyDb) {
            throw SifException::conflict('UC047_WEB_SUMMARY_WRITER_MUST_DIFFER_FROM_READER');
        }
        if ($this->summaryWriterDb->inTransaction()) {
            throw SifException::conflict('UC047_WEB_SUMMARY_WRITER_TRANSACTION_ACTIVE');
        }
        return $this->summaryWriterDb;
    }
}
