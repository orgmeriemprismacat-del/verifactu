<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

final class LegacyUsocSnapshotRepository
{
    public function loadByIdpag(\PDO $legacyDb, int $idpag, mixed $studentPaymentAmount, mixed $usocAmount, int $inscriptionId): array
    {
        return $this->load($legacyDb,$idpag,$studentPaymentAmount,$usocAmount,$inscriptionId,false);
    }

    /** Resolve both shares from the approved original quotation, not browser amounts. */
    public function loadApprovedStudent(\PDO $legacyDb,int $idpag,int $inscriptionId):array
    {
        return $this->load($legacyDb,$idpag,null,null,$inscriptionId,true);
    }

    private function load(\PDO $legacyDb,int $idpag,mixed $studentPaymentAmount,mixed $usocAmount,int $inscriptionId,bool $derive):array
    {
        if ($idpag <= 0) {
            throw SifException::validation('Invalid legacy USOC IDPAG');
        }

        if ($inscriptionId <= 0) {
            throw SifException::validation('Invalid legacy USOC inscription ID');
        }

        $inscription = $this->findInscription($legacyDb, $idpag, $inscriptionId);
        if ($inscription === null) {
            throw SifException::conflict('Legacy USOC inscription not found for IDPAG');
        }

        // Re-check the exact row identity before normalisation. Casting a
        // malformed or out-of-range numeric string can alias another row.
        if ($this->requiredInt($inscription, 'ID', 'Invalid legacy USOC inscription ID') !== $inscriptionId
            || $this->requiredInt($inscription, 'IDPAG', 'Invalid legacy USOC IDPAG') !== $idpag) {
            throw SifException::conflict('Legacy USOC inscription identity differs from requested IDPAG/ID');
        }
        $inscription['IDPAG'] = $idpag;
        $this->assertValidatedUsocInscription($inscription);
        $inscription['USOC_PAYMENT_MODEL'] =
            (new UsocWebEnrollmentClassificationReader())->load($legacyDb, $inscriptionId, $idpag);
        if ($inscription['USOC_PAYMENT_MODEL'] !== 'ENTITY_FINANCING') {
            throw SifException::conflict('An affiliate discount must not generate an USOC entity invoice');
        }

        $course = $this->findCourse($legacyDb, $inscription);
        if ($course === null) {
            throw SifException::conflict('Legacy course not found for USOC inscription');
        }

        $approved = (new UsocApprovedContractQuoteReader())->load($legacyDb, $inscription, $course);
        if ($derive) {
            $studentPaymentAmount=$approved['student_amount'];
            $usocAmount=$approved['entity_amount'];
        }
        $studentAmount = $this->positiveMoney($studentPaymentAmount, 'Invalid current USOC student payment amount');
        $entityAmount = $this->positiveMoney($usocAmount, 'Invalid USOC entity amount');
        // A frozen quote and an existing student invoice cannot authorize an
        // entity invoice if the current WEB enrollment has a different debt.
        // Review the original enrollment rather than silently billing USOC.
        $enrolledAmount = $this->positiveMoney(
            $inscription['A_PAGAR'] ?? null,
            'Invalid current USOC enrollment payable amount'
        );
        if ($enrolledAmount !== $studentAmount) {
            throw SifException::conflict('USOC current enrollment payable differs from frozen student obligation');
        }
        if ($approved['student_amount'] !== $studentAmount
            || $approved['entity_amount'] !== $entityAmount
        ) {
            throw SifException::conflict(
                'USOC student/entity amounts differ from approved course discount terms'
            );
        }

        return [
            'inscription' => $this->normalise($inscription),
            'course' => $course,
            'usoc_checkout_model' => 'ENTITY_FINANCING',
            'usoc' => [
                'student_amount' => $studentAmount,
                'entity_amount' => $entityAmount,
                'base_amount' => $approved['base_amount'],
                'discount_amount' => $approved['discount_amount'],
                'contract_amount' => $approved['contract_amount'],
                'price_id' => $approved['price_id'],
                'contract_ref' => $approved['contract_ref'],
                'approval_ref' => $approved['approval_ref'],
                'tipus_desc' => 4,
                'valid_desc' => 1,
            ],
            'payment' => [
                'amount' => $studentAmount,
                'idpag' => $idpag,
            ],
        ];
    }

