<?php
declare(strict_types=1);
require_once __DIR__ . '/WebRuntimeSecrets.php';
require_once __DIR__ . '/TransitionalDedicatedWebWriter.php';

/** DEC-WEB-ENROLLMENT-EXISTING-ACCOUNT-2026-12-30-01.
 * WEB DEV only: an existing hosting account may own scoped academic writes
 * if a dedicated account is absent, incomplete or overlaps the WEB account. Application boundary,
 * NOT isolation by MySQL account privileges. No fallback on a failed grant.
 */
final class WebDevEnrollmentWriter
{
    public const BUILD = 'WEB-DEV-ENROLLMENT-20261230-02';
    private static array $reported = [];
    private const PROFILES = ['ENROLLMENT'=>['inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data_insc','dni','entitat','fraccionat','idpag','insc_mailing','mes','nom','observacions','pag_observacions','pais_domicili','pais_emissor_document','perenne','perfil','poblacio','reclamat','telefon','tipus_desc','tipus_document','tipus_insc','titulacio','usoc_payment_model','usuari','valid_desc']],
'mailing'=>['INSERT'=>['mail','nom','usuari']],
'poblacions_validar'=>['INSERT'=>['cp','poble']],
'group_enrollment_attempts'=>['INSERT'=>['idpag','payload_sha256','request_key','return_token'],
'UPDATE'=>['notification_checked_at','notification_status']],
'uc107_enrollment_receipt'=>['INSERT'=>['academic_key','channel','payload_hash','request_hash','status'],
'UPDATE'=>['id_insc','idpag','return_token','status','updated_at']],
'course_enrollment_temporal_snapshot'=>['INSERT'=>['base_amount','curs_scope','descompte_id','discount_amount','enrollment_course_code','enrollment_edition','enrollment_hours','id_insc','id_preu','idpag','mes_scope','net_amount','percentatge','rule_evaluated_at_epoch','rule_fingerprint','rule_valid_from_epoch','rule_valid_to_epoch','tipus']],
'course_enrollment_stacked_coupon_snapshot'=>['INSERT'=>['base_amount','composite_fingerprint','coupon_acum','coupon_basis_amount','coupon_code','coupon_discount_amount','coupon_id','coupon_mode','coupon_percent','coupon_row_fingerprint','final_net_amount','id_insc','idpag','quote_fingerprint','temporal_discount_amount','temporal_net_amount','temporal_rule_fingerprint','total_discount_amount']],
'usoc_affiliate_enrollment_price_snapshot'=>['INSERT'=>['base_amount','course_code','course_hours','course_month','course_year','discount_amount','discount_ref_id','id_insc','id_preu','idpag','net_amount']],
'usoc_enrollment_contract_quote'=>['INSERT'=>['approval_ref','approved_at','approved_by','base_amount','contract_amount','contract_ref','course_code','course_month','course_year','discount_amount','entity_amount','id_insc','id_preu','idpag','student_amount','valid_until']],
'recent_titulat'=>['INSERT'=>['id_insc','validat']],
'course_enrollment_pricing_snapshot'=>['INSERT'=>['base_amount','discount_amount','discount_code','discount_kind','discount_mode','discount_pct','id_insc','idpag','net_amount','promotion_ref_id']],
'uc091_group_quote_snapshot'=>['INSERT'=>['idpag','revision','request_key','snapshot_sha256','snapshot_json','acceptance_token_sha256']],
'promocions'=>['UPDATE'=>['used']],
'web_sif_integration_outbox'=>['INSERT'=>['event_kind','idempotency_key','request_uuid','snapshot_sha256','source_id','source_kind','source_snapshot_json','status'],
'UPDATE'=>['ack_resource_uuid','attempts','claim_token','last_error_code','status','updated_at']],
'respGrups'=>['INSERT'=>['adreca','codi_postal','cognoms','correu','dni','idpag','nom','pais_emissor_document','poblacio','telefon','tipus_document']]],
'GIFT_RESERVATION'=>['regal'=>['INSERT'=>['adrecac','ccurs','codi','cpc','data','dedicatoria','desti','estil','import','mailc','nifc','nom_curs','nomc','observacions','origen','pais_domicili','pais_emissor_document_comprador','poblec','provinciac','telc','tipus_document_comprador']]],
'GIFT_REDEMPTION'=>['inscripcions'=>['INSERT'=>['a_pagar','adreca','any','codi_postal','cognoms','comentaris','conegut','correu','curs','data_insc','dni','factura_relacionada','idpag','insc_mailing','mes','nom','observacions','pag_observacions','pais_domicili','pais_emissor_document','perenne','perfil','poblacio','telefon','tipus_document','tipus_insc','titulacio','usuari']],
'mailing'=>['INSERT'=>['mail','nom','usuari']],
'poblacions_validar'=>['INSERT'=>['cp','poble']]],
'ENROLLMENT_JOURNAL'=>['course_enrollment_attempt_journal'=>['INSERT'=>['academic_lock_key','attempt_id','created_at','state','updated_at'],
'UPDATE'=>['error_kind','id_insc','idpag','state','updated_at']]],
'WEB_ALLOCATOR'=>['idpag_sequence'=>['UPDATE'=>['last_idpag']]]];

    public static function usesExisting(string $profile, array $base): bool
    {
        return in_array(self::selection($profile, $base), ['ABSENT','INCOMPLETE','OVERLAPPING'], true);
    }

    /** Return only a fixed diagnostic enum, never credentials or host values. */
    private static function selection(string $profile, array $base): string
    {
        if (!isset(self::PROFILES[$profile])) return 'PROFILE_EXCLUDED';
        if (!TransitionalDedicatedWebWriter::requested()) return 'FENCE_NOT_REQUESTED';
        if (basename(dirname(__DIR__)) !== 'app') return 'LAYOUT_EXCLUDED';
        if (getenv('SIF_ENV') !== 'development') return 'ENV_EXCLUDED';
        if (!in_array(strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? ''))),
            ['web-dev.prisma.cat','web-dev.prisma.cat:443'], true)) return 'HOST_EXCLUDED';
        if (($base['name'] ?? null) !== 'web_dev' || trim((string) WebRuntimeSecrets::databaseValue('WEB_DB_NAME')) !== 'web_dev'
            || !is_string($base['host'] ?? null) || trim($base['host']) === ''
            || str_starts_with(strtolower($base['host']), 'p:')
            || $base['host'] !== trim((string) WebRuntimeSecrets::databaseValue('WEB_DB_HOST'))
            || !is_string($base['user'] ?? null) || trim($base['user']) === ''
            || $base['user'] !== trim((string) WebRuntimeSecrets::databaseValue('WEB_DB_USER'))
            || !is_string($base['password'] ?? null) || $base['password'] === ''
            || $base['password'] !== WebRuntimeSecrets::databaseValue('WEB_DB_PASSWORD')) return 'BASE_MISMATCH';
        $port = WebRuntimeSecrets::databaseValue('WEB_DB_PORT');
        if (($base['port'] ?? null) !== (int) (($port === false || $port === '') ? 3306 : $port)) return 'BASE_MISMATCH';
        $prefix = 'SIF_TRANSITIONAL_' . $profile . '_DEV';
        $user = getenv($prefix . '_USER'); $password = getenv($prefix . '_PASSWORD');
        $missingUser = !is_string($user) || trim($user) === '';
        $missingPassword = !is_string($password) || $password === '';
        if ($missingUser && $missingPassword) return 'ABSENT';
        if ($missingUser || $missingPassword) return 'INCOMPLETE';
        // The original dedicated policy rejects either overlap, not just
        // equality of the pair. Ignore that unusable pair as a whole; do not
        // ever combine one dedicated field with a WEB_DB field.
        if (strcasecmp(trim($user), $base['user']) === 0 || $password === $base['password']) return 'OVERLAPPING';
        return 'DEDICATED';
    }

    public static function settings(string $profile, array $base): array
    {
        $selection = self::selection($profile, $base);
        $existing = in_array($selection, ['ABSENT','INCOMPLETE','OVERLAPPING'], true);
        try {
            if (!$existing) return TransitionalDedicatedWebWriter::settings($profile, $base);
            // Original qualification: all three DEV bits, AEAT/QR OFF; no flag changes.
            TransitionalDedicatedWebWriter::assertPrepared('SELECT 1', $profile);
            if (!isset(self::$reported[$profile])) {
                self::$reported[$profile] = true;
                self::logConfig($profile, $selection, 'EXISTING_SELECTED');
            }
            return $base;
        } catch (Throwable $e) {
            if (isset(self::PROFILES[$profile])) self::logConfig($profile, $selection, 'REFUSED');
            throw $e;
        }
    }

    private static function logConfig(string $profile, string $selection, string $result): void
    {
        error_log('WEB_DEV_ENROLLMENT_CONFIG profile='.$profile.' selection='.$selection
            .' result='.$result.' build='.self::BUILD);
    }

    public static function connect(string $profile, array $config): mysqli
    {
        if (self::usesExisting($profile, $config)) {
            self::settings($profile, $config);
            return new WebDevEnrollmentScopedMysqli($config, $profile);
        }
        return new mysqli($config['host'], $config['user'], $config['password'], $config['name'], $config['port']);
    }

    public static function assertMysqli(mysqli $db, string $profile): void
    {
        if ($db instanceof WebDevEnrollmentScopedMysqli) {
            $db->assertScope($profile);
            return;
        }
        TransitionalDedicatedWebWriter::assertMysqli($db, $profile);
    }

    /** Exact reviewed UPDATE predicates retain receipt CAS, promotion single-use,
     * journal state and allocator. Only pre-effect abort can set RESOLUTION_JSON. */
    private static function updates(string $profile): array
    {
        return match ($profile) {
            'ENROLLMENT' => [
                "UPDATE group_enrollment_attempts SET NOTIFICATION_STATUS = ?, NOTIFICATION_CHECKED_AT = CURRENT_TIMESTAMP(6) WHERE REQUEST_KEY = ?",
                "UPDATE uc107_enrollment_receipt SET IDPAG=?,STATUS='ID_RESERVED',UPDATED_AT=CURRENT_TIMESTAMP(6) WHERE REQUEST_HASH=? AND STATUS='STARTED' AND IDPAG IS NULL",
                "UPDATE uc107_enrollment_receipt SET ID_INSC=?,RETURN_TOKEN=?,STATUS='COMMITTED',UPDATED_AT=CURRENT_TIMESTAMP(6) WHERE REQUEST_HASH=? AND IDPAG=? AND STATUS='ID_RESERVED'",
                "UPDATE uc107_enrollment_receipt SET STATUS='RECONCILED_ABORTED',UPDATED_AT=CURRENT_TIMESTAMP(6), RESOLUTION_JSON=JSON_OBJECT('actor',CURRENT_USER(),'action','ABORT_WITHOUT_ENROLLMENT','reason','UC107_RUNTIME_BEFORE_EFFECTS','at_utc',UTC_TIMESTAMP(6)) WHERE REQUEST_HASH=? AND ACADEMIC_KEY=? AND PAYLOAD_HASH=? AND CHANNEL=? AND STATUS=? AND COALESCE(IDPAG,0)=? AND ID_INSC IS NULL AND RETURN_TOKEN IS NULL AND RESOLUTION_JSON IS NULL",
                'UPDATE promocions SET USED = 1 WHERE ID = ? AND CODI_DESCOMPTE = ? AND USED = 0 AND ACUM = ? AND DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP',
            ],
            'ENROLLMENT_JOURNAL' => [
                "UPDATE course_enrollment_attempt_journal SET STATE='PERSISTED', ID_INSC=?, IDPAG=?, UPDATED_AT=UTC_TIMESTAMP() WHERE ATTEMPT_ID=? AND ACADEMIC_LOCK_KEY=? AND STATE='STARTED' AND IDPAG=?",
                "UPDATE course_enrollment_attempt_journal SET IDPAG=?, UPDATED_AT=UTC_TIMESTAMP() WHERE ATTEMPT_ID=? AND STATE='STARTED' AND IDPAG IS NULL",
                "UPDATE course_enrollment_attempt_journal SET STATE='REVIEW_REQUIRED', ERROR_KIND=?, UPDATED_AT=UTC_TIMESTAMP() WHERE ATTEMPT_ID=?",
            ],
            'WEB_ALLOCATOR' => ['UPDATE idpag_sequence SET LAST_IDPAG = LAST_INSERT_ID(LAST_IDPAG + 1) WHERE ID = 1'],
            default => [],
        };
    }

    /** Prepared INSERT is limited to declared table and columns and VALUES tuples.
     * No upsert, INSERT SELECT, DELETE, DDL, or arbitrary UPDATE. */
    public static function assertSql(string $profile, string $sql, bool $prepared): void
    {
        if (!isset(self::PROFILES[$profile]) || str_contains($sql, "\0") || str_contains($sql, chr(92))) self::reject();
        $masked = preg_replace("~'(?:[^']|'')*'~s", '?', $sql);
        if (!is_string($masked) || preg_match('~[\x22\x27;]|/\*|\*/|--|#~', $masked)) self::reject();
        if (preg_match('/^\s*SELECT\b/i', $masked)) {
            if (preg_match('/\b(?:INTO|LOAD_FILE|CALL|DO|SLEEP|BENCHMARK)\b|:=|(?<!@)@(?!@)/i', $masked)
                || preg_match('/\b\x60?[a-z_][a-z_0-9]*\x60?\s*\.\s*\x60?[a-z_][a-z_0-9]*\x60?\s*\(/i', $masked)) self::reject();
            preg_match_all('/\b(?:FROM|JOIN)\s+\x60?([A-Za-z0-9_]+)\x60?\s*\./i', $masked, $schemas);
            foreach ($schemas[1] as $schema) if (!in_array(strtolower($schema), ['information_schema','web_dev'], true)) self::reject();
            // The owners may take transaction/named locks; unlike a public
            // read-only session they need these exact MySQL primitives.
            $functions = ['SELECT','IN','EXISTS','NOT','AND','OR','FROM','WHERE','ON','AS','HAVING','WHEN','THEN','ELSE',
                'USING','BY','JOIN','UNION','OVER','PARTITION','DISTINCT','ALL','ANY','SOME','VALUES','INDEX','KEY',
                'ABS','AVG','CAST','CEIL','CEILING','CHAR_LENGTH','COALESCE','CONCAT','CONCAT_WS','CONVERT','COUNT',
                'CURDATE','CURRENT_DATE','CURRENT_TIME','CURRENT_TIMESTAMP','CURTIME','DATE','DATEDIFF','DATE_ADD',
                'DATE_SUB','DATE_FORMAT','DAY','DAYOFMONTH','EXTRACT','FIND_IN_SET','FLOOR','GROUP_CONCAT','HEX',
                'IF','IFNULL','ISNULL','JSON_EXTRACT','JSON_UNQUOTE','JSON_VALID','LCASE','LEFT','LENGTH','LOWER','LTRIM','MAX',
                'MIN','MONTH','NOW','NULLIF','RAND','REPLACE','RIGHT','ROUND','RTRIM','STRCMP','SUBSTR','SUBSTRING',
                'SUBSTRING_INDEX','SUM','TIME','TIMESTAMPDIFF','TRIM','UCASE','UNHEX','UPPER','YEAR','SIGNED','UNSIGNED',
                'DECIMAL','CHAR','BINARY','INTERVAL','FIELD','GREATEST','LEAST','REGEXP','MOD','POWER','UNIX_TIMESTAMP',
                'DATABASE','USER','CURRENT_USER','CONNECTION_ID','GET_LOCK','RELEASE_LOCK','IS_USED_LOCK','IS_FREE_LOCK',
                'LAST_INSERT_ID'];
            if (preg_match('/\x60\s*\(/', $masked) || preg_match('/\bLAST_INSERT_ID\s*\(\s*[^)\s]/i', $masked)) self::reject();
            preg_match_all('/\b([A-Za-z_][A-Za-z_0-9]*)\s*\(/', $masked, $calls);
            foreach ($calls[1] as $call) if (!in_array(strtoupper($call), $functions, true)) self::reject();
            return;
        }
        $canonical = static fn(string $s): string => (string) preg_replace('/\s+/', ' ', trim($s));
        if ($profile === 'ENROLLMENT' && !$prepared
            && $canonical($sql) === 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ') return;
        if (preg_match('/^\s*UPDATE\b/i', $masked)) {
            if (!$prepared && $profile !== 'WEB_ALLOCATOR') self::reject();
            foreach (self::updates($profile) as $allowed) {
                if ($canonical($sql) === $canonical($allowed)) return;
            }
            self::reject();
        }
        if (!$prepared || !preg_match('/^\s*INSERT\s+INTO\s+\x60?([A-Za-z0-9_]+)\x60?\s*\(([^()]*)\)\s+VALUES\s+(.+)$/isD', $masked, $m)) self::reject();
        $allowed = self::PROFILES[$profile][$m[1]]['INSERT'] ?? null;
        if (!is_array($allowed)) self::reject();
        $columns = [];
        foreach (explode(',', $m[2]) as $column) {
            if (!preg_match('/^\s*(?:\x60([A-Za-z0-9_ ]+)\x60|([A-Za-z0-9_]+))\s*$/D', $column, $id)) self::reject();
            $name = strtolower($id[1] !== '' ? $id[1] : ($id[2] ?? ''));
            if (!in_array($name, $allowed, true) || isset($columns[$name])) self::reject();
            $columns[$name] = true;
        }
        $value = '(?:\?|NULL|DEFAULT|TRUE|FALSE|[0-9]+(?:\.[0-9]+)?|(?:CURRENT_DATE|CURRENT_TIME|CURRENT_TIMESTAMP|UTC_TIMESTAMP|NOW)(?:\(\s*[0-6]?\s*\))?)';
        $tuple = '\(\s*' . $value . '(?:\s*,\s*' . $value . '){' . (count($columns)-1) . '}\s*\)';
        if (!preg_match('~^\s*' . $tuple . '(?:\s*,\s*' . $tuple . ')*\s*$~iD', $m[3])) self::reject();
    }

    /** Read-only privilege probes of the core tables, before any reservation.
     * EXPLAIN INSERT SELECT WHERE false and EXPLAIN UPDATE never execute DML.
     * Optional commercial tables retain their owners' schema checks. */
    public static function probes(string $profile): array
    {
        $tables = match ($profile) {
            'ENROLLMENT' => ['inscripcions','uc107_enrollment_receipt'],
            'GIFT_RESERVATION' => ['regal'],
            'GIFT_REDEMPTION' => ['inscripcions'],
            'ENROLLMENT_JOURNAL' => ['course_enrollment_attempt_journal'],
            'WEB_ALLOCATOR' => ['idpag_sequence'],
            default => [],
        };
        $sql = [];
        foreach ($tables as $table) {
            foreach (self::PROFILES[$profile][$table] as $verb => $cols) {
                // Optional product-specific columns are checked by native SQL.
                if ($table === 'inscripcions') $cols = ['any','mes','curs','dni','idpag','a_pagar'];
                $ids = array_map(static fn(string $c): string => chr(96).$c.chr(96), $cols);
                if ($verb === 'INSERT') {
                    $list = implode(',', $ids);
                    $sql[] = "EXPLAIN INSERT INTO ".chr(96).$table.chr(96)." ($list) SELECT $list FROM ".chr(96).$table.chr(96)." WHERE 1=0";
                } else {
                    $set = implode(',', array_map(static fn(string $c): string => "$c=$c", $ids));
                    $sql[] = "EXPLAIN UPDATE ".chr(96).$table.chr(96)." SET $set WHERE 1=0";
                }
            }
        }
        return $sql;
    }

    public static function reject(): never
    {
        throw new RuntimeException('WEB_DEV_ENROLLMENT_SCOPE_REFUSED', 503);
    }
}

