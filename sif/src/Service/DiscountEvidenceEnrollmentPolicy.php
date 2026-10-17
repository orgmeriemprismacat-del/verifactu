<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** UC-116: only authoritative WEB records may initiate a documentary case. */
final class DiscountEvidenceEnrollmentPolicy
{
    /** @return array{id_insc:int,idpag:int,discount_type:string,subject_party_key:string,course_code:string,edition:string,price:string} */
    public static function fromWeb(array $enrollment, array $course): array
    {
        $id = self::positive($enrollment['ID'] ?? null);
        $idpag = self::positive($enrollment['IDPAG'] ?? null);
        $type = (string) ($enrollment['TIPUS_DESC'] ?? '');
        $status = (string) ($enrollment['VALID_DESC'] ?? '');
        $schoolStatus = (string) ($enrollment['INSC CURS'] ?? '');
        $courseCode = trim((string) ($enrollment['CURS'] ?? ''));
        $year = self::positive($enrollment['ANY'] ?? null);
        $month = trim((string) ($enrollment['MES'] ?? ''));
        $identity = strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) ($enrollment['DNI'] ?? ''))));
        if ($id === null || $idpag === null || $year === null
            || !in_array($type, ['5', '6', '7', '8'], true)
            || $status !== '0' || !in_array($schoolStatus, ['0', '1'], true)
            || (string) ($enrollment['TIPUS_INSC'] ?? '') === 'T'
            || !preg_match('/^[A-Z0-9]{5,30}$/D', $identity)
            || $courseCode === '' || strlen($courseCode) > 80
            || $month === '' || strlen($month) > 80
            || !is_array($course) || trim((string) ($course['NOM_CURS'] ?? '')) === ''
            || self::hasSettledMoney($enrollment['PAGAMENT'] ?? null)
            || trim((string) ($enrollment['FACTURA_RELACIONADA'] ?? '')) !== ''
        ) {
            throw SifException::conflict('UC116 enrollment is not a pending, unpaid documentary case.');
        }
        $amount = trim((string) ($enrollment['A_PAGAR'] ?? ''));
        if (!preg_match('/^(0|[1-9][0-9]{0,8})(?:\.[0-9]{1,2})?$/D', $amount)) {
            throw SifException::conflict('UC116 WEB price is not a valid non-negative amount.');
        }
        return [
            'id_insc' => $id,
            'idpag' => $idpag,
            'discount_type' => $type,
            'subject_party_key' => 'legacy-dni-sha256:' . hash('sha256', $identity),
            'course_code' => $courseCode,
            'edition' => $year . '/' . $month,
            'price' => str_contains($amount, '.') ? $amount : $amount . '.00',
        ];
    }

    /** Reject any positive, negative, malformed or unknown paid amount. */
    private static function hasSettledMoney(mixed $value): bool
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return true;
        $s = trim((string) $value);
        return preg_match('/^(?:0+(?:\.0{1,2})?)$/D', $s) !== 1;
    }

    private static function positive(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) return null;
        $s = (string) $value;
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $s) !== 1 || (int) $s > 2147483647) return null;
        return (int) $s;
    }
}
