<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Read-only explanation of migration-ledger drift, never a migration executor.
 * Object names are evidence of presence only, not of schema equivalence.
 * SQL classification is deliberately conservative and does not validate SQL
 * syntax, data backfills, constraints, trigger behaviour or execution history.
 */
final class MigrationReconciliationPlan
{
    private const BOOTSTRAP = 'sif_dev_full_2026-10-11.sql';
    private const MAX_FILES = 512;
    private const MAX_FILE_BYTES = 1048576;
    private const MAX_MIGRATION_BYTES = 8388608;

    public function __construct(private string $databaseDir) {}

    /**
     * @param array<string,string> $actualLedger Migration basename => SHA256.
     * @param list<string> $tables Names returned by information_schema.TABLES.
     * @param array<string,list<string>> $columns Table => observed column names.
     */
    public function inspect(array $actualLedger, array $tables, array $columns): array
    {
        $report = [
            'ok' => false,
            'mode' => 'READ_ONLY',
            'auto_apply_allowed' => false,
            'schema_equivalence_verified' => false,
            'sql_syntax_verified' => false,
            'bootstrap_provenance' => null,
            'seed_provenance' => null,
            'summary' => null,
            'pending_migrations' => [],
            'issues' => [],
        ];

        try {
            $this->validateObservation($actualLedger, $tables, $columns);
            $files = $this->sqlFiles('migrations', false);
            $sources = [];
            $sourceBytes = 0;
            foreach ($files as $name => $file) {
                $raw = $this->readSource($file);
                $sourceBytes += strlen($raw);
                if ($sourceBytes > self::MAX_MIGRATION_BYTES) {
                    throw new \RuntimeException('SOURCE_INVENTORY_UNAVAILABLE');
                }
                $sql = $this->withoutComments($raw);
                $sources[$name] = [
                    'hash' => hash('sha256', $raw),
                    'inventory' => $this->classify($sql, $tables, $columns),
                ];
            }
            $bootstrapRaw = $this->readSource(
                $this->databaseDir . '/bootstrap/' . self::BOOTSTRAP
            );
            $bootstrap = $this->withoutComments($bootstrapRaw);
            $bootstrapLedger = $this->bootstrapLedger($bootstrap);
            $bootstrapSourceMatch = true;
            foreach ($bootstrapLedger as $name => $hash) {
                if (!isset($sources[$name]) || !hash_equals($sources[$name]['hash'], $hash)) {
                    $bootstrapSourceMatch = false;
                }
            }
            $sortedActual = $actualLedger;
            ksort($sortedActual, SORT_STRING);
            $report['bootstrap_provenance'] = [
                'file' => self::BOOTSTRAP,
                'registered_migration_count' => count($bootstrapLedger),
                'source_hashes_match' => $bootstrapSourceMatch,
                'actual_ledger_exact_match' => $bootstrapSourceMatch
                    && $sortedActual === $bootstrapLedger,
                // An identical ledger does not prove which importer executed.
                'import_execution_proven' => false,
            ];
            if (!$bootstrapSourceMatch) {
                $report['issues'][] = 'BOOTSTRAP_SOURCE_HASH_MISMATCH';
            }

            $seedSources = [];
            $seedBytes = 0;
            foreach ($this->sqlFiles('seeds', false) as $name => $file) {
                $raw = $this->readSource($file);
                $seedBytes += strlen($raw);
                if ($seedBytes > self::MAX_MIGRATION_BYTES) {
                    throw new \RuntimeException('SOURCE_INVENTORY_UNAVAILABLE');
                }
                $this->withoutComments($raw);
                $seedSources[] = [
                    'file' => $name,
                    'sql_present_in_bootstrap' => str_contains(
                        str_replace("\r\n", "\n", $bootstrapRaw),
                        trim(str_replace("\r\n", "\n", $raw))
                    ),
                ];
            }
            $report['seed_provenance'] = [
                'sources' => $seedSources,
                'bootstrap_has_seed_ledger_insert' => preg_match(
                    '/\bINSERT\s+INTO\s+`?sif_seed_migration`?\b/i', $bootstrap
                ) === 1,
                'seed_ledger_table_present' => in_array('sif_seed_migration', $tables, true),
                'seed_ledger_rows_assessed' => false,
                'seed_execution_proven' => false,
                'fiscal_chain_state_assessed' => false,
                'initial_seed_replay_allowed' => false,
                'required_verification' => 'VERIFY_SEED_LEDGER_AND_FISCAL_CHAIN_SEPARATELY',
            ];

            $hashMismatch = 0;
            $unknown = 0;
            $matched = 0;
            foreach ($actualLedger as $name => $hash) {
                if (!isset($sources[$name])) {
                    ++$unknown;
                } elseif (!hash_equals($sources[$name]['hash'], $hash)) {
                    ++$hashMismatch;
                } else {
                    ++$matched;
                }
            }
            $conflictCount = 0;
            foreach ($sources as $name => $source) {
                if (array_key_exists($name, $actualLedger)) {
                    continue;
                }
                $item = $source['inventory'];
                if ($item['replay_conflict_detected']) {
                    ++$conflictCount;
                }
                $report['pending_migrations'][$name] = $item;
            }
            $report['summary'] = [
                'source_migration_count' => count($sources),
                'registered_migration_count' => count($actualLedger),
                'registered_hash_match_count' => $matched,
                'pending_count' => count($report['pending_migrations']),
                'hash_mismatch_count' => $hashMismatch,
                'unknown_registration_count' => $unknown,
                'pending_replay_conflict_count' => $conflictCount,
            ];
            if ($hashMismatch > 0) $report['issues'][] = 'REGISTERED_MIGRATION_HASH_MISMATCH';
            if ($unknown > 0) $report['issues'][] = 'UNKNOWN_MIGRATION_REGISTRATION';
            // ok means the assessment completed, never permission to execute.
            $report['ok'] = $report['issues'] === [];
        } catch (\Throwable $exception) {
            $allowed = [
                'OBSERVATION_INVALID', 'SOURCE_INVENTORY_UNAVAILABLE',
                'SOURCE_UNREADABLE', 'SOURCE_SQL_LEXICAL_INVALID',
                'SOURCE_SQL_UNCLASSIFIED', 'BOOTSTRAP_LEDGER_MALFORMED',
            ];
            $code = in_array($exception->getMessage(), $allowed, true)
                ? $exception->getMessage() : 'RECONCILIATION_ASSESSMENT_UNAVAILABLE';
            $report['issues'][] = $code;
            $report['ok'] = false;
        }
        return $report;
    }