/** Native subclass preserves type contracts and the actual transaction owner.
 * Reviewed method calls are checked before native SQL; this is NOT physical
 * account isolation, and trusted server PHP must not use procedural bypasses. */
if (class_exists('mysqli')) {
    final class WebDevEnrollmentScopedMysqli extends mysqli
    {
        private string $scopeProfile;
        private int $scopeThread = 0;
        private bool $scopeVerified = false;

        public function __construct(array $config, string $profile)
        {
            if (!WebDevEnrollmentWriter::usesExisting($profile, $config)) WebDevEnrollmentWriter::reject();
            WebDevEnrollmentWriter::settings($profile, $config);
            $this->scopeProfile = $profile;
            $stage = 'CONNECT';
            try {
                parent::__construct($config['host'], $config['user'], $config['password'], $config['name'], $config['port']);
                $stage = 'CHARSET';
                if ($this->connect_errno || !$this->set_charset('utf8mb4')) WebDevEnrollmentWriter::reject();
                $stage = 'SESSION';
                $r = parent::query('SELECT DATABASE(), USER(), CURRENT_USER(), @@autocommit, @@SESSION.transaction_read_only');
                if (!$r instanceof mysqli_result) WebDevEnrollmentWriter::reject();
                try { $row = $r->fetch_row(); } finally { $r->free(); }
                $userPart = static function(mixed $value): string {
                    if (!is_string($value) || ($pos = strrpos($value, '@')) === false) return '';
                    return substr($value, 0, $pos);
                };
                $stage = 'IDENTITY';
                if (($row[0] ?? null) !== 'web_dev' || $userPart($row[1] ?? null) !== $config['user']
                    || $userPart($row[2] ?? null) !== $config['user'] || (string) ($row[3] ?? '') !== '1'
                    || (string) ($row[4] ?? '') !== '0') WebDevEnrollmentWriter::reject();
                foreach (WebDevEnrollmentWriter::probes($profile) as $index => $probe) {
                    $stage = 'PROBE_' . ($index + 1);
                    $r = parent::query($probe);
                    if (!$r instanceof mysqli_result) WebDevEnrollmentWriter::reject();
                    $r->free();
                }
                $stage = 'THREAD';
                $this->scopeThread = (int) $this->thread_id;
                $this->scopeVerified = $this->scopeThread > 0;
                $this->assertScope($profile);
            } catch (Throwable $e) {
                try { $this->close(); } catch (Throwable) {}
                error_log('WEB_DEV_ENROLLMENT_SCOPE_FAILED profile='.$profile.' stage='.$stage.' mysql_errno='.
                    ($e instanceof mysqli_sql_exception ? (int) $e->getCode() : 0).' build='.WebDevEnrollmentWriter::BUILD);
                throw new RuntimeException('WEB_DEV_ENROLLMENT_SCOPE_REFUSED', 503, $e);
            }
        }

        public function assertScope(string $profile): void
        {
            if (!$this->scopeVerified || $profile !== $this->scopeProfile
                || $this->scopeThread !== (int) $this->thread_id) WebDevEnrollmentWriter::reject();
            TransitionalDedicatedWebWriter::assertPrepared('SELECT 1', $profile);
        }

        /** Before a durable receipt, verify each companion on its OWN session. */
        public function preflightCompanions(bool $journal): void
        {
            $this->assertScope($this->scopeProfile);
            require_once __DIR__ . '/WebDatabaseConfig.php';
            $base = WebDatabaseConfig::read();
            foreach ($journal ? ['ENROLLMENT_JOURNAL','WEB_ALLOCATOR'] : ['WEB_ALLOCATOR'] as $profile) {
                $config = WebDevEnrollmentWriter::settings($profile, $base);
                $db = WebDevEnrollmentWriter::connect($profile, $config);
                try { WebDevEnrollmentWriter::assertMysqli($db, $profile); } finally { $db->close(); }
            }
        }

        public function prepare(string $query): mysqli_stmt|false
        {
            $this->assertScope($this->scopeProfile);
            WebDevEnrollmentWriter::assertSql($this->scopeProfile, $query, true);
            return parent::prepare($query);
        }
        public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): mysqli_result|bool
        {
            $this->assertScope($this->scopeProfile);
            if ($result_mode !== MYSQLI_STORE_RESULT) WebDevEnrollmentWriter::reject();
            WebDevEnrollmentWriter::assertSql($this->scopeProfile, $query, false);
            return parent::query($query, $result_mode);
        }
        public function real_query(string $query): bool { WebDevEnrollmentWriter::reject(); }
        public function multi_query(string $query): bool { WebDevEnrollmentWriter::reject(); }
        public function execute_query(string $query, ?array $params = null): mysqli_result|bool { WebDevEnrollmentWriter::reject(); }
        public function stmt_init(): mysqli_stmt|false { WebDevEnrollmentWriter::reject(); }
        public function change_user(string $username, string $password, ?string $database): bool { WebDevEnrollmentWriter::reject(); }
        public function select_db(string $database): bool { WebDevEnrollmentWriter::reject(); }
        public function connect(?string $hostname=null, ?string $username=null, ?string $password=null, ?string $database=null, ?int $port=null, ?string $socket=null): bool { WebDevEnrollmentWriter::reject(); }
        public function real_connect(?string $hostname=null, ?string $username=null, ?string $password=null, ?string $database=null, ?int $port=null, ?string $socket=null, int $flags=0): bool { WebDevEnrollmentWriter::reject(); }
    }
}
