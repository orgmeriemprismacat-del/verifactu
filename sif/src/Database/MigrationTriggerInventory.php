<?php

declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * Read-only comparison of statically declared migration trigger definitions.
 *
 * The current canonical definitions protect UC-010 version governance, not
 * factura/factura_registres/fiscal_queue. Matching definitions is not a mutation
 * test, an audit of all migration effects, or authorization to send to AEAT.
 */
final class MigrationTriggerInventory
{
    private const MAX_FILES = 1024;
    private const MAX_SQL_BYTES = 2097152;
    private const MAX_ACTUAL_ROWS = 4096;
    private const MAX_TOKENS = 200000;

    public function __construct(private string $databaseDir)
    {
    }

    /** Public metadata deliberately excludes source SQL and trigger bodies. */
    public function expected(): array
    {
        return $this->summary($this->inventory());
    }

    /**
     * @param array $actualTriggerRows Rows from information_schema.TRIGGERS for
     * the already verified database. This helper never queries or writes SQL.
     */
    public function inspect(array $actualTriggerRows): array
    {
        $inventory = $this->inventory();
        $result = $this->summary($inventory);
        $actual = [];
        $unknown = $invalid = 0;
        foreach (array_slice($actualTriggerRows, 0, self::MAX_ACTUAL_ROWS) as $row) {
            if (!is_array($row) || !is_string($row['TRIGGER_NAME'] ?? null)
                || $row['TRIGGER_NAME'] === '') {
                $invalid++;
                continue;
            }
            $name = $row['TRIGGER_NAME'];
            if (!isset($inventory['definitions'][$name])) {
                // Unknown database identifiers can contain arbitrary content.
                // Count them; never include their names or bodies in an export.
                $unknown++;
                continue;
            }
            $actual[$name][] = $row;
        }

        $counts = array_fill_keys([
            'PRESENT_VERIFIED', 'MISSING', 'METADATA_MISMATCH',
            'DEFINITION_REVIEW', 'DUPLICATE_ACTUAL',
        ], 0);
        $result['triggers'] = [];
        foreach ($inventory['definitions'] as $name => $definition) {
            $entry = $this->metadata($name, $definition);
            $rows = $actual[$name] ?? [];
            $issues = [];
            $definitionStatus = 'NOT_COMPARED';
            if ($rows === []) {
                $status = 'MISSING';
                $issues[] = 'EXPECTED_TRIGGER_MISSING';
            } elseif (count($rows) !== 1) {
                $status = 'DUPLICATE_ACTUAL';
                $issues[] = 'DUPLICATE_TRIGGER_METADATA';
            } else {
                $row = $rows[0];
                $metadataMatches = ($row['EVENT_OBJECT_TABLE'] ?? null) === $definition['table']
                    && $this->upper($row['ACTION_TIMING'] ?? null) === $definition['timing']
                    && $this->upper($row['EVENT_MANIPULATION'] ?? null) === $definition['event']
                    && (!array_key_exists('ACTION_ORIENTATION', $row)
                        || $this->upper($row['ACTION_ORIENTATION']) === 'ROW');
                if (!$metadataMatches) {
                    $issues[] = 'TRIGGER_METADATA_MISMATCH';
                }
                $body = $row['ACTION_STATEMENT'] ?? null;
                if (!is_string($body) || trim($body) === '') {
                    $definitionStatus = 'UNREADABLE';
                    $issues[] = 'TRIGGER_DEFINITION_UNREADABLE';
                } else {
                    $tokens = $this->tokens($body);
                    if ($tokens === null) {
                        $definitionStatus = 'UNSUPPORTED';
                        $issues[] = 'TRIGGER_DEFINITION_UNSUPPORTED';
                    } else {
                        // MySQL may omit the statement's final delimiter from
                        // ACTION_STATEMENT. Remove at most that one delimiter.
                        if ($tokens !== [] && end($tokens)['value'] === ';') {
                            array_pop($tokens);
                        }
                        if ($tokens === $definition['body_tokens']) {
                            $definitionStatus = 'EXACT_TOKEN_MATCH';
                        } else {
                            $definitionStatus = 'MISMATCH';
                            $issues[] = 'TRIGGER_DEFINITION_MISMATCH';
                        }
                    }
                }
                $status = !$metadataMatches ? 'METADATA_MISMATCH'
                    : ($definitionStatus === 'EXACT_TOKEN_MATCH'
                        ? 'PRESENT_VERIFIED' : 'DEFINITION_REVIEW');
            }
            $entry['status'] = $status;
            $entry['definition_status'] = $definitionStatus;
            $entry['issues'] = $issues;
            $counts[$status]++;
            $result['triggers'][] = $entry;
        }

        $uninspected = max(0, count($actualTriggerRows) - self::MAX_ACTUAL_ROWS);
        $result['actual_count'] = count($actualTriggerRows);
        $result['unknown_actual_count'] = $unknown;
        $result['invalid_actual_count'] = $invalid;
        $result['uninspected_actual_count'] = $uninspected;
        $result['counts'] = $counts;
        $result['actual_issues'] = [];
        if ($unknown > 0) {
            $result['actual_issues'][] = 'UNEXPECTED_TRIGGER_PRESENT';
        }
        if ($invalid > 0) {
            $result['actual_issues'][] = 'INVALID_TRIGGER_METADATA_ROW';
        }
        if ($uninspected > 0) {
            $result['actual_issues'][] = 'TRIGGER_ROW_LIMIT_REQUIRES_REVIEW';
        }
        $result['static_definitions_match'] = $result['expected_count'] > 0
            && $counts['PRESENT_VERIFIED'] === $result['expected_count']
            && $unknown === 0 && $invalid === 0 && $uninspected === 0;
        $result['complete'] = $result['source_complete']
            && $result['static_definitions_match'];

        return $result;
    }

