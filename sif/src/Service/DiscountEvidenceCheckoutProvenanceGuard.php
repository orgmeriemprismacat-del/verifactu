<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-116 fail-closed checkout preflight, shared by PAY and direct internal
 * callers. It is NOT the final writer/settlement transaction: the checkout
 * owner must still serialize payment creation and signed bank settlement.
 *
 * The presence of a UC116_DOC operation (including after reclassification to
 * tariff 0 or 1) mandates a complete private evidence lineage check. Old
 * documentary 5-8 enrollments without that lineage cannot be silently paid.
 * Regular course/Alumne PrisMa/USOC enrollments without UC116_DOC preserve
 * their existing checkout rules.
 */
final class DiscountEvidenceCheckoutProvenanceGuard
{
    public function verify(\PDO $sif, \PDO $web, array $enrollment): array
    {
        $id = filter_var($enrollment['ID'] ?? null, FILTER_VALIDATE_INT);
        $type = $enrollment['TIPUS_DESC'] ?? null;
        if (!is_int($id) || $id < 1 || !is_scalar($type)) {
            throw SifException::conflict('UC116 checkout enrollment identity is missing.');
        }
        $documentaryType = in_array((string) $type, ['5', '6', '7', '8'], true);
        $ownsSif = !$sif->inTransaction();
        if ($ownsSif) {
            $sif->beginTransaction();
        }
        $ownsWeb = false;
        try {
            // SIF locks identify documentary origin even when WEB now says
            // TIPUS_DESC=0/1 after an explicitly accepted denial.
            $q = $sif->prepare(
                "SELECT UUID_OPERATION FROM commercial_operation "
                . "WHERE SOURCE_TYPE='UC116_DOC' AND SOURCE_ID=? LIMIT 2 FOR UPDATE"
            );
            $q->execute([(string) $id]);
            $rows = $q->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || count($rows) > 1) {
                throw SifException::conflict('UC116 checkout origin is ambiguous.');
            }
            if ($rows === []) {
                if ($documentaryType) {
                    throw SifException::conflict('UC116 documentary checkout has no verified origin.');
                }
                return ['provenance' => 'NOT_DOCUMENTARY'];
            }
            if (!class_exists(DiscountEvidenceCheckoutProvenanceReader::class)) {
                throw SifException::unavailable('UC116 documentary reader is not installed.');
            }
            $ownsWeb = !$web->inTransaction();
            if ($ownsWeb) {
                $web->beginTransaction();
            }
            $result = (new DiscountEvidenceCheckoutProvenanceReader())
                ->verify($sif, $web, $enrollment);
            if (($result['provenance'] ?? null) !== 'UC116_VERIFIED') {
                throw SifException::conflict('UC116 documentary checkout is not verified.');
            }
            return $result;
        } finally {
            // Read-only WEB account never commits a business mutation here.
            if ($ownsWeb && $web->inTransaction()) {
                $web->rollBack();
            }
            if ($ownsSif && $sif->inTransaction()) {
                $sif->rollBack();
            }
        }
    }
}