    private function findInscription(\PDO $legacyDb, int $idpag, int $inscriptionId): ?array
    {
        $stmt = $legacyDb->prepare(
            'SELECT ID, IDPAG, `ANY`, MES, CURS, NOM, COGNOMS, DNI, CORREU,
                    ADRECA, Codi_Postal, Poblacio, FACTURA_RELACIONADA,
                    A_PAGAR, PAGAMENT, TIPUS_DESC, VALID_DESC, FRACCIO, FRACCIONAT
             FROM inscripcions
             WHERE IDPAG = ?
               AND ID = ?
               AND (`INSC CURS` = \'0\' OR `INSC CURS` = \'1\' OR `INSC CURS` = \'M\')
               AND (TIPUS_INSC IS NULL OR TIPUS_INSC <> \'T\')
               AND NOT EXISTS (
                   SELECT 1 FROM inscripcions AS other
                   WHERE other.IDPAG = inscripcions.IDPAG
                     AND other.ID <> inscripcions.ID
                      AND other.`INSC CURS` IN (\'0\', \'1\', \'M\')
               )'
        );
        $stmt->execute([$idpag, $inscriptionId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function findCourse(\PDO $legacyDb, array $inscription): ?array
    {
        foreach (['ANY', 'MES', 'CURS'] as $field) {
            if (!array_key_exists($field, $inscription) || $inscription[$field] === '') {
                throw SifException::validation("Missing legacy USOC inscription field {$field}");
            }
        }

        $stmt = $legacyDb->prepare(
            'SELECT NOM_CURS, DATAI, DATAF, HORES, ID_PREU
             FROM curs
             WHERE `ANY` = ? AND MES = ? AND CURS = ? LIMIT 2'
        );
        $stmt->execute([
            (int) $inscription['ANY'],
            (string) $inscription['MES'],
            (string) $inscription['CURS'],
        ]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        // A course/edition must have one authoritative price context. The
        // historical first-row fallback is unsafe for an entity obligation.
        return is_array($rows) && count($rows) === 1 && is_array($rows[0])
            ? $rows[0] : null;
    }

    private function assertValidatedUsocInscription(array $inscription): void
    {
        $tipusDesc = $this->requiredInt($inscription, 'TIPUS_DESC', 'Missing legacy USOC TIPUS_DESC');
        if ($tipusDesc !== 4) {
            throw SifException::conflict('Legacy inscription is not a USOC discount');
        }

        $validDesc = $this->requiredInt($inscription, 'VALID_DESC', 'Missing legacy USOC VALID_DESC');
        if ($validDesc !== 1) {
            throw SifException::conflict('Legacy USOC discount is not validated');
        }
    }

    private function normalise(array $inscription): array
    {
        foreach (['ID', 'IDPAG', 'TIPUS_DESC', 'VALID_DESC'] as $field) {
            $inscription[$field] = $this->requiredInt(
                $inscription,
                $field,
                "Missing legacy USOC inscription field {$field}"
            );
        }

        return $inscription;
    }

    private function requiredInt(array $data, string $field, string $message): int
    {
        if (!array_key_exists($field, $data)
            || (!is_string($data[$field]) && !is_int($data[$field]))) {
            throw SifException::validation($message);
        }
        $literal = (string) $data[$field];
        // PDO may return MySQL integers as decimal strings. Reject floats,
        // fractions, scientific notation and numeric prefixes rather than
        // converting or rounding any identity/validation status.
        if ($literal === '' || preg_match('/^[0-9]{1,64}$/D', $literal) !== 1) {
            throw SifException::validation($message);
        }
        $digits = ltrim($literal, '0');
        if ($digits === '') {
            return 0;
        }
        $max = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($max)
            || (strlen($digits) === strlen($max) && strcmp($digits, $max) > 0)) {
            throw SifException::validation($message);
        }
        return (int) $digits;
    }

    private function positiveMoney(mixed $value, string $message): string
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation($message . ': exact decimal required');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation($message . ': exact cents required');
        }
        if ($cents <= 0) {
            throw SifException::validation($message);
        }
        return DecimalAmount::format($cents);
    }
}
