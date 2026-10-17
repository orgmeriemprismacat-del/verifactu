<?php
declare(strict_types=1);
class mysqli
{
    public int $connect_errno = 0;
    public static array $data = [];
    public static array $queries = [];
    public static bool $caseInsensitiveUsernames = false;
    public static array $bindings = [];
    public static bool $bindingTablePresent = true;
    public function __construct(...$args) {}
    public function set_charset($charset): bool { return $charset === 'utf8mb4'; }
    public function close(): bool { return true; }
    public function prepare(string $sql): mysqli_stmt|false {
        $verified = class_exists('Uc106VerifiedCampusAccess', false) &&
            in_array($sql, [
                Uc106VerifiedCampusAccess::COURSES_SQL,
                Uc106VerifiedCampusAccess::PAYABLE_SQL,
                Uc106VerifiedCampusAccess::CONFIRMATION_SQL,
            ], true);
        if (!$verified && !in_array($sql, [
            ExistingCoursePaymentAccess::OWNED_COURSE_SQL,
            ExistingCoursePaymentAccess::COURSES_SQL,
            ExistingCoursePaymentAccess::SECRETARY_COURSE_SQL
        ], true)) {
            throw new RuntimeException('Unexpected SQL');
        }
        self::$queries[] = $sql;
        if ($verified && !self::$bindingTablePresent) return false;
        return new mysqli_stmt($sql);
    }
}
class mysqli_stmt
{
    public int $num_rows = 0;
    private array $params = [], $rows = [], $refs = [];
    private int $offset = 0;
    public function __construct(private string $sql) {}
    public function bind_param(string $types, &...$params): bool {
        if ($types !== str_repeat('s', count($params))) throw new RuntimeException('Identity must bind as string');
        $this->params = $params;return true;
    }
    public function execute(): bool {
        $hasVerifiedClass = class_exists('Uc106VerifiedCampusAccess', false);
        $verifiedList = $hasVerifiedClass && $this->sql === Uc106VerifiedCampusAccess::COURSES_SQL;
        $verifiedPayment = $hasVerifiedClass && $this->sql === Uc106VerifiedCampusAccess::PAYABLE_SQL;
        $verifiedConfirmation = $hasVerifiedClass && $this->sql === Uc106VerifiedCampusAccess::CONFIRMATION_SQL;
        if ($verifiedConfirmation && $this->sql === Uc106VerifiedCampusAccess::CONFIRMATION_SQL) {
            $id = $this->params[0] ?? '';
            $user = $this->params[1] ?? '';
            $this->rows = array_values(array_filter(mysqli::$data,
                static function (array $row) use ($id, $user): bool {
                    if ((string) ($row['ID'] ?? '') !== $id
                        || (string) ($row['USUARI'] ?? '') !== $user
                        || !in_array((string) ($row['INSC CURS'] ?? ''), ['0','1'], true)) {
                        return false;
                    }
                    foreach (mysqli::$data as $other) {
                        if ((string) ($other['IDPAG'] ?? '') === (string) ($row['IDPAG'] ?? '')
                            && (string) ($other['ID'] ?? '') !== $id) return false;
                    }
                    return true;
                }));
            $this->rows = array_slice($this->rows, 0, 2);
            $this->num_rows = count($this->rows);
            return true;
        }
        if ($verifiedList || $verifiedPayment || $verifiedConfirmation) {
            $origin = $this->params[$verifiedList ? 0 : 1] ?? '';
            $userId = $this->params[$verifiedList ? 1 : 2] ?? '';
            $selector = $verifiedList ? null : ($this->params[0] ?? null);
            $this->rows = [];
            foreach (mysqli::$data as $row) {
                $candidate = null;
                foreach (mysqli::$bindings as $binding) {
                    if ((string) ($binding['enrollment_id'] ?? '') === (string) ($row['ID'] ?? '')
                        && ($binding['moodle_origin'] ?? null) === $origin
                        && (string) ($binding['moodle_user_id'] ?? '') === $userId
                        && ($binding['status'] ?? null) === 'VERIFIED'
                        && !empty($binding['verified_at'])
                        && empty($binding['revoked_at'])
                        && is_string($binding['verified_by'] ?? null)
                        && $binding['verified_by'] !== ''
                        && preg_match('/^[a-f0-9]{64}$/D',
                            (string) ($binding['verification_ref_sha256'] ?? '')) === 1
                        && (string) ($binding['web_owner_snapshot'] ?? '') === (string) ($row['USUARI'] ?? '')
                        && (string) ($binding['idpag_snapshot'] ?? '') === (string) ($row['IDPAG'] ?? '')
                        && (string) ($row['USUARI'] ?? '') !== '0') {
                        $candidate = $binding;
                        break;
                    }
                }
                if ($candidate === null) continue;
                if ($verifiedList && !in_array((string) ($row['INSC CURS'] ?? ''), ['0','1','M'], true)) continue;
                if ($verifiedPayment && (string) ($row['IDPAG'] ?? '') !== $selector) continue;
                if ($verifiedConfirmation && ((string) ($row['ID'] ?? '') !== $selector
                    || !in_array((string) ($row['INSC CURS'] ?? ''), ['0','1'], true))) continue;
                $hasSibling = false;
                foreach (mysqli::$data as $other) {
                    if ((string) ($other['IDPAG'] ?? '') === (string) ($row['IDPAG'] ?? '')
                        && (string) ($other['ID'] ?? '') !== (string) ($row['ID'] ?? '')) {
                        $hasSibling = true;
                        break;
                    }
                }
                if (!$verifiedList && $hasSibling) continue;
                $row['IDPAG_UNIQUE'] = $hasSibling ? '0' : '1';
                $row['_MOODLE_ORIGIN'] = $candidate['moodle_origin'];
                $row['_MOODLE_USER_ID'] = $candidate['moodle_user_id'];
                $row['_WEB_OWNER_SNAPSHOT'] = $candidate['web_owner_snapshot'];
                $row['_IDPAG_SNAPSHOT'] = $candidate['idpag_snapshot'];
                $this->rows[] = $row;
            }
            if (!$verifiedList) $this->rows = array_slice($this->rows, 0, 2);
            $this->num_rows = count($this->rows);
            return true;
        }
        if ($this->sql === ExistingCoursePaymentAccess::SECRETARY_COURSE_SQL) {
            $this->rows = array_values(array_filter(mysqli::$data, function($r) {
                if ((string)$r['ID'] !== $this->params[0]) return false;
                foreach(mysqli::$data as $other) {
                    if($other['IDPAG'] === $r['IDPAG'] && $other['ID'] !== $r['ID']) return false;
                }
                return true;
            }));
            $this->num_rows = count($this->rows);return true;
        }
        $single = $this->sql === ExistingCoursePaymentAccess::OWNED_COURSE_SQL;
        $username = $this->params[$single ? 1 : 0];
        $this->rows = array_values(array_filter(mysqli::$data, function($r) use ($single, $username) {
            // Simulate a SQL *_ci collation for the security regression.
            $isMatchingUser = mysqli::$caseInsensitiveUsernames
                ? strcasecmp((string) $r['USUARI'], (string) $username) === 0
                : (string) $r['USUARI'] === (string) $username;
            if (!$isMatchingUser || $username === '0') return false;
            if (!$single) return in_array($r['INSC CURS'], ['0','1','M'], true);
            if ((string)$r['IDPAG'] !== $this->params[0]) return false;
            foreach(mysqli::$data as $other) {
                if($other['IDPAG'] === $r['IDPAG'] && $other['ID'] !== $r['ID']) return false;
            }
            return true;
        }));
        if (!$single) {
            foreach ($this->rows as &$row) {
                $hasSibling = false;
                foreach (mysqli::$data as $other) {
                    if ((string) ($other['IDPAG'] ?? '') === (string) ($row['IDPAG'] ?? '')
                        && (string) ($other['ID'] ?? '') !== (string) ($row['ID'] ?? '')) {
                        $hasSibling = true;
                        break;
                    }
                }
                $row['IDPAG_UNIQUE'] = $hasSibling ? '0' : '1';
            }
            unset($row);
        }
        $this->num_rows = count($this->rows); return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(&...$refs): bool { $this->refs = &$refs;return true; }
    public function fetch(): ?bool {
        if (!isset($this->rows[$this->offset])) return null;
        $row = $this->rows[$this->offset++];
        $columns = ['ID','IDPAG','USUARI','CURS','A_PAGAR','PAGAMENT','INSC CURS','TIPUS_INSC','TIPUS_DESC','VALID_DESC','ANY','MES'];
        $hasVerifiedClass = class_exists('Uc106VerifiedCampusAccess', false);
        $verifiedList = $hasVerifiedClass && $this->sql === Uc106VerifiedCampusAccess::COURSES_SQL;
        $verifiedPayment = $hasVerifiedClass && $this->sql === Uc106VerifiedCampusAccess::PAYABLE_SQL;
        $verifiedConfirmation = $hasVerifiedClass && $this->sql === Uc106VerifiedCampusAccess::CONFIRMATION_SQL;
        if ($this->sql === ExistingCoursePaymentAccess::COURSES_SQL || $verifiedList) {
            $columns[] = 'IDPAG_UNIQUE';
        }
        if (($verifiedList || $verifiedPayment || $verifiedConfirmation)
            && $this->sql !== Uc106VerifiedCampusAccess::CONFIRMATION_SQL) {
            $columns = array_merge($columns, [
                '_MOODLE_ORIGIN', '_MOODLE_USER_ID',
                '_WEB_OWNER_SNAPSHOT', '_IDPAG_SNAPSHOT'
            ]);
        }
        foreach ($columns as $i => $key) {
            $this->refs[$i] = $row[$key] ?? null;
        }
        return true;
    }
    public function close(): bool { return true; }
}
