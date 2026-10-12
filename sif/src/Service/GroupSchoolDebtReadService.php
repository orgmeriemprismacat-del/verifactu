<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Finance-only, read-only GRUP debt summary. Existing enrollment flow locks
 * are acquired by the SIF reader and released by rollback. No school
 * authorization, invoice, CHARGE or external payment link is created.
 */
final class GroupSchoolDebtReadService
{
    public function inspect(\PDO $db, string $uuidOperation, int $idpag): array
    {
        if ($db->inTransaction()) {
            throw new \LogicException('School debt preview owns its read transaction');
        }
        $db->beginTransaction();
        try {
            $locked = (new GroupSchoolTakeoverLockedSnapshotReader())->read(
                $db, $uuidOperation, $idpag, true
            );
            $summary = (new GroupSchoolDebtReadModel())->project($locked);
            $db->rollBack();
            return $summary;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