    private function summary(array $inventory): array
    {
        $metadata = [];
        foreach ($inventory['definitions'] as $name => $definition) {
            $metadata[] = $this->metadata($name, $definition);
        }
        return [
            'scope' => 'STATIC_UC010_GOVERNANCE_DEFINITIONS',
            'read_only' => true,
            'authorizes_send' => false,
            'behavior_tested' => false,
            'source_complete' => $inventory['issues'] === [],
            'source_state' => $inventory['issues'] === [] ? 'STATIC_SOURCE_READ' : 'SOURCE_REVIEW',
            'expected_count' => count($metadata),
            'triggers' => $metadata,
            'source_issues' => $inventory['issues'],
        ];
    }

    private function metadata(string $name, array $definition): array
    {
        return [
            'name' => $name,
            'source_file' => $definition['source_file'],
            'table' => $definition['table'],
            'timing' => $definition['timing'],
            'event' => $definition['event'],
        ];
    }

    /** Reconstruct final static definitions in canonical migration file order. */
    private function inventory(): array
    {
        $definitions = $issues = [];
        $files = glob(rtrim($this->databaseDir, '/\\') . '/migrations/*.sql');
        if (!is_array($files) || $files === []) {
            return ['definitions' => [], 'issues' => [['code' => 'MIGRATION_SOURCE_UNAVAILABLE']]];
        }
        sort($files, SORT_STRING);
        if (count($files) > self::MAX_FILES) {
            return ['definitions' => [], 'issues' => [['code' => 'MIGRATION_SOURCE_LIMIT_REQUIRES_REVIEW']]];
        }
        foreach ($files as $file) {
            $name = basename($file);
            if (preg_match('/^[A-Za-z0-9_.-]{1,251}\.sql$/D', $name) !== 1) {
                $issues[] = ['code' => 'MIGRATION_SOURCE_NAME_UNSUPPORTED'];
                continue;
            }
            $size = is_file($file) && is_readable($file) ? @filesize($file) : false;
            $sql = is_int($size) && $size <= self::MAX_SQL_BYTES
                ? @file_get_contents($file) : false;
            $tokens = is_string($sql) ? $this->tokens($sql) : null;
            if ($tokens === null) {
                $issues[] = ['code' => 'MIGRATION_SOURCE_UNREADABLE_OR_UNSUPPORTED', 'source_file' => $name];
                continue;
            }
            $fileIssues = [];
            for ($index = 0, $count = count($tokens); $index < $count; $index++) {
                $word = $this->word($tokens, $index);
                if (in_array($word, ['PREPARE', 'EXECUTE'], true)) {
                    // Several current migrations contain unrelated dynamic
                    // DDL. Preserve their static definitions, but do not claim
                    // to have proved the generated SQL's effects on triggers.
                    $fileIssues['DYNAMIC_SQL_REQUIRES_REVIEW'] = true;
                }
                if (in_array($word, ['DELIMITER', 'SOURCE', 'CALL'], true)
                    || ($word === 'CREATE' && in_array($this->word($tokens, $index + 1),
                        ['PROCEDURE', 'FUNCTION', 'EVENT'], true))
                    || ($word === 'DROP' && $this->word($tokens, $index + 1) === 'TABLE')
                    || $word === 'RENAME') {
                    $fileIssues['UNSUPPORTED_SOURCE_EFFECT_REQUIRES_REVIEW'] = true;
                }
                if ($word === 'CREATE' && $this->word($tokens, $index + 1) === 'TRIGGER') {
                    $parsed = $this->create($tokens, $index, $name);
                    if ($parsed === null) {
                        $fileIssues['TRIGGER_SOURCE_SYNTAX_REQUIRES_REVIEW'] = true;
                        continue;
                    }
                    [$triggerName, $definition, $last] = $parsed;
                    if (isset($definitions[$triggerName])) {
                        // CREATE without a preceding DROP cannot silently
                        // replace the earlier effective MySQL definition.
                        $fileIssues['DUPLICATE_TRIGGER_CREATE_REQUIRES_REVIEW'] = true;
                    } else {
                        $definitions[$triggerName] = $definition;
                    }
                    $index = $last;
                } elseif ($word === 'DROP' && $this->word($tokens, $index + 1) === 'TRIGGER') {
                    $next = $index + 2;
                    if ($this->word($tokens, $next) === 'IF'
                        && $this->word($tokens, $next + 1) === 'EXISTS') {
                        $next += 2;
                    }
                    $triggerName = $this->identifier($tokens[$next] ?? null);
                    if ($triggerName === null || ($tokens[$next + 1]['value'] ?? null) !== ';') {
                        $fileIssues['TRIGGER_SOURCE_SYNTAX_REQUIRES_REVIEW'] = true;
                        continue;
                    }
                    unset($definitions[$triggerName]);
                    $index = $next + 1;
                } elseif ($word === 'TRIGGER') {
                    // Covers DEFINER, OR REPLACE, qualified identifiers and
                    // other unsupported trigger syntax without guessing.
                    $fileIssues['TRIGGER_SOURCE_SYNTAX_REQUIRES_REVIEW'] = true;
                }
            }
            foreach (array_keys($fileIssues) as $code) {
                $issues[] = ['code' => $code, 'source_file' => $name];
            }
        }
        ksort($definitions, SORT_STRING);
        if ($definitions === []) {
            $issues[] = ['code' => 'NO_STATIC_TRIGGER_DEFINITIONS'];
        }
        return ['definitions' => $definitions, 'issues' => $issues];
    }

