<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Group assignment inside WebInvoiceRelationWriter's locked WEB transaction.
 * Requires the compatibility cron's global GESTIO advisory lock and a verified
 * drain of every legacy MAX+1 group allocator. Never changes a positive group.
 */
final class TransitionalInvoiceCompatGroup
{
    private ?array $row = null;

    public function __construct(private PDO $gestio, private \Closure $buildAndCheck)
    {
    }

    /** @param list<array> $enrollments Rows locked by the existing WEB writer. */
    public function prepare(PDO $web, array $enrollments, array $relations, string $type): array
    {
        if (!$web->inTransaction()) throw new \LogicException('WEB_GROUP_TRANSACTION_REQUIRED');
        $plan = self::plan($enrollments, $relations, $type);
        $group = $plan['group'];
        if ($group === null) {
            $max = 0;
            foreach ([
                [$this->gestio, 'SELECT MAX(factura_relacionada) FROM factures'],
                [$web, 'SELECT MAX(FACTURA_RELACIONADA) FROM inscripcions'],
                [$web, 'SELECT MAX(FACTURA_RELACIONADA) FROM fact_rels'],
            ] as [$db, $sql]) {
                $value = self::group($db->query($sql)->fetchColumn());
                $max = max($max, $value ?? 0);
            }
            if ($max >= 2147483647) throw new \DomainException('GROUP_SEQUENCE_EXHAUSTED');
            $group = $max + 1;
        }
        $update = $web->prepare('UPDATE inscripcions SET FACTURA_RELACIONADA=? WHERE ID=? AND
             (FACTURA_RELACIONADA IS NULL OR FACTURA_RELACIONADA=0)');
        foreach ($enrollments as &$row) {
            if (self::group($row['FACTURA_RELACIONADA']) !== null) continue;
            $update->execute([$group, $row['ID']]);
            if ($update->rowCount() !== 1) throw new \DomainException('GROUP_ASSIGNMENT_CHANGED');
            $row['FACTURA_RELACIONADA'] = $group;
        }
        unset($row);
        return $enrollments;
    }

    /** Pure group decision, shared with the offline contract tests. */
    public static function plan(array $rows, array $relations, string $type): array
    {
        if ($rows === [] || !in_array($type, ['INVOICE','RECTIFICATIVA'], true)) {
            throw new \DomainException('GROUP_SCOPE_ABSENT');
        }
        $groups = $scope = $ids = $receipts = [];
        $missing = 0;
        foreach ($rows as $row) {
            $id = self::group($row['ID'] ?? null);
            if ($id === null || array_key_exists($id, $ids) || !array_key_exists('ENTITAT', $row)
                || trim((string) ($row['ANY'] ?? '')) === '') throw new \DomainException('GROUP_SCOPE_INVALID');
            $current = self::group($row['FACTURA_RELACIONADA'] ?? null);
            $ids[$id] = $current;
            if ($current === null) ++$missing;
            else $groups[$current] = true;
            $scope[(string) $row['ANY'] . "\0" . ($row['ENTITAT'] === null ? 'NULL' : 'E:' . $row['ENTITAT'])] = true;
            $receipt = self::group($row['IDPAG'] ?? null);
            $receipts[$receipt ?? 0] = true;
        }
        if (count($groups) > 1 || count($scope) !== 1) {
            // A single legacy invoice row cannot represent multiple groups.
            throw new \DomainException('LEGACY_DOCUMENT_MULTIPLE_GROUPS_OR_SCOPES');
        }
        $seen = [];
        foreach ($relations as $rel) {
            $id = self::group($rel['source_id'] ?? null);
            if ($id === null || !array_key_exists($id, $ids)) throw new \DomainException('GROUP_ORIGIN_MISMATCH');
            $known = self::group($rel['factura_relacionada'] ?? null);
            if ($known !== null && $ids[$id] !== $known) {
                throw new \DomainException('FROZEN_GROUP_MISMATCH');
            }
            $seen[$id] = true;
        }
        if (count($seen) !== count($ids)) throw new \DomainException('GROUP_ORIGIN_MISSING');
        if ($type === 'RECTIFICATIVA' && $missing > 0) {
            // Originals may still be pending in the same backlog.
            throw new \RuntimeException('ORIGINAL_COMPAT_GROUP_PENDING');
        }
        if ($missing > 0 && $groups !== []) {
            // Never merge an unrelated blank enrollment into an existing group.
            if (count($receipts) !== 1 || isset($receipts[0])) {
                throw new \DomainException('PARTIAL_GROUP_REQUIRES_REVIEW');
            }
            foreach ($rows as $row) {
                if (!in_array($row['TIPUS_INSC'] ?? null, ['P','G'], true)) {
                    throw new \DomainException('PARTIAL_GROUP_REQUIRES_REVIEW');
                }
            }
        }
        return ['group' => $groups === [] ? null : (int) array_key_first($groups), 'missing' => $missing];
    }

    public function beforeWebCommit(PDO $web, array $enrollments, array $groups): void
    {
        if (count($groups) !== 1) throw new \DomainException('LEGACY_DOCUMENT_MULTIPLE_GROUPS');
        $this->row = ($this->buildAndCheck)($web, $enrollments, (int) $groups[0]);
    }

    public function mirrorRow(): ?array
    {
        return $this->row;
    }

    public static function group(mixed $value): ?int
    {
        if (in_array($value, [null, '', 0, '0'], true)) return null;
        if ((!is_string($value) && !is_int($value))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value) !== 1
            || (int) $value > 2147483647) throw new \DomainException('INVALID_LEGACY_GROUP');
        return (int) $value;
    }
}
