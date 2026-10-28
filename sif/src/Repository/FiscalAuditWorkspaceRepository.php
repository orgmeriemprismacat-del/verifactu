<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** UC035 SELECT-only keyset readers. Every call belongs to the caller's snapshot. */
final class FiscalAuditWorkspaceRepository
{
    private const RECORD = 'r.ID, r.UUID_FACTURA, r.FISCAL_ORDER, r.TIPUS_REGISTRE,
        r.HASH_FACT, r.HASH_FACT_ANT, r.PAYLOAD_JSON, r.AEAT_RESPONSE_JSON,
        r.ESTAT_AEAT, r.DATE_CREATED, r.DATE_SENT,
        p.FISCAL_ORDER AS PREVIOUS_FISCAL_ORDER, p.HASH_FACT AS PREVIOUS_RECORD_HASH,
        p.HASH_FACT_ANT AS PREVIOUS_RECORD_PREVIOUS_HASH, p.PAYLOAD_JSON AS PREVIOUS_PAYLOAD_JSON';
    private const JOINS = ' FROM factura_registres r
        LEFT JOIN factura_registres p ON p.FISCAL_ORDER = CASE
            WHEN r.FISCAL_ORDER > 1 THEN r.FISCAL_ORDER - 1 ELSE NULL END';
    private const QUEUE = 'ID, UUID_FACTURA, PAYLOAD_JSON, STATUS, ATTEMPTS,
        NEXT_RETRY_AT, SENT_AT, AEAT_ERROR_CODE';
    private const ATTEMPT = 'a.ID, a.UUID_ATTEMPT, a.FACTURA_REGISTRE_ID, a.FISCAL_QUEUE_ID,
        a.ATTEMPT_NO, a.ENVIRONMENT, a.ENDPOINT_CODE, a.STATUS, a.RESPONSE_CODE,
        a.RESPONSE_CSV, a.ERROR_CODE, a.STARTED_AT, a.FINISHED_AT';
    private const ATTEMPT_INVOICE = ' FROM aeat_submission_attempt a
        LEFT JOIN factura_registres r ON r.ID = a.FACTURA_REGISTRE_ID
        WHERE (r.UUID_FACTURA = ? OR a.FISCAL_QUEUE_ID IN
            (SELECT ID FROM fiscal_queue WHERE UUID_FACTURA = ?))';

