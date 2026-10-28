<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

/** Private UC035 grants only. Fiscal tables are read, never mutated. */
final class FiscalAuditGrantRepository
{
    private const COLUMNS = 'UUID_GRANT, TOKEN_HASH, BENEFICIARY_ACTOR_ID, GRANTED_BY,
        VALID_FROM, VALID_UNTIL, CAN_EXPORT, REASON, VERSION,
        REVOKED_AT, REVOKED_BY, REVOKE_REASON, CREATED_AT, CREATE_REQUEST_ID, AUTHORIZATION_DIGEST';

    public function find(\PDO $db, string $uuid, string $lock = 'share'): ?array
    {
        return $this->one($db, 'SELECT ' . self::COLUMNS . ' FROM fiscal_audit_grant
            WHERE UUID_GRANT = ?' . $this->lock($db, $lock), [$uuid]);
    }

    public function findByRequest(\PDO $db, string $requestId): ?array
    {
        return $this->one($db, 'SELECT ' . self::COLUMNS . ' FROM fiscal_audit_grant
            WHERE CREATE_REQUEST_ID = ?' . $this->lock($db, 'update'), [$requestId]);
    }

    public function findEquivalent(\PDO $db, string $digest): ?array
    {
        return $this->one($db, 'SELECT ' . self::COLUMNS . ' FROM fiscal_audit_grant
            WHERE AUTHORIZATION_DIGEST = ?' . $this->lock($db, 'update'), [$digest]);
    }

    public function invoices(\PDO $db, string $uuid): array
    {
        return $this->rows($db, 'SELECT UUID_FACTURA FROM fiscal_audit_grant_invoice
            WHERE UUID_GRANT = ? ORDER BY UUID_FACTURA LIMIT 101', [$uuid]);
    }

    public function existingInvoices(\PDO $db, array $uuids): array
    {
        if ($uuids === [] || count($uuids) > 100) throw new \InvalidArgumentException('Invalid grant scope size');
        return $this->rows($db, 'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA IN ('
            . implode(',', array_fill(0, count($uuids), '?')) . ') ORDER BY UUID_FACTURA', $uuids);
    }

    public function insert(\PDO $db, array $grant, array $invoices): void
    {
        $this->write($db, 'INSERT INTO fiscal_audit_grant (' . self::COLUMNS . ')
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $grant['UUID_GRANT'], $grant['TOKEN_HASH'], $grant['BENEFICIARY_ACTOR_ID'], $grant['GRANTED_BY'],
                $grant['VALID_FROM'], $grant['VALID_UNTIL'], $grant['CAN_EXPORT'], $grant['REASON'], $grant['VERSION'],
                $grant['REVOKED_AT'], $grant['REVOKED_BY'], $grant['REVOKE_REASON'], $grant['CREATED_AT'],
                $grant['CREATE_REQUEST_ID'], $grant['AUTHORIZATION_DIGEST'],
            ]);
        foreach ($invoices as $invoice) {
            $this->write($db, 'INSERT INTO fiscal_audit_grant_invoice (UUID_GRANT, UUID_FACTURA) VALUES (?, ?)',
                [$grant['UUID_GRANT'], $invoice]);
        }
    }

    public function revoke(\PDO $db, string $uuid, string $version, string $actor, string $reason, string $at): void
    {
        $this->write($db, 'UPDATE fiscal_audit_grant SET REVOKED_AT = ?, REVOKED_BY = ?,
                REVOKE_REASON = ?, VERSION = VERSION + 1
            WHERE UUID_GRANT = ? AND VERSION = CAST(? AS SIGNED) AND REVOKED_AT IS NULL',
            [$at, $actor, $reason, $uuid, $version]);
    }

    public function page(\PDO $db, ?string $beneficiary, ?string $after, int $limit): array
    {
        if ($limit < 1 || $limit > 101) throw new \InvalidArgumentException('Invalid grant page size');
        $where = [];
        $parameters = [];
        if ($beneficiary !== null) { $where[] = 'BENEFICIARY_ACTOR_ID = ?'; $parameters[] = $beneficiary; }
        if ($after !== null) { $where[] = 'UUID_GRANT > ?'; $parameters[] = $after; }
        return $this->rows($db, 'SELECT ' . self::COLUMNS . ' FROM fiscal_audit_grant'
            . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
            . ' ORDER BY UUID_GRANT LIMIT ' . (string) $limit, $parameters);
    }

    public function activity(\PDO $db, string $uuid, string $after, int $limit): array
    {
        if ($limit < 1 || $limit > 101) throw new \InvalidArgumentException('Invalid activity page size');
        try {
            $grant = match ($db->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'mysql' => "CAST(JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.fiscal_audit_grant.grant_id')) AS BINARY) = CAST(? AS BINARY)",
                'sqlite' => "json_extract(CHANGESET_JSON, '$.fiscal_audit_grant.grant_id') = ? COLLATE BINARY",
                default => throw new \RuntimeException('Unsupported activity database'),
            };
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal audit grant activity unavailable');
        }
        // Do not feed this activity read back into its own result (limit=1 would
        // otherwise create an endless sequence). Its access is still journalled.
        return $this->rows($db, 'SELECT ID, UUID_EVENT, REQUEST_ID, ACTION, RESULT,
                RESOURCE_TYPE, RESOURCE_ID, ACTOR_ID, ACTOR_ROLE, OCCURRED_AT, CHANGESET_JSON FROM sif_audit_event
            WHERE ' . $grant . ' AND ID > CAST(? AS SIGNED)
                AND ACTION IN (\'VIEW_FISCAL_HISTORY\', \'SEARCH_FISCAL_RECORDS\', \'VIEW_FISCAL_RECORD\',
                    \'VERIFY_FISCAL_CHAIN\', \'EXPORT_FISCAL_QUERY\', \'CREATE_FISCAL_AUDIT_GRANT\', \'REVOKE_FISCAL_AUDIT_GRANT\')
            ORDER BY ID LIMIT ' . (string) $limit, [$uuid, $after]);
    }

    private function lock(\PDO $db, string $kind): string
    {
        if (!in_array($kind, ['share', 'update'], true)) throw new \InvalidArgumentException('Invalid grant lock');
        try {
            return match ($db->getAttribute(\PDO::ATTR_DRIVER_NAME)) {
                'mysql' => $kind === 'update' ? ' FOR UPDATE' : ' LOCK IN SHARE MODE',
                'sqlite' => '', // SQLite's caller transaction serializes the synthetic tests.
                default => throw new \RuntimeException('Unsupported grant database'),
            };
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal audit grant locking is unavailable');
        }
    }

    private function one(\PDO $db, string $sql, array $parameters): ?array
    {
        $rows = $this->rows($db, $sql, $parameters);
        if (count($rows) > 1) throw SifException::unavailable('Fiscal audit grant identity is ambiguous');
        return $rows[0] ?? null;
    }

    private function rows(\PDO $db, string $sql, array $parameters): array
    {
        try {
            $this->transaction($db);
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute($parameters)) throw new \RuntimeException('Grant read failed');
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if ((string) $statement->errorCode() !== '00000') throw new \RuntimeException('Grant read incomplete');
            $this->transaction($db);
            return $rows;
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal audit grant data unavailable');
        }
    }

    private function write(\PDO $db, string $sql, array $parameters): void
    {
        try {
            $this->transaction($db);
            $statement = $db->prepare($sql);
            if ($statement === false || !$statement->execute($parameters)
                || $statement->rowCount() !== 1 || (string) $statement->errorCode() !== '00000') {
                throw new \RuntimeException('Grant write was not acknowledged');
            }
            $this->transaction($db);
        } catch (\Throwable) {
            throw SifException::unavailable('Fiscal audit grant persistence unavailable');
        }
    }

    private function transaction(\PDO $db): void
    {
        if (!$db->inTransaction()) throw new \RuntimeException('Grant transaction required');
    }
}
