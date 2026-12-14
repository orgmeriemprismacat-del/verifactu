<?php
declare(strict_types=1);

require_once __DIR__ . '/IntranetPendingNoticeObservationPolicy.php';

final class IntranetPendingNoticeObservationWriter
{
    public static function connect(): PDO
    {
        require_once __DIR__ . '/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV') !== 'development'
            || getenv('INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED') !== '1') {
            throw new RuntimeException('NOTICE_OBSERVATIONS_NOT_ENABLED', 503);
        }
        $prefix = 'INTRA_PENDING_NOTICE_OBSERVATIONS_DB_';
        $dsn = getenv($prefix . 'DSN');
        $user = getenv($prefix . 'USER');
        $password = getenv($prefix . 'PASSWORD');
        if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:')
            || !is_string($user) || trim($user) === '' || !is_string($password) || $password === '') {
            throw new RuntimeException('NOTICE_OBSERVATIONS_CREDENTIALS_MISSING', 503);
        }
        foreach (['SIF_LEGACY_DB_USER','SIF_LEGACY_INTRANET_DB_USER','INTRA_PENDING_NOTICE_DB_USER',
            'INTRA_PENDING_NOTICE_WORKER_DB_USER'] as $name) {
            $other = getenv($name);
            if (is_string($other) && strcasecmp(trim($user), trim($other)) === 0) {
                throw new RuntimeException('NOTICE_OBSERVATIONS_DEDICATED_WRITER_REQUIRED', 503);
            }
        }
        $options = [];
        foreach (explode(';', substr($dsn, 6)) as $part) {
            if (!str_contains($part, '=')) throw new RuntimeException('NOTICE_OBSERVATIONS_DSN_INVALID', 503);
            [$key, $value] = array_map('trim', explode('=', $part, 2));
            if (!in_array($key, ['host','port','dbname','charset'], true) || $value === '' || isset($options[$key])) {
                throw new RuntimeException('NOTICE_OBSERVATIONS_DSN_INVALID', 503);
            }
            $options[$key] = $value;
        }
        $port = $options['port'] ?? '3306';
        if (($options['dbname'] ?? '') !== 'web_dev' || ($options['charset'] ?? '') !== 'utf8mb4'
            || !isset($options['host']) || !ctype_digit($port) || (int)$port < 1 || (int)$port > 65535) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_DB_TARGET_DENIED', 503);
        }
        return new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        ]);
    }

    public static function save(PDO $db, array $input): array
    {
        $input = IntranetPendingNoticeObservationPolicy::input($input);
        if (getenv('SIF_ENV') !== 'development' || getenv('INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED') !== '1'
            || $db->inTransaction() || $db->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw new RuntimeException('NOTICE_OBSERVATIONS_DB_TARGET_DENIED', 503);
        }
        // The narrow writer needs only column-level SELECT and UPDATE(OBSERVACIONS).
        // Both participating tables must support transactional row locks.
        $tables = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','curs')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($tables) !== 2 || ($tables['inscripcions'] ?? '') !== 'InnoDB' || ($tables['curs'] ?? '') !== 'InnoDB') {
            throw new RuntimeException('NOTICE_OBSERVATIONS_ENGINE_UNSUPPORTED', 503);
        }
        // Reject ambiguous enrollment identifiers before any write.
        $uniqueId = $db->query("SELECT INDEX_NAME FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND NON_UNIQUE=0
            GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MAX(COLUMN_NAME)='ID' AND MAX(SUB_PART) IS NULL")->fetchAll();
        if ($uniqueId === []) throw new RuntimeException('NOTICE_OBSERVATIONS_ID_NOT_UNIQUE', 503);
        $columns = $db->query("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_OCTET_LENGTH
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='inscripcions' AND COLUMN_NAME='OBSERVACIONS'")->fetchAll();
        if (count($columns) !== 1 || !in_array($columns[0]['DATA_TYPE'], ['varchar','tinytext','text','mediumtext','longtext'], true)) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_SCHEMA_UNAVAILABLE', 503);
        }
        IntranetPendingNoticeObservationPolicy::assertFits($input['observacions'],
            (int)$columns[0]['CHARACTER_MAXIMUM_LENGTH'], (int)$columns[0]['CHARACTER_OCTET_LENGTH']);
        // The DBA must also verify no invisible/unreviewed triggers before activation.
        if ((int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='inscripcions'")->fetchColumn() !== 0) {
            throw new RuntimeException('NOTICE_OBSERVATIONS_TRIGGERS_UNREVIEWED', 503);
        }

        $db->beginTransaction();
        try {
            // Lock the enrollment AND matching pending edition. Check exact edition
            // and eligibility again on every save, independently of the browser.
            $select = $db->prepare("SELECT i.OBSERVACIONS FROM inscripcions i INNER JOIN curs c
                ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES
                WHERE i.ID=? AND BINARY i.CURS=BINARY ? AND i.`ANY`=? AND BINARY CAST(i.MES AS CHAR)=BINARY ?
                AND i.`INSC CURS`='0' AND c.ESTAT='P' AND c.CURS NOT LIKE '%0%' LIMIT 2 FOR UPDATE OF i FOR SHARE OF c");
            $args = [$input['id_insc'], $input['curs'], $input['any'], $input['mes']];
            $select->execute($args);
            $rows = $select->fetchAll();
            $select->closeCursor();
            if (count($rows) !== 1) throw new RuntimeException('NOTICE_OBSERVATIONS_SCOPE_CHANGED', 409);
            $current = $rows[0]['OBSERVACIONS'] === null ? null : (string)$rows[0]['OBSERVACIONS'];
            IntranetPendingNoticeObservationPolicy::assertCurrent($current, $input['version']);
            $value = $input['observacions'];
            $changed = $current !== $value;
            if ($changed) {
                // No other column is assigned. Verify exactly one changed row and
                // exact round trip, so encoding/truncation errors cannot commit.
                $update = $db->prepare('UPDATE inscripcions SET OBSERVACIONS=? WHERE ID=?');
                $update->execute([$value, $input['id_insc']]);
                if ($update->rowCount() !== 1) throw new RuntimeException('NOTICE_OBSERVATIONS_WRITE_FAILED', 503);
                $select->execute($args);
                $after = $select->fetchAll();
                $select->closeCursor();
                if (count($after) !== 1 || $after[0]['OBSERVACIONS'] !== $value) {
                    throw new RuntimeException('NOTICE_OBSERVATIONS_ROUNDTRIP_FAILED', 503);
                }
            }
            $db->commit();
            return ['id_insc'=>$input['id_insc'], 'observacions'=>$value,
                'version'=>IntranetPendingNoticeObservationPolicy::version($value), 'mutation_performed'=>$changed];
        } catch (Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