    /** Bounded grammar for the simple and BEGIN/IF canonical UC-010 bodies. */
    private function create(array $tokens, int $index, string $sourceFile): ?array
    {
        $name = $this->identifier($tokens[$index + 2] ?? null);
        $timing = $this->word($tokens, $index + 3);
        $event = $this->word($tokens, $index + 4);
        $table = $this->identifier($tokens[$index + 6] ?? null);
        if ($name === null || $table === null
            || !in_array($timing, ['BEFORE', 'AFTER'], true)
            || !in_array($event, ['INSERT', 'UPDATE', 'DELETE'], true)
            || $this->word($tokens, $index + 5) !== 'ON'
            || $this->word($tokens, $index + 7) !== 'FOR'
            || $this->word($tokens, $index + 8) !== 'EACH'
            || $this->word($tokens, $index + 9) !== 'ROW') {
            return null;
        }
        $start = $index + 10;
        $first = $this->word($tokens, $start);
        if (!in_array($first, ['BEGIN', 'SIGNAL', 'SET'], true)) {
            return null;
        }
        $stack = [];
        $last = null;
        for ($next = $start, $count = count($tokens); $next < $count; $next++) {
            $word = $this->word($tokens, $next);
            if (in_array($word, [
                'CREATE', 'DROP', 'ALTER', 'PREPARE', 'EXECUTE', 'CALL',
                'CASE', 'LOOP', 'WHILE', 'REPEAT', 'DELIMITER',
            ], true)) {
                return null;
            }
            if ($word === 'BEGIN') {
                $stack[] = 'BEGIN';
            } elseif ($word === 'IF') {
                if ($stack === []) {
                    return null;
                }
                $stack[] = 'IF';
            } elseif ($word === 'END') {
                if ($this->word($tokens, $next + 1) === 'IF') {
                    if (array_pop($stack) !== 'IF'
                        || ($tokens[$next + 2]['value'] ?? null) !== ';') {
                        return null;
                    }
                    $next++;
                } elseif (array_pop($stack) !== 'BEGIN'
                    || ($tokens[$next + 1]['value'] ?? null) !== ';') {
                    return null;
                } elseif ($stack === []) {
                    $last = $next + 1;
                    break;
                }
            } elseif (($tokens[$next]['value'] ?? null) === ';' && $stack === []) {
                $last = $next;
                break;
            }
        }
        if ($last === null) {
            return null;
        }
        $bodyTokens = array_slice($tokens, $start, $last - $start);
        // The first body's token follows FOR EACH ROW in source, whereas an
        // information_schema body starts directly at that token.
        $bodyTokens[0]['separated'] = false;
        return [$name, [
            'source_file' => $sourceFile,
            'table' => $table,
            'timing' => $timing,
            'event' => $event,
            'body_tokens' => $bodyTokens,
        ], $last];
    }