    public function invoice(\PDO $db, string $uuid): array
    {
        return $this->one($db, 'SELECT UUID_FACTURA, NUM_VISIBLE, ESTAT_FACTURA,
            ESTAT_COBRAMENT, ESTAT_AEAT FROM factura WHERE UUID_FACTURA = ?', [$uuid])
            ?? throw SifException::notFound('Fiscal invoice not found');
    }

    public function record(\PDO $db, string $id, bool $evidence = false, ?array $invoiceUuids = null): ?array
    {
        [$scope, $scopeParameters] = $this->invoiceScope($invoiceUuids, 'r.UUID_FACTURA');
        return $this->one($db, 'SELECT ' . self::RECORD . ($evidence ? ', r.XML_PAYLOAD' : '')
            . self::JOINS . ' WHERE r.ID = CAST(? AS SIGNED)' . $scope, [$id, ...$scopeParameters]);
    }

    public function recordAt(\PDO $db, string $order): ?array
    {
        return $this->one($db, 'SELECT ' . self::RECORD . self::JOINS . ' WHERE r.FISCAL_ORDER = CAST(? AS SIGNED)', [$order]);
    }

    public function chain(\PDO $db): array
    {
        return [
            'chain_head' => $this->one($db,
                'SELECT LAST_FISCAL_ORDER, LAST_HASH FROM fiscal_chain_state WHERE ID = 1'),
            'latest_record' => $this->one($db, 'SELECT ID, UUID_FACTURA, FISCAL_ORDER,
                HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC, ID DESC LIMIT 1'),
        ];
    }

    public function scopedLatest(\PDO $db, array $invoiceUuids): ?array
    {
        [$scope, $parameters] = $this->invoiceScope($invoiceUuids, 'UUID_FACTURA');
        return $this->one($db, 'SELECT ID, UUID_FACTURA, FISCAL_ORDER, HASH_FACT,
            HASH_FACT_ANT, PAYLOAD_JSON FROM factura_registres WHERE 1 = 1' . $scope
            . ' ORDER BY FISCAL_ORDER DESC, ID DESC LIMIT 1', $parameters);
    }

    public function records(\PDO $db, array $filters, string $after, string $upper, int $limit,
        bool $firstPage = false, string $afterId = '0', ?array $invoiceUuids = null): array
    {
        // No positive lower bound on the first page: malformed orders must remain
        // visible as diagnostics, not disappear from an apparently complete history.
        $where = ['r.FISCAL_ORDER <= CAST(? AS SIGNED)'];
        $parameters = [$upper];
        if (!$firstPage) {
            $where[] = '(r.FISCAL_ORDER > CAST(? AS SIGNED) OR (r.FISCAL_ORDER = CAST(? AS SIGNED) AND r.ID > CAST(? AS SIGNED)))';
            array_push($parameters, $after, $after, $afterId);
        }
        foreach (['uuid_factura' => 'r.UUID_FACTURA', 'record_id' => 'r.ID',
            'number' => 'f.NUM_VISIBLE', 'aeat_state' => 'r.ESTAT_AEAT'] as $key => $column) {
            if (isset($filters[$key])) {
                $where[] = $column . ($key === 'record_id' ? ' = CAST(? AS SIGNED)' : ' = ?');
                $parameters[] = $filters[$key];
            }
        }
        if (isset($filters['from'])) { $where[] = 'r.DATE_CREATED >= ?'; $parameters[] = $filters['from'] . ' 00:00:00'; }
        if (isset($filters['to'])) {
            // Half-open upper bound includes fractional seconds on the last day.
            if ($filters['to'] === '9999-12-31') {
                // The successor is outside MySQL DATETIME's four-digit year domain.
                $where[] = 'r.DATE_CREATED <= ?';
                $parameters[] = '9999-12-31 23:59:59.999999';
            } else {
                $where[] = 'r.DATE_CREATED < ?';
                $parameters[] = (new \DateTimeImmutable($filters['to'], new \DateTimeZone('UTC')))
                    ->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
            }
        }
        [$scope, $scopeParameters] = $this->invoiceScope($invoiceUuids, 'r.UUID_FACTURA');
        return $this->rows($db, 'SELECT ' . self::RECORD
            . ', f.NUM_VISIBLE AS INVOICE_NUMBER, f.ESTAT_FACTURA AS INVOICE_STATE,
                f.ESTAT_COBRAMENT AS PAYMENT_STATE, f.ESTAT_AEAT AS INVOICE_AEAT_STATE'
            . self::JOINS . ' LEFT JOIN factura f ON f.UUID_FACTURA = r.UUID_FACTURA
                WHERE ' . implode(' AND ', $where) . $scope . ' ORDER BY r.FISCAL_ORDER, r.ID LIMIT ' . $this->limit($limit),
            [...$parameters, ...$scopeParameters]);
    }

    public function queue(\PDO $db, string $id): ?array
    {
        return $this->one($db, 'SELECT ' . self::QUEUE . ' FROM fiscal_queue WHERE ID = CAST(? AS SIGNED)', [$id]);
    }

    public function queueUpper(\PDO $db, string $uuid): string
    {
        return (string) ($this->one($db, 'SELECT MAX(ID) AS N FROM fiscal_queue WHERE UUID_FACTURA = ?', [$uuid])['N'] ?? '0');
    }

    public function queues(\PDO $db, string $uuid, string $after, string $upper, int $limit, bool $firstPage = false): array
    {
        return $this->rows($db, 'SELECT ' . self::QUEUE . ' FROM fiscal_queue
            WHERE UUID_FACTURA = ? AND ID <= CAST(? AS SIGNED)' . ($firstPage ? '' : ' AND ID > CAST(? AS SIGNED)')
            . ' ORDER BY ID LIMIT ' . $this->limit($limit),
            $firstPage ? [$uuid, $upper] : [$uuid, $upper, $after]);
    }

    public function attemptUpper(\PDO $db, string $uuid): string
    {
        return (string) ($this->one($db, 'SELECT MAX(a.ID) AS N' . self::ATTEMPT_INVOICE, [$uuid, $uuid])['N'] ?? '0');
    }

    public function attempts(\PDO $db, string $uuid, string $after, string $upper, int $limit, bool $firstPage = false): array
    {
        return $this->rows($db, 'SELECT ' . self::ATTEMPT . self::ATTEMPT_INVOICE
            . ' AND a.ID <= CAST(? AS SIGNED)' . ($firstPage ? '' : ' AND a.ID > CAST(? AS SIGNED)')
            . ' ORDER BY a.ID LIMIT ' . $this->limit($limit),
            $firstPage ? [$uuid, $uuid, $upper] : [$uuid, $uuid, $upper, $after]);
    }

    private function limit(int $limit): string
    {
        if ($limit < 1 || $limit > 101) throw new \InvalidArgumentException('Invalid internal page size');
        return (string) $limit;
    }

    private function invoiceScope(?array $invoiceUuids, string $column): array
    {
        if ($invoiceUuids === null) return ['', []];
        if (!array_is_list($invoiceUuids) || count($invoiceUuids) < 1 || count($invoiceUuids) > 100) {
            throw SifException::forbidden('Fiscal query scope is invalid');
        }
        foreach ($invoiceUuids as $uuid) {
            if (!is_string($uuid) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid)) {
                throw SifException::forbidden('Fiscal query scope is invalid');
            }
        }
        return [' AND ' . $column . ' IN (' . implode(',', array_fill(0, count($invoiceUuids), '?')) . ')', $invoiceUuids];
    }

    private function one(\PDO $db, string $sql, array $parameters = []): ?array
    {
        $rows = $this->rows($db, $sql, $parameters);
        if (count($rows) > 1) throw SifException::unavailable('Fiscal audit identity is ambiguous');
        return $rows[0] ?? null;
    }

    private function rows(\PDO $db, string $sql, array $parameters): array
    {
        if (!$db->inTransaction()) throw SifException::unavailable('Fiscal audit snapshot required');
        try {
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute($parameters)) throw new \RuntimeException('Read failed');
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || (string) $statement->errorCode() !== '00000') throw new \RuntimeException('Read incomplete');
            return $rows;
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal audit data unavailable');
        }
    }
}