    private function validateObservation(array $ledger, array $tables, array $columns): void
    {
        if (count($ledger) > self::MAX_FILES || count($tables) > 2048 || count($columns) > 2048) {
            throw new \RuntimeException('OBSERVATION_INVALID');
        }
        foreach ($ledger as $name => $hash) {
            if (!$this->filename($name) || !is_string($hash)
                || preg_match('/^[a-fA-F0-9]{64}$/D', $hash) !== 1) {
                throw new \RuntimeException('OBSERVATION_INVALID');
            }
        }
        foreach ($tables as $table) {
            if (!$this->identifier($table)) throw new \RuntimeException('OBSERVATION_INVALID');
        }
        foreach ($columns as $table => $names) {
            if (!$this->identifier($table) || !is_array($names) || count($names) > 1024) {
                throw new \RuntimeException('OBSERVATION_INVALID');
            }
            foreach ($names as $name) {
                if (!$this->identifier($name)) throw new \RuntimeException('OBSERVATION_INVALID');
            }
        }
    }

    /** @return array<string,string> Source basenames and local paths (not exported). */
    private function sqlFiles(string $directory, bool $allowEmpty): array
    {
        $dir = $this->databaseDir . '/' . $directory;
        if (!is_dir($dir) || is_link($dir) || !is_readable($dir)) {
            throw new \RuntimeException('SOURCE_INVENTORY_UNAVAILABLE');
        }
        $entries = @scandir($dir);
        if (!is_array($entries)) throw new \RuntimeException('SOURCE_INVENTORY_UNAVAILABLE');
        $files = [];
        foreach ($entries as $name) {
            if (!str_ends_with(strtolower($name), '.sql')) continue;
            if (!$this->filename($name) || !str_ends_with($name, '.sql')) {
                throw new \RuntimeException('SOURCE_INVENTORY_UNAVAILABLE');
            }
            $files[$name] = $dir . '/' . $name;
        }
        if ((!$allowEmpty && $files === []) || count($files) > self::MAX_FILES) {
            throw new \RuntimeException('SOURCE_INVENTORY_UNAVAILABLE');
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    private function readSource(string $file): string
    {
        if (!is_file($file) || is_link($file) || !is_readable($file)) {
            throw new \RuntimeException('SOURCE_UNREADABLE');
        }
        $size = @filesize($file);
        if (!is_int($size) || $size < 1 || $size > self::MAX_FILE_BYTES) {
            throw new \RuntimeException('SOURCE_UNREADABLE');
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || strlen($raw) !== $size || str_contains($raw, "\0")
            || preg_match('//u', $raw) !== 1) {
            throw new \RuntimeException('SOURCE_UNREADABLE');
        }
        return $raw;
    }

    /** Remove comments without treating comment markers in quoted SQL as comments. */
    private function withoutComments(string $sql): string
    {
        $result = '';
        $length = strlen($sql);
        for ($i = 0; $i < $length; ++$i) {
            $c = $sql[$i];
            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $result .= $c;
                $closed = false;
                while (++$i < $length) {
                    $c = $sql[$i];
                    $result .= $c;
                    if ($c === '\\' && $quote !== '`' && $i + 1 < $length) {
                        $result .= $sql[++$i];
                    } elseif ($c === $quote) {
                        if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                            $result .= $sql[++$i];
                        } else {
                            $closed = true;
                            break;
                        }
                    }
                }
                if (!$closed) throw new \RuntimeException('SOURCE_SQL_LEXICAL_INVALID');
            } elseif ($c === '#' || ($c === '-' && ($sql[$i + 1] ?? '') === '-'
                && (!isset($sql[$i + 2]) || str_contains(" \t\r\n\f\v", $sql[$i + 2])))) {
                while ($i < $length && $sql[$i] !== "\n") ++$i;
                $result .= "\n";
            } elseif ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
                // Executable MySQL comments are not safe to classify as absent SQL.
                if (($sql[$i + 2] ?? '') === '!') {
                    throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
                }
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) throw new \RuntimeException('SOURCE_SQL_LEXICAL_INVALID');
                $result .= ' ';
                $i = $end + 1;
            } else {
                $result .= $c;
            }
        }
        if (trim($result) === '' || !str_ends_with(rtrim($result), ';')) {
            throw new \RuntimeException('SOURCE_SQL_LEXICAL_INVALID');
        }
        return $result;
    }

    private function bootstrapLedger(string $sql): array
    {
        $pattern = "/\\bINSERT\\s+INTO\\s+sif_schema_migration\\s*\\(\\s*MIGRATION_FILE\\s*,\\s*SHA256\\s*\\)\\s*VALUES\\s*\\(\\s*'([^']+)'\\s*,\\s*'([a-f0-9]{64})'\\s*\\)\\s*;/i";
        preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER);
        preg_match_all('/\bINSERT\s+INTO\s+`?sif_schema_migration`?\b/i', $sql, $inserts);
        if ($matches === [] || count($matches) !== count($inserts[0])
            || count($matches) > self::MAX_FILES) {
            throw new \RuntimeException('BOOTSTRAP_LEDGER_MALFORMED');
        }
        $ledger = [];
        foreach ($matches as $match) {
            if (!$this->filename($match[1]) || isset($ledger[$match[1]])) {
                throw new \RuntimeException('BOOTSTRAP_LEDGER_MALFORMED');
            }
            $ledger[$match[1]] = $match[2];
        }
        ksort($ledger, SORT_STRING);
        return $ledger;
    }

    private function classify(string $sql, array $tables, array $columns): array
    {
        $operations = [];
        $dynamic = preg_match('/\b(?:PREPARE|EXECUTE)\s+\w+/i', $sql) === 1;
        if ($dynamic) $operations[] = 'DYNAMIC_SQL_REQUIRES_REVIEW';
        if (preg_match('/\bALTER\s+TABLE\b/i', $sql) === 1) $operations[] = 'ALTER_REQUIRES_REVIEW';
        if (preg_match('/\bDROP\s+TRIGGER\b/i', $sql) === 1) $operations[] = 'TRIGGER_REPLACEMENT';
        elseif (preg_match('/\bCREATE\s+TRIGGER\b/i', $sql) === 1) $operations[] = 'TRIGGER_CREATION';
        if (preg_match('/^\s*(?:UPDATE|DELETE)\s+/mi', $sql) === 1) $operations[] = 'DATA_UPDATE_OR_DELETE';
        if (preg_match('/^\s*INSERT\s+/mi', $sql) === 1) $operations[] = 'DATA_INSERT_OR_BACKFILL';

        $referencedTables = [];
        $existingCreates = [];
        $existingAdds = [];
        $conflict = false;
        preg_match_all('/\bCREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z_]\w*)`?(?=\s|\()/i', $sql, $creates, PREG_SET_ORDER);
        preg_match_all('/\bCREATE\s+TABLE\b/i', $sql, $createTokens);
        if (count($creates) !== count($createTokens[0])) {
            throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
        }
        foreach ($creates as $create) {
            $table = $create[2];
            if (!$this->identifier($table)) throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
            $conditional = trim($create[1]) !== '';
            $operations[] = $conditional ? 'CONDITIONAL_TABLE_CREATE' : 'UNCONDITIONAL_TABLE_CREATE';
            $referencedTables[] = $table;
            if (in_array($table, $tables, true)) {
                $existingCreates[] = $table;
                if (!$conditional && !$dynamic) $conflict = true;
            }
        }
        preg_match_all('/\bALTER\s+TABLE\s+`?([a-zA-Z_]\w*)`?\s+([^;]*);/is', $sql, $alters, PREG_SET_ORDER);
        preg_match_all('/\bALTER\s+TABLE\b/i', $sql, $alterTokens);
        if (count($alters) !== count($alterTokens[0])) {
            throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
        }
        foreach ($alters as $alter) {
            $table = $alter[1];
            if (!$this->identifier($table)) throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
            $referencedTables[] = $table;
            preg_match_all('/\bADD\s+COLUMN\s+(IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z_]\w*)`?/i', $alter[2], $adds, PREG_SET_ORDER);
            foreach ($adds as $add) {
                if (!$this->identifier($add[2])) throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
                $unguarded = trim($add[1]) === '';
                if ($unguarded && !$dynamic) $operations[] = 'UNGUARDED_ADD_COLUMN';
                if (in_array($add[2], $columns[$table] ?? [], true)) {
                    $existingAdds[$table][] = $add[2];
                    if ($unguarded && !$dynamic) $conflict = true;
                }
            }
        }
        if ($operations === []) throw new \RuntimeException('SOURCE_SQL_UNCLASSIFIED');
        foreach ($existingAdds as &$names) {
            $names = array_values(array_unique($names));
            sort($names, SORT_STRING);
        }
        unset($names);
        ksort($existingAdds, SORT_STRING);
        $operations = array_values(array_unique($operations));
        $referencedTables = array_values(array_unique($referencedTables));
        $existingCreates = array_values(array_unique($existingCreates));
        sort($operations, SORT_STRING);
        sort($referencedTables, SORT_STRING);
        sort($existingCreates, SORT_STRING);
        return [
            'status' => 'VERIFICATION_REQUIRED',
            'auto_apply_allowed' => false,
            'schema_equivalence_verified' => false,
            'operations' => $operations,
            'tables' => $referencedTables,
            'already_present_create_tables' => $existingCreates,
            'already_present_add_columns' => $existingAdds,
            'replay_conflict_detected' => $conflict,
            'dynamic_replay_requires_manual_review' => $dynamic,
            'next_action' => $conflict ? 'RECONCILE_PRESENT_OBJECTS_BEFORE_ANY_REPLAY'
                : 'VERIFY_FINAL_SCHEMA_AND_DATA_EFFECTS',
        ];
    }

    private function filename(mixed $name): bool
    {
        return is_string($name) && strlen($name) <= 255
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.sql$/D', $name) === 1;
    }

    private function identifier(mixed $name): bool
    {
        return is_string($name) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,63}$/D', $name) === 1;
    }
}