    /**
     * Ignore only ordinary comments/whitespace outside quoted values. Retain
     * token boundaries, separation, word case, quote form and every byte inside
     * strings. Keeping separation avoids equating 1e1 with 1 e1, or a literal
     * charset prefix with an unrelated word followed by a quoted value.
     * Executable comments, ambiguous backslash escapes and unknown bytes need
     * review; this deliberately prefers false negatives to false equivalence.
     */
    private function tokens(string $sql): ?array
    {
        $length = strlen($sql);
        if ($length > self::MAX_SQL_BYTES || str_contains($sql, "\0")) {
            return null;
        }
        $tokens = [];
        $separated = false;
        for ($index = 0; $index < $length;) {
            $char = $sql[$index];
            if (str_contains(" \t\r\n\f\v", $char)) {
                $separated = true;
                $index++;
                continue;
            }
            if ($char === '#'
                || (substr($sql, $index, 2) === '--'
                    && ($index + 2 === $length || ctype_space($sql[$index + 2])))) {
                $newline = strpos($sql, "\n", $index);
                $index = $newline === false ? $length : $newline + 1;
                $separated = true;
                continue;
            }
            if (substr($sql, $index, 2) === '/*') {
                if (in_array(substr($sql, $index + 2, 1), ['!', '+'], true)
                    || strtoupper(substr($sql, $index + 2, 2)) === 'M!') {
                    return null;
                }
                $end = strpos($sql, '*/', $index + 2);
                if ($end === false) {
                    return null;
                }
                $index = $end + 2;
                $separated = true;
                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                $start = $index++;
                $closed = false;
                while ($index < $length) {
                    if ($sql[$index] === '\\') {
                        return null; // SQL_MODE-dependent escaping is not guessed.
                    }
                    if ($sql[$index] === $char) {
                        if ($index + 1 < $length && $sql[$index + 1] === $char) {
                            $index += 2;
                            continue;
                        }
                        $index++;
                        $closed = true;
                        break;
                    }
                    $index++;
                }
                if (!$closed) {
                    return null;
                }
                $tokens[] = ['kind' => $char === '`' ? 'identifier' : 'quoted',
                    'value' => substr($sql, $start, $index - $start)];
            } elseif (preg_match('/\G[A-Za-z_][A-Za-z0-9_$]*/A', $sql, $match, 0, $index) === 1) {
                $tokens[] = ['kind' => 'word', 'value' => $match[0]];
                $index += strlen($match[0]);
            } elseif (preg_match('/\G[0-9]+(?:\.[0-9]+)?/A', $sql, $match, 0, $index) === 1) {
                $tokens[] = ['kind' => 'number', 'value' => $match[0]];
                $index += strlen($match[0]);
            } else {
                $operator = null;
                foreach (['<=>', '>=', '<=', '<>', '!=', ':=', '||', '&&', '<<', '>>', '->>', '->'] as $candidate) {
                    if (substr($sql, $index, strlen($candidate)) === $candidate) {
                        $operator = $candidate;
                        break;
                    }
                }
                if ($operator !== null) {
                    $tokens[] = ['kind' => 'symbol', 'value' => $operator];
                    $index += strlen($operator);
                } elseif (str_contains('(),.;=+-*/%<>!|&^~?:@', $char)) {
                    $tokens[] = ['kind' => 'symbol', 'value' => $char];
                    $index++;
                } else {
                    return null;
                }
            }
            $lastToken = count($tokens) - 1;
            $tokens[$lastToken]['separated'] = $lastToken > 0 && $separated;
            $separated = false;
            if (count($tokens) > self::MAX_TOKENS) {
                return null;
            }
        }
        return $tokens;
    }

    private function identifier(?array $token): ?string
    {
        if ($token === null || !in_array($token['kind'], ['word', 'identifier'], true)) {
            return null;
        }
        $value = $token['kind'] === 'identifier' ? substr($token['value'], 1, -1) : $token['value'];
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D', $value) === 1 ? $value : null;
    }

    private function word(array $tokens, int $index): string
    {
        return ($tokens[$index]['kind'] ?? null) === 'word'
            ? strtoupper($tokens[$index]['value']) : '';
    }

    private function upper(mixed $value): string
    {
        return is_string($value) ? strtoupper(trim($value)) : '';
    }
}
