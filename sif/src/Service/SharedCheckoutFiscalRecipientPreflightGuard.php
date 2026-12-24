<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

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
        $stmt->execute([$uuidOperation]);
        $parties = $stmt->fetchAll(\PDO::FETCH_ASSOC);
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
