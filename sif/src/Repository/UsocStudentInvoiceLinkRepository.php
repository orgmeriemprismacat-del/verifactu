<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class UsocStudentInvoiceLinkRepository
{
    public function assertMatches(
        \PDO $sifDb,
        string $studentInvoiceUuid,
        int $inscriptionId,
        int $idpag,
        string $studentAmount
    ): void {
        if (trim($studentInvoiceUuid) === '') {
            throw SifException::validation('Missing USOC student invoice UUID');
        }
        if ($inscriptionId <= 0) {
            throw SifException::validation('Invalid USOC inscription ID');
        }
        if ($idpag <= 0) {
            throw SifException::validation('Invalid USOC IDPAG');
        }

        $stmt = $sifDb->prepare(
            'SELECT f.UUID_FACTURA, f.IDEMPOTENCY_KEY, f.SOURCE_CHANNEL, f.TOTAL,
                    r.SOURCE_TYPE, r.SOURCE_ID, r.IDPAG, r.VISIBLE_ALUMNE
             FROM factura AS f
             INNER JOIN fact_rels AS r ON r.UUID_FACTURA = f.UUID_FACTURA
             WHERE f.UUID_FACTURA = ?
               AND r.SOURCE_TYPE = \'INSCRIPCIO\'
               AND r.SOURCE_ID = ?
               AND r.IDPAG = ?
               AND r.VISIBLE_ALUMNE = 1
             LIMIT 1'
        );
        $stmt->execute([$studentInvoiceUuid, $inscriptionId, $idpag]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            throw SifException::conflict('USOC student invoice does not match inscription and IDPAG');
        }

        if(\Prisma\Sif\Service\GroupedUc004Coverage::isCandidateKey($row['IDEMPOTENCY_KEY']??null)
            &&Uc004MultilineEconomicJournal::discover($sifDb,$studentInvoiceUuid)!==null){
            $case=(new UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))->findByInscriptionAndIdpag($sifDb,$inscriptionId,$idpag,$sifDb->inTransaction());
            if($case===null||$case['UUID_STUDENT_INVOICE']!==$studentInvoiceUuid
                ||DecimalAmount::cents($case['STUDENT_AMOUNT'])!==DecimalAmount::cents($studentAmount))
                throw SifException::conflict('UC004 USOC student quota has no authoritative financing case');
            $state=\Prisma\Sif\Service\Uc004MultilineUsocQuota::student($sifDb,$case);
            if($state===null||!$state['unchanged']||$state['status']!=='PAID')
                throw SifException::conflict('UC004 USOC entity invoice requires the fully paid original student quota');
            return;
        }

        if(\Prisma\Sif\Service\Fac044UsocStudentTransfer::isKey($row['IDEMPOTENCY_KEY']??null)){
            \Prisma\Sif\Service\Fac044UsocStudentTransfer::assertPaid($sifDb,$studentInvoiceUuid,$inscriptionId,$idpag,$studentAmount);
            return;
        }

        if (\Prisma\Sif\Service\ManualUsocStudentInstallment::isKey($row['IDEMPOTENCY_KEY']??null)) {
            \Prisma\Sif\Service\ManualUsocStudentInstallment::assertComplete($sifDb,$studentInvoiceUuid,$inscriptionId,$idpag,$studentAmount);
            return;
        }

        $expectedPrefix = 'REDSYS|USOC_ALUMNE|IDPAG:' . $idpag . '|ORDER:';
        if (
            (string) ($row['SOURCE_CHANNEL'] ?? '') !== 'REDSYS'
            || !str_starts_with((string) ($row['IDEMPOTENCY_KEY'] ?? ''), $expectedPrefix)
        ) {
            throw SifException::conflict('USOC student invoice is not a Redsys USOC student invoice');
        }

        // A student invoice already exists at this boundary: never round its
        // fiscal TOTAL (or the expected payment) to make a replay match.
        $invoiceAmount = $row['TOTAL'] ?? null;
        if ((!is_string($invoiceAmount) && !is_int($invoiceAmount))) {
            throw SifException::conflict('USOC student invoice total must use exact decimal cents');
        }
        try {
            $invoiceCents = DecimalAmount::cents($invoiceAmount);
            $expectedCents = DecimalAmount::cents($studentAmount);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('USOC student invoice total must use exact decimal cents');
        }
        if ($expectedCents <= 0 || $invoiceCents !== $expectedCents) {
            throw SifException::conflict('USOC student invoice amount does not match student amount');
        }
    }
}
