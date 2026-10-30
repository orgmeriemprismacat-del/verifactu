<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/** Qualify visible trigger metadata using direct grants of CURRENT_USER only. */
final class DirectTriggerMetadataVisibility
{
    /** @param list<string> $tables */
    public function assertForTables(\PDO $db, array $tables, bool $requireWholeSchema = false): void
    {
        if ($tables === [] || count(array_unique($tables)) !== count($tables)) {
            throw new \RuntimeException('MySQL trigger visibility requires distinct table names');
        }
        foreach ($tables as $name) {
            if (!is_string($name) || preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/D', $name) !== 1) {
                throw new \RuntimeException('MySQL trigger visibility table name is not qualified');
            }
        }
        $account = $this->scalar($db, 'SELECT CURRENT_USER()');
        $at = is_string($account) ? strrpos($account, '@') : false;
        $username = $at === false ? '' : substr($account, 0, $at);
        $host = $at === false ? '' : substr($account, $at + 1);
        if (preg_match('/^[a-zA-Z0-9_.-]+$/D', $username) !== 1
            || preg_match('/^[a-zA-Z0-9_.:%-]+$/D', $host) !== 1
        ) {
            throw new \RuntimeException('MySQL trigger visibility is not qualified for this account');
        }
        // The supported alphabet contains no SQL quote or escape.
        $grantee = "'" . $username . "'@'" . $host . "'";
        $partialRevokes = $this->scalar($db, 'SELECT @@partial_revokes');
        if (!in_array($partialRevokes, [0, 1, '0', '1'], true)) {
            throw new \RuntimeException('MySQL trigger visibility cannot qualify partial revokes');
        }
        $in = implode(',', array_fill(0, count($tables), '?'));
        $statement = $db->prepare(
            "SELECT 'GLOBAL' AS GRANT_SCOPE,NULL AS TABLE_NAME
               FROM information_schema.USER_PRIVILEGES
              WHERE BINARY GRANTEE=BINARY ? AND PRIVILEGE_TYPE='TRIGGER'
             UNION ALL
             SELECT 'SCHEMA' AS GRANT_SCOPE,NULL AS TABLE_NAME
               FROM information_schema.SCHEMA_PRIVILEGES
              WHERE BINARY GRANTEE=BINARY ? AND BINARY TABLE_SCHEMA=BINARY DATABASE() AND PRIVILEGE_TYPE='TRIGGER'
             UNION ALL
             SELECT 'TABLE' AS GRANT_SCOPE,TABLE_NAME
               FROM information_schema.TABLE_PRIVILEGES
              WHERE BINARY GRANTEE=BINARY ? AND BINARY TABLE_SCHEMA=BINARY DATABASE() AND TABLE_NAME IN ($in)
                AND PRIVILEGE_TYPE='TRIGGER'"
        );
        if (!$statement instanceof \PDOStatement
            || $statement->execute(array_merge([$grantee, $grantee, $grantee], $tables)) !== true
        ) {
            throw new \RuntimeException('MySQL trigger visibility grant query failed');
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        // Silent PDO may return plausible rows and still report a failed SELECT.
        // Grant visibility is authority evidence: only a clean SQLSTATE qualifies.
        if ($statement->errorCode() !== '00000') {
            throw new \RuntimeException('MySQL trigger visibility grant SQLSTATE is not qualified');
        }
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new \RuntimeException('MySQL trigger visibility grant result is not qualified');
        }
        $covered = [];
        $wholeSchema = false;
        foreach ($rows as $row) {
            if (!is_array($row) || array_keys($row) !== ['GRANT_SCOPE', 'TABLE_NAME']) {
                throw new \RuntimeException('MySQL trigger visibility grant metadata is not qualified');
            }
            if (in_array($row['GRANT_SCOPE'], ['GLOBAL', 'SCHEMA'], true) && $row['TABLE_NAME'] === null) {
                if ($row['GRANT_SCOPE'] === 'SCHEMA' || (int) $partialRevokes === 0) $wholeSchema = true;
            } elseif ($row['GRANT_SCOPE'] === 'TABLE' && in_array($row['TABLE_NAME'], $tables, true)) {
                $covered[$row['TABLE_NAME']] = true;
            } else {
                throw new \RuntimeException('MySQL trigger visibility grant scope is not qualified');
            }
        }
        if ($requireWholeSchema && !$wholeSchema) {
            throw new \RuntimeException('MySQL trigger visibility requires a direct schema-wide grant to qualify schema-wide constraint names');
        }
        if (!$wholeSchema && count($covered) !== count($tables)) {
            throw new \RuntimeException('MySQL trigger visibility requires direct TRIGGER grants for every selected table');
        }
    }

    private function scalar(\PDO $db, string $sql): mixed
    {
        $statement = $db->query($sql);
        if (!$statement instanceof \PDOStatement) {
            throw new \RuntimeException('MySQL trigger visibility scalar query failed');
        }
        $value = $statement->fetchColumn();
        // CURRENT_USER() and @@partial_revokes always return one scalar row.
        // 02000 or silent HY000 cannot be used to qualify direct grants.
        if ($statement->errorCode() !== '00000') {
            throw new \RuntimeException('MySQL trigger visibility scalar SQLSTATE is not qualified');
        }
        return $value;
    }
}
