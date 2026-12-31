<?php
declare(strict_types=1);
require_once __DIR__ . '/WebDatabaseConfig.php';

/**
 * WEB SELECT-only transport, independent of the economic-writer fence.
 * The native connection and statements never escape. The MySQL transaction
 * is READ ONLY, and the only SQL entrypoint prepares a single reviewed SELECT.
 * This is not a new account, a grant change, a writer profile or a flag.
 */
final class WebReadOnlySession
{
    private function __construct(private mysqli $native) {}

    public static function open(): self
    {
        $config = WebDatabaseConfig::readOnly();
        $db = null;
        $stage = 'CONNECT';
        try {
            if (str_starts_with(strtolower($config['host']), 'p:')) {
                throw new RuntimeException('Persistent reader not allowed');
            }
            $db = new mysqli($config['host'], $config['user'], $config['password'], $config['name'], $config['port']);
            if ($db->connect_errno) throw new RuntimeException('Reader connection unavailable');
            $stage = 'CHARSET';
            if (!$db->set_charset('utf8mb4')) throw new RuntimeException('Reader charset unavailable');
            $stage = 'SCHEMA';
            $result = $db->query('SELECT DATABASE()');
            if (!$result) throw new RuntimeException('Reader schema unavailable');
            try { $row = $result->fetch_row(); } finally { $result->free(); }
            if (($row[0] ?? null) !== $config['name']) throw new RuntimeException('Reader schema mismatch');
            $stage = 'READ_ONLY_TRANSACTION';
            if (!$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) {
                throw new RuntimeException('Reader transaction unavailable');
            }
            return new self($db);
        } catch (Throwable $e) {
            if ($db instanceof mysqli) {
                try { $db->close(); } catch (Throwable) {}
            }
            $errno = $e instanceof mysqli_sql_exception ? (int) $e->getCode() : 0;
            error_log('WEB_READ_ONLY_CONNECTION_FAILED stage='.$stage.' mysql_errno='.$errno);
            throw new RuntimeException('WEB_READ_ONLY_CONNECTION_UNAVAILABLE', 503);
        }
    }

