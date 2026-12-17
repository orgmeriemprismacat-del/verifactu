<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Internal transaction boundary reused by legacy family writers, not an all-channel fence. */
final class TransitionalLegacyFamilyProjectionBoundary
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_REFUND_REGISTRATION_TRANSITIONAL_ONLY') === '1';
    }

    /** Existing advisory/FLOW locks, held until the owned WEB commit. QA only. */
    public function run(\PDO $sif, \PDO $web, array $ids, callable $project): mixed
    {
        if (!self::enabled()) return $project(false);
        if ($sif === $web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION
            || !class_exists(TransitionalEnrollmentPaymentProjection::class)
            || $ids === [] || !array_is_list($ids) || count($ids) > 200) {
            throw SifException::conflict('Shared family projection requires bounded fresh sessions');
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || $id > 2147483647) {
                throw SifException::conflict('Invalid shared family enrollment');
            }
        }
        $ordered = array_values(array_unique($ids));sort($ordered, SORT_NUMERIC);
        if ($ordered !== $ids) throw SifException::conflict('Shared family locks require canonical ordered scope');
        $locks = [];
        try {
            foreach ($ids as $id) {
                $name = 'SIF.CURS.' . substr(hash('sha256', (string) $id), 0, 40);
                $lock = $sif->prepare('SELECT GET_LOCK(?, 10)');
                if (!$lock || !$lock->execute([$name]) || (string) $lock->fetchColumn() !== '1') {
                    throw SifException::conflict('Shared family projection advisory lock unavailable');
                }
                $locks[] = $name;
            }
            if ($sif->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED') === false
                || !$sif->beginTransaction() || !$sif->inTransaction()) {
                throw SifException::conflict('Shared family SIF transaction unavailable');
            }
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif, $ids);
            $engine = $web->prepare("SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inscripcions'");
            if (!$engine || !$engine->execute()) throw SifException::conflict('Transactional WEB required');
            $rows = $engine->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || strtoupper((string) ($rows[0]['ENGINE'] ?? '')) !== 'INNODB') {
                throw SifException::conflict('Transactional WEB required');
            }
            $result = $project(true);
            if ($web->inTransaction() || !$sif->inTransaction() || !$sif->commit() || $sif->inTransaction()) {
                throw SifException::conflict('Shared family projection completion uncertain; recover original receipt');
            }
            return $result;
        } catch (\Throwable $error) {
            try {
                if ($web->inTransaction()) $web->rollBack();
            } finally {
                if ($sif->inTransaction()) $sif->rollBack();
            }
            throw $error;
        } finally {
            $failed = false;
            foreach (array_reverse($locks) as $name) {
                try {
                    $unlock = $sif->prepare('SELECT RELEASE_LOCK(?)');
                    if (!$unlock || !$unlock->execute([$name]) || (string) $unlock->fetchColumn() !== '1') $failed = true;
                } catch (\Throwable) { $failed = true; }
            }
            if ($failed) throw SifException::conflict('Shared family lock release uncertain; recover original receipt');
        }
    }

    /** Reject a sibling outside the locked family rather than activating it. */
    public function assertLockedFamily(\PDO $web, int $idpag, string $type, array $ids): void
    {
        if (!$web->inTransaction()) throw SifException::conflict('Owned WEB family transaction required');
        $q = $web->prepare('SELECT ID, TIPUS_INSC FROM inscripcions
            WHERE IDPAG = ? ORDER BY ID LIMIT 201 FOR UPDATE');
        if (!$q || !$q->execute([$idpag])) throw SifException::conflict('Shared WEB family unavailable');
        $found = [];
        foreach ($q->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            if (($row['TIPUS_INSC'] ?? null) !== $type) throw SifException::conflict('Mixed shared WEB family');
            $found[] = $row['ID'] ?? null;
        }
        $this->assertExactIds($found, $ids);
    }

    public function assertExactIds(array $found, array $ids): void
    {
        $actual = [];
        foreach ($found as $raw) {
            if ((!is_int($raw) && !is_string($raw)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $raw)
                || (int) $raw > 2147483647) throw SifException::conflict('Invalid shared family identity');
            $actual[] = (int) $raw;
        }
        sort($actual, SORT_NUMERIC);
        if ($actual !== $ids) throw SifException::conflict('Shared family scope differs from locked enrollments');
    }

    public function assertEnrollmentLedger(\PDO $sif, int $id, int $target): void
    {
        if (!$sif->inTransaction()) throw SifException::conflict('Owned SIF family transaction required');
        $repo = new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator());
        if (\Prisma\Sif\Domain\StrictMoneyCents::parse(\Prisma\Sif\Domain\ExactSqlDecimal::normalize($repo->availableAmountForInscription($sif, $id, true))) !== $target) {
            throw SifException::conflict('Shared payment target differs from enrollment ledger; review original receipt');
        }
    }

}
