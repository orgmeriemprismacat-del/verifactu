<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository;

/**
 * Prevents collecting an approved Redsys receipt that the current shared
 * single-recipient SIF issuer would reject AFTER the bank charged the payer.
 *
 * Commercial PARTY_ROLE=PAYER is historical fiscal identity (not bank payer).
 * PAY's declared payer is receipt-scoped and must never replace this row.
 * Different fiscal recipients require an authorized fiscal reconciliation,
 * not an automatic relabel of immutable commercial/invoice records.
 */
final class SharedCheckoutFiscalRecipientPreflightGuard
{
    public function assertLockedCompatible(
        \PDO $db,
        string $uuidOperation,
        array $confirmedBilling,
        string $recipientKey
    ): void {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Shared fiscal preflight requires an active SIF transaction');
        }
        $stmt = $db->prepare(
            "SELECT NOM_RAO, NIF_CIF
             FROM commercial_operation_party
             WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER'
             ORDER BY PARTY_KEY FOR UPDATE"
        );
        if ($stmt === false || $stmt->execute([$uuidOperation]) !== true) {
            throw SifException::unavailable('Shared fiscal recipient lookup unavailable');
        }
        $parties = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($parties === []) {
            // UC088 recipient-scoped direct GRUP deliberately has no PAYER.
            // The original full UC004 invoice is the only allowed alternative.
            $op = $db->prepare('SELECT SOURCE_TYPE, SOURCE_ID, CLASSIFICATION_REASON FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE');
            if ($op === false || $op->execute([$uuidOperation]) !== true) {
                throw SifException::unavailable('Shared operation lookup unavailable');
            }
            $idpag = self::scopedDirectGroupIdpag($op->fetch(\PDO::FETCH_ASSOC));
            if ($idpag !== null) {
                $locked = (new SharedInstallmentCommercialCoverageRepository())->lockForNewInvoice($db, $uuidOperation, $idpag);
                self::assertScopedGroupCompatible($locked, $confirmedBilling, $recipientKey);
                return;
            }
        }
        if (!is_array($parties) || count($parties) !== 1) {
            throw SifException::conflict('Shared preflight requires one frozen fiscal recipient');
        }
        $binding=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::recipientBinding($db,$uuidOperation);
        if($binding!==null){
            $confirmed=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($confirmedBilling);
            if($binding!==$confirmed||$recipientKey!==$binding['recipient_key'])
                throw SifException::conflict('Confirmed shared recipient differs from original manual fiscal selection');
            return;
        }
        $this->assertCompatible($parties[0], $confirmedBilling, $recipientKey);
    }

    public static function scopedDirectGroupIdpag(mixed $row): ?int
    {
        if (!is_array($row) || ($row['SOURCE_TYPE'] ?? null) !== 'GRUP_INVOICE'
            || ($row['CLASSIFICATION_REASON'] ?? null) !== 'RECIPIENT_SCOPED_EDUCATIONAL_OBLIGATION'
            || !is_string($row['SOURCE_ID'] ?? null)
            || !preg_match('/^IDPAG:([1-9][0-9]*)$/D', $row['SOURCE_ID'], $match)) {
            return null;
        }
        $id = filter_var($match[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    /** Accept only an already verified native full-invoice scope. */
    public static function assertScopedGroupCompatible(array $locked, array $confirmedBilling, string $recipientKey): void
    {
        $identity = SharedInstallmentCommercialCoverageRepository::billingIdentity($confirmedBilling);
        $fiscal = $locked['fiscal'] ?? [];
        $issued = $fiscal['issued_coverage'] ?? [];
        if (($locked['recipient_scoped_direct'] ?? null) !== true
            || ($fiscal['source_type'] ?? null) !== 'GRUP'
            || count($issued) !== 1 || ($issued[0]['covered_amount'] ?? null) !== ($fiscal['contract_total'] ?? null)
            || ($locked['recipient_identity'] ?? null) !== $identity
            || ($locked['recipient_key'] ?? null) !== $recipientKey
            || ($fiscal['recipient_key'] ?? null) !== $recipientKey
            || $identity['recipient_key'] !== $recipientKey) {
            throw SifException::conflict('Confirmed GRUP recipient differs from original UC004 fiscal scope');
        }
    }

    /** Pure policy: inputs must originate from the locked commercial SIF rows. */
    public function assertCompatible(
        array $frozenFiscalParty,
        array $confirmedBilling,
        string $recipientKey
    ): void {
        $nif = $this->nif($frozenFiscalParty['NIF_CIF'] ?? null);
        $confirmedNif = $this->nif($confirmedBilling['nif'] ?? null);
        $originalName = $frozenFiscalParty['NOM_RAO'] ?? null;
        $confirmedName = $confirmedBilling['name'] ?? null;
        if ($nif === '' || $confirmedNif === ''
            || !is_string($originalName) || trim($originalName) === ''
            || !is_string($confirmedName) || trim($confirmedName) === ''
            || $recipientKey !== 'NIF:' . $nif
            || $confirmedNif !== $nif
            || trim($confirmedName) !== trim($originalName)) {
            throw SifException::conflict(
                'Confirmed shared fiscal recipient differs from the immutable SIF commercial scope; reconcile before Redsys'
            );
        }
    }

    private function nif(mixed $raw): string
    {
        if (!is_string($raw)) {
            return '';
        }
        return strtoupper((string) preg_replace('/[\s.\-]/u', '', trim($raw)));
    }
}

