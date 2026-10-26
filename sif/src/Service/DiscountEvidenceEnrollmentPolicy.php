<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** UC-116 trusted enrollment snapshot: no browser price/identity is authority. */
final class DiscountEvidenceEnrollmentPolicy
{
    /** @return array{enrollment_id:int,idpag:int,discount_type:string,subject:string,course:string,edition:string} */
    public static function validate(array $row, int $idInsc, int $idpag): array
    {
        SensitiveDiscountEconomicEffectGuard::assertNoLegacyInvoice($row['FACTURA_RELACIONADA'] ?? null);
        $rawType = (string) ($row['TIPUS_DESC'] ?? '');
        $rawStatus = (string) ($row['VALID_DESC'] ?? '');
        $rawDocument = trim((string) ($row['DNI'] ?? ''));
        $normalized = strtoupper((string) preg_replace('/[\s.\-]+/u', '', $rawDocument));
        // UC087 admits academic documents of 3–30 ASCII characters, including
        // separators. This is only the dossier's format gate: preserve the
        // existing legacy subject hash and every documentary/payment guard.
        // Keep previously accepted historical values readable as well.
        $legacyDocumentValid = strlen($normalized) >= 4 && strlen($normalized) <= 32
            && preg_match('/^[A-Z0-9]+$/D', $normalized) === 1;
        $academicDocumentValid = strlen($rawDocument) >= 3 && strlen($rawDocument) <= 30
            && preg_match('~\A[A-Za-z0-9][A-Za-z0-9 ./-]*[A-Za-z0-9]\z~D', $rawDocument) === 1;
        $course = trim((string) ($row['CURS'] ?? ''));
        $year = (string) ($row['ANY'] ?? '');
        $month = trim((string) ($row['MES'] ?? ''));
        $courseState = (string) ($row['INSC CURS'] ?? '');
        $courseKind = (string) ($row['TIPUS_INSC'] ?? '');
        $paid = trim((string) ($row['PAGAMENT'] ?? ''));
        $id = (string) ($row['ID'] ?? '');
        $paymentId = (string) ($row['IDPAG'] ?? '');
        $generated = (string) ($row['GENERAT'] ?? '');
        if ($idInsc < 1 || $idpag < 1 || $id !== (string) $idInsc || $paymentId !== (string) $idpag
            || !in_array($rawType, ['5','6','7','8'], true) || $rawStatus !== '0'
            || !in_array($courseState, ['0','1'], true) || strtoupper($courseKind) === 'T'
            || $generated !== '0'
            || !preg_match('/^0+(?:\.0{1,2})?$/D', $paid)
            || (!$legacyDocumentValid && !$academicDocumentValid)
            || $course === '' || strlen($course) > 80
            || !preg_match('/^[0-9]{4}$/D', $year) || !preg_match('/^[0-9]{1,2}$/D', $month)
            || (int) $month < 1 || (int) $month > 12) {
            throw SifException::conflict('UC116 enrollment requires an uncharged pending documentary discount.');
        }
        return [
            'enrollment_id' => $idInsc, 'idpag' => $idpag, 'discount_type' => $rawType,
            'subject' => 'legacy-dni-sha256:' . hash('sha256', $normalized),
            'course' => $course, 'edition' => $year . '/' . str_pad($month, 2, '0', STR_PAD_LEFT),
        ];
    }
}
