<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocFundedCourseAmounts;

/**
 * WEB-owned, SELECT-only approved USOC price for exactly one enrollment.
 * This class never accepts a browser-supplied discount or approves an agreement.
 */
final class UsocApprovedContractQuoteReader
{
    public function load(\PDO $webDb, array $inscription, array $course): array
    {
        if (($inscription['USOC_PAYMENT_MODEL'] ?? null) !== 'ENTITY_FINANCING'
            || (int) ($inscription['TIPUS_DESC'] ?? 0) !== 4
            || (int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
            throw SifException::conflict('USOC contract quote requires an approved funded enrollment');
        }
        $idInsc = $this->positiveId($inscription['ID'] ?? null);
        $idpag = $this->positiveId($inscription['IDPAG'] ?? null);
        $priceId = $this->positiveId($course['ID_PREU'] ?? null);
        $year = $this->positiveId($inscription['ANY'] ?? null);
        $month = trim((string) ($inscription['MES'] ?? ''));
        $courseCode = trim((string) ($inscription['CURS'] ?? ''));
        if ($idInsc === 0 || $idpag === 0 || $priceId === 0 || $year === 0
            || $month === '' || $courseCode === '') {
            throw SifException::conflict('USOC contract quote cannot resolve enrollment identity');
        }

        try {
            $stmt = $webDb->prepare(
                'SELECT q.ID_INSC, q.IDPAG, q.ID_PREU, q.COURSE_YEAR, q.COURSE_MONTH, '
                . 'q.COURSE_CODE, q.CONTRACT_REF, q.APPROVAL_REF, q.APPROVED_BY, '
                . 'q.APPROVED_AT, q.VALID_UNTIL, q.BASE_AMOUNT, q.DISCOUNT_AMOUNT, '
                . 'q.CONTRACT_AMOUNT, q.STUDENT_AMOUNT, q.ENTITY_AMOUNT, '
                . 'rev.QUOTE_ID AS REVOKED_QUOTE_ID '
                . 'FROM usoc_enrollment_contract_quote q '
                . 'LEFT JOIN usoc_enrollment_quote_revocation rev ON rev.QUOTE_ID = q.ID '
                . 'WHERE q.ID_INSC = ? AND q.IDPAG = ? AND q.ID_PREU = ? LIMIT 2'
            );
            if ($stmt === false || !$stmt->execute([$idInsc, $idpag, $priceId])) {
                throw SifException::conflict('WEB USOC contractual quote reader is not available');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $exception) {
            throw SifException::conflict('WEB approved USOC contract quote schema is not available');
        }

        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw SifException::conflict('USOC contract quote missing or ambiguous');
        }
        $quote = $rows[0];
        if ($this->positiveId($quote['ID_INSC'] ?? null) !== $idInsc
            || $this->positiveId($quote['IDPAG'] ?? null) !== $idpag
            || $this->positiveId($quote['ID_PREU'] ?? null) !== $priceId
            || $this->positiveId($quote['COURSE_YEAR'] ?? null) !== $year
            || (string) ($quote['COURSE_MONTH'] ?? '') !== $month
            || (string) ($quote['COURSE_CODE'] ?? '') !== $courseCode) {
            throw SifException::conflict('USOC contract quote belongs to another course or enrollment');
        }
        foreach (['CONTRACT_REF', 'APPROVAL_REF', 'APPROVED_BY'] as $field) {
            if (!is_string($quote[$field] ?? null) || trim($quote[$field]) === '') {
                throw SifException::conflict('USOC approved quote has missing approval evidence');
            }
        }
        if (($quote['REVOKED_QUOTE_ID'] ?? null) !== null
            || !$this->validTimestampWindow($quote)) {
            throw SifException::conflict('USOC contract quote is revoked, future or expired');
        }
        foreach (['BASE_AMOUNT', 'DISCOUNT_AMOUNT', 'CONTRACT_AMOUNT',
                    'STUDENT_AMOUNT', 'ENTITY_AMOUNT'] as $field) {
            if (!is_string($quote[$field] ?? null)) {
                throw SifException::conflict('USOC contract quote lacks exact approved money');
            }
        }
        try {
            $money = UsocFundedCourseAmounts::split(
                $quote['BASE_AMOUNT'],
                $quote['DISCOUNT_AMOUNT'],
                $quote['STUDENT_AMOUNT']
            );
        } catch (\InvalidArgumentException $exception) {
            throw SifException::conflict('USOC quote has invalid approved amount split');
        }
        if ($quote['CONTRACT_AMOUNT'] !== $money['contract_amount']
            || $quote['ENTITY_AMOUNT'] !== $money['entity_amount']) {
            throw SifException::conflict('USOC approved quote totals do not reconcile');
        }

        return [
            'source' => 'WEB_USOC_CONTRACT',
            'contract_ref' => trim($quote['CONTRACT_REF']),
            'approval_ref' => trim($quote['APPROVAL_REF']),
            'price_id' => $priceId,
            'base_amount' => $money['base_amount'],
            'discount_amount' => $money['discount_amount'],
            'contract_amount' => $money['contract_amount'],
            'student_amount' => $money['student_amount'],
            'entity_amount' => $money['entity_amount'],
        ];
    }

    private function positiveId(mixed $value): int
    {
        $raw = (string) $value;
        if (!ctype_digit($raw) || $raw === '' || strlen($raw) > 18) {
            return 0;
        }
        $number = (int) $raw;
        return $number > 0 && (string) $number === ltrim($raw, '0') ? $number : 0;
    }

    private function validTimestampWindow(array $quote): bool
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $approved = $this->utcTime($quote['APPROVED_AT'] ?? null);
        $until = ($quote['VALID_UNTIL'] ?? null) === null
            ? null : $this->utcTime($quote['VALID_UNTIL']);
        return $approved !== null && $approved <= $now
            && (($quote['VALID_UNTIL'] ?? null) === null || ($until !== null && $until > $now));
    }

    private function utcTime(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        foreach (['!Y-m-d H:i:s.u', '!Y-m-d H:i:s'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value, new \DateTimeZone('UTC'));
            if ($date !== false && $date->format(str_replace('!', '', $format)) === $value) {
                return $date;
            }
        }
        return null;
    }
}
