<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Bounded identity exports: a READ ONLY transaction per host, not a joint snapshot. */
final class LegacyReconciliationSnapshotCapture
{
    public function capture(PDO $sif, PDO $web, array $scope, string $environment,
        string $key, array $actor): array
    {
        LegacyReconciliationBatchService::authorize($actor);
        $pairs = ['development' => ['sif_dev','web_dev'], 'preproduction' => ['sif_pre','web_pre']];
        if (!isset($pairs[$environment]) || $actor['environment'] !== $environment || $sif === $web) {
            throw new \DomainException('UC082_ENVIRONMENT_NOT_ALLOWED');
        }
        $ids = self::scope($scope);
        foreach ([$sif, $web] as $i => $db) {
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if ($db->inTransaction()) throw new \DomainException('UC082_SOURCE_TRANSACTION_NOT_OWNED');
            if ($db->query('SELECT DATABASE()')->fetchColumn() !== $pairs[$environment][$i]) {
                throw new \DomainException('UC082_DATABASE_PAIR_MISMATCH');
            }
            // Read-only isolation is not a snapshot for nontransactional source tables.
            $this->assertTransactionalTables($db, $i === 0
                ? ['fact_rels', 'factura_linia', 'factura']
                : ['inscripcions']);
        }
        $sifData = $this->read($sif, function (PDO $db) use ($ids): array {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $relations = $this->rows($db, "SELECT UUID_FACTURA AS uuid_factura,
                SOURCE_TYPE AS source_type,SOURCE_ID AS source_id,RELATION_TYPE AS relation_type
                FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks)
                ORDER BY SOURCE_ID,UUID_FACTURA,RELATION_TYPE,ID LIMIT 10001", $ids);
            if (count($relations) > 10000) throw new \DomainException('UC082_SOURCE_LIMIT_EXCEEDED');
            $uuids = array_values(array_unique(array_column($relations, 'uuid_factura')));
            // A fiscal line is an independent origin: do not let a missing
            // fact_rels bridge hide its invoice from the source inventory.
            $lineInvoices = $this->rows($db, "SELECT DISTINCT UUID_FACTURA AS uuid_factura
                FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID IN ($marks)
                ORDER BY UUID_FACTURA LIMIT 2001", $ids);
            if (count($lineInvoices) > 2000) throw new \DomainException('UC082_INVOICE_LIMIT_EXCEEDED');
            $uuids = array_values(array_unique(array_merge($uuids, array_column($lineInvoices,'uuid_factura'))));
            if (count($uuids) > 2000) throw new \DomainException('UC082_INVOICE_LIMIT_EXCEEDED');
            $invoices = [];
            if ($uuids !== []) {
                $marks = implode(',', array_fill(0, count($uuids), '?'));
                $invoices = $this->rows($db, "SELECT UUID_FACTURA AS uuid_factura
                    FROM factura WHERE UUID_FACTURA IN ($marks) ORDER BY UUID_FACTURA", $uuids);
            }
            return ['sif_relations' => $relations, 'sif_invoices' => $invoices];
        });
        $webData = $this->read($web, function (PDO $db) use ($ids): array {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            return ['legacy_inscriptions' => $this->rows($db,
                "SELECT ID AS id FROM inscripcions WHERE ID IN ($marks) ORDER BY ID", $ids)];
        });
        $manifest = ['scope_key' => $environment . ':INSCRIPCIO:' . hash('sha256', json_encode($ids)),
            'rule_version' => 'UC082-IDENTITY-V2', 'idempotency_key' => $key,
            'actor_id' => $actor['actor_id'], 'correlation_id' => $actor['correlation_id'], 'sources' => []];
        $bytes = [];
        foreach (['SIF' => $sifData, 'WEB' => $webData] as $name => $data) {
            $data['system'] = $name;
            $data['scope_ids'] = $ids;
            $data['environment'] = $environment;
            $bytes[$name] = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($bytes[$name]) > 5_000_000) throw new \DomainException('UC082_SOURCE_BYTES_LIMIT');
            $manifest['sources'][$name] = ['captured_at' => $data['captured_at'],
                'cursor' => hash('sha256', $bytes[$name]), 'scope_complete' => true];
        }
        return ['manifest' => $manifest, 'sif' => $bytes['SIF'], 'web' => $bytes['WEB']];
    }

    public static function scope(array $scope): array
    {
        if (!array_is_list($scope) || $scope === [] || count($scope) > 1000) {
            throw new \InvalidArgumentException('UC082_SCOPE_LIMIT');
        }
        $ids = [];
        foreach ($scope as $id) {
            if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id)
                || (strlen((string) $id) === 10 && strcmp((string) $id, '2147483647') > 0)
                || isset($ids[(string) $id])) throw new \InvalidArgumentException('UC082_INVALID_SCOPE');
            $ids[(string) $id] = (string) $id;
        }
        uksort($ids, static fn($a, $b): int => (int) $a <=> (int) $b);
        return array_values($ids);
    }

    private function assertTransactionalTables(PDO $db, array $required): void
    {
        $marks = implode(',', array_fill(0, count($required), '?'));
        $rows = $this->rows($db,
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($marks)", $required);
        $seen = [];
        foreach ($rows as $row) {
            $table = $row['TABLE_NAME'] ?? null;
            if (!is_string($table) || !in_array($table, $required, true)
                || isset($seen[$table]) || strcasecmp((string)($row['ENGINE'] ?? ''), 'InnoDB') !== 0) {
                throw new \DomainException('UC082_SOURCE_TABLE_NOT_TRANSACTIONAL');
            }
            $seen[$table] = true;
        }
        if (count($seen) !== count($required)) {
            throw new \DomainException('UC082_SOURCE_TABLE_NOT_TRANSACTIONAL');
        }
    }

    private function read(PDO $db, callable $reader): array
    {
        if ($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false
            || $db->exec('SET TRANSACTION READ ONLY') === false || !$db->beginTransaction()) {
            throw new \RuntimeException('UC082_CAPTURE_BEGIN_FAILED');
        }
        try {
            $started = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
            $result = $reader($db);
            $result['captured_at'] = $started;
            if (!$db->commit()) throw new \RuntimeException('UC082_CAPTURE_COMMIT_FAILED');
            // The bound completion instant must be AFTER a successful commit.
            // An earlier pre-commit clock could falsely certify posterior reads.
            $result['read_finished_at'] = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z');
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private function rows(PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if ($stmt === false || !$stmt->execute($args)) throw new \RuntimeException('UC082_CAPTURE_READ_FAILED');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