    /** Reject executable comments, multiple statements, file/user-variable writes,
     * locking reads and unreviewed callable SQL. MySQL remains responsible for
     * parsing and enforcing its READ ONLY transaction. No raw query API. */
    public static function assertSelect(string $sql): void
    {
        // Mask SQL literals and quoted identifiers before inspecting tokens.
        // Quoted function names are intentionally not treated as builtin names.
        if (str_contains($sql, '\\')) {
            throw new RuntimeException('WEB_READ_ONLY_SQL_BLOCKED', 409);
        }
        $pattern = <<<'SQL'
~'(?:[^']|'')*'|"(?:[^"]|"")*"|`(?:[^`]|``)*`~s
SQL;
        $clean = preg_replace($pattern, ' __quoted__ ', $sql);
        if (!is_string($clean) || !preg_match('/^\s*SELECT\b/i', $clean)
            || preg_match('~[\x22\x27\x60]|;|/\*|\*/|--|#|@|:=|\b(?:INTO|FOR\s+(?:UPDATE|SHARE)|LOCK\s+IN\s+SHARE\s+MODE)\b~i', $clean)
            || preg_match('/\.\s*\w+\s*\(/', $clean)) {
            throw new RuntimeException('WEB_READ_ONLY_SQL_BLOCKED', 409);
        }
        // Keep table references inside the already verified default schema.
        // Aliases may qualify columns, but never a FROM/JOIN table. Track
        // parentheses so a comma in an expression cannot be a table separator.
        preg_match_all('/[a-z_][a-z_0-9]*|[(),.]/i', $clean, $parts);
        $tokens = array_map('strtoupper', $parts[0]);
        $depth = 0; $inFrom = []; $expectTable = false;
        foreach ($tokens as $i => $token) {
            if ($expectTable && $token !== '(') {
                if (($tokens[$i+1] ?? null) === '.') {
                    throw new RuntimeException('WEB_READ_ONLY_SQL_BLOCKED', 409);
                }
                $expectTable = false;
            }
            if ($token === '(') {
                $depth++;
                $inFrom[$depth] = $expectTable;
                continue;
            }
            if ($token === ')') {
                unset($inFrom[$depth]);
                $depth = max(0, $depth-1);
                $expectTable = false;
                continue;
            }
            if ($token === 'SELECT' || in_array($token, ['WHERE','GROUP','HAVING','ORDER','LIMIT','UNION','INTERSECT','EXCEPT'], true)) {
                $inFrom[$depth] = false;
            }
            if (in_array($token, ['FROM','JOIN','STRAIGHT_JOIN'], true)
                || ($token === ',' && !empty($inFrom[$depth]))) {
                $inFrom[$depth] = true;
                $expectTable = true;
            }
        }
        // Only side-effect-free SQL functions and grouping keywords used by the
        // catalogue, metadata, enrollment previews and authorized checkout reads.
        $allowed = ['SELECT','IN','EXISTS','NOT','AND','OR','FROM','WHERE','ON','AS','HAVING','WHEN','THEN','ELSE',
            'USING','BY','JOIN','UNION','OVER','PARTITION','DISTINCT','ALL','ANY','SOME','VALUES',
            'ABS','AVG','CAST','CEIL','CEILING','CHAR_LENGTH','COALESCE','CONCAT','CONCAT_WS','CONVERT','COUNT',
            'CURDATE','CURRENT_DATE','CURRENT_TIME','CURRENT_TIMESTAMP','CURTIME','DATE','DATEDIFF','DATE_ADD',
            'DATE_SUB','DATE_FORMAT','DAY','DAYOFMONTH','EXTRACT','FIND_IN_SET','FLOOR','GROUP_CONCAT','HEX',
            'IF','IFNULL','ISNULL','JSON_EXTRACT','JSON_UNQUOTE','LCASE','LEFT','LENGTH','LOWER','LTRIM','MAX',
            'MIN','MONTH','NOW','NULLIF','RAND','REPLACE','RIGHT','ROUND','RTRIM','STRCMP','SUBSTR','SUBSTRING',
            'SUBSTRING_INDEX','SUM','TIME','TIMESTAMPDIFF','TRIM','UCASE','UNHEX','UPPER','YEAR','SIGNED','UNSIGNED',
            'DECIMAL','CHAR','BINARY','INTERVAL','FIELD','GREATEST','LEAST','REGEXP','MOD','POWER'];
        preg_match_all('/\b([A-Z_][A-Z_0-9]*)\s*\(/i', $clean, $calls);
        foreach ($calls[1] as $call) {
            if (!in_array(strtoupper($call), $allowed, true)) {
                throw new RuntimeException('WEB_READ_ONLY_SQL_BLOCKED', 409);
            }
        }
    }

    public function prepare(string $sql): WebReadOnlyStatement|false
    {
        self::assertSelect($sql);
        $stmt = $this->native->prepare($sql);
        return $stmt === false ? false : new WebReadOnlyStatement($stmt);
    }

    public function close(): void
    {
        // Closing the native handle ends the read-only transaction; never commit.
        $this->native->close();
    }

    private function __clone() {}
    public function __serialize(): array { throw new LogicException('Reader cannot be serialized'); }
}

/** Fixed statement: deliberately no prepare(), native handle or mutation API. */
final class WebReadOnlyStatement
{
    public function __construct(private mysqli_stmt $native) {}
    public function bind_param(string $types, mixed &...$vars): bool { return $this->native->bind_param($types, ...$vars); }
    public function bind_result(mixed &...$vars): bool { return $this->native->bind_result(...$vars); }
    public function execute(?array $params = null): bool { return $params === null ? $this->native->execute() : $this->native->execute($params); }
    public function store_result(): bool { return $this->native->store_result(); }
    public function fetch(): ?bool { return $this->native->fetch(); }
    public function num_rows(): int|string { return $this->native->num_rows; }
    public function free_result(): void { $this->native->free_result(); }
    public function close(): bool { return $this->native->close(); }
    public function __get(string $name): mixed
    {
        if (!in_array($name, ['num_rows','errno','error','sqlstate','field_count','param_count'], true)) {
            throw new LogicException('Read-only statement property unavailable');
        }
        return $this->native->$name;
    }
    private function __clone() {}
    public function __serialize(): array { throw new LogicException('Reader statement cannot be serialized'); }
}
