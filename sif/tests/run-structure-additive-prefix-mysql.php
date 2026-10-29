<?php

declare(strict_types=1);

// Synthetic fixtures in newly created migration_lab_* schemas only.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\StructureAdditivePrefixGuard;

const ADD_VALIDATION='2026_10_04_000033_serialize_usoc_validation_by_inscription.sql';
const ADD_RELEASE='2026_10_08_000001_add_aeat_attempt_release_id.sql';
const ADD_DEBT='2026_10_08_000001_add_debt_claim_case.sql';
const ADD_COURSE='2026_10_08_000001_guard_active_usoc_course_change.sql';
const ADD_NOTIFICATION='2026_10_08_000002_add_notification_cancellation.sql';
const ADD_SEED_LEDGER='2026_10_08_000008_add_seed_migration_ledger.sql';
const ADD_JOURNAL='2026_10_09_000038_add_novice_secretary_decision_journal.sql';
const ADD_JOURNAL_HASH='2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql';
const ADD_JOURNAL_INDEX='2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql';
// Source26 is exercised by the full canonical prefix26 integration fixture:
// its trace21 proof requires the genuine canonical ledger, not a fake one.
const ADDITIVE_FILES=[ADD_VALIDATION,ADD_RELEASE,ADD_DEBT,ADD_COURSE,ADD_NOTIFICATION,ADD_SEED_LEDGER,
    ADD_JOURNAL,ADD_JOURNAL_HASH,ADD_JOURNAL_INDEX];

function additiveSelected(string $name): array
{
    if (!in_array($name,[ADD_JOURNAL,ADD_JOURNAL_HASH,ADD_JOURNAL_INDEX],true)) return [];
    $plan=json_decode(file_get_contents(dirname(__DIR__,2).'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
    return array_slice(array_column($plan['files'],'migration_file'),0,26);
}

$socket=getenv('PRISMA_ADDITIVE_PREFIX_MYSQL_SOCKET');
$expected=getenv('PRISMA_ADDITIVE_PREFIX_SERVER_UUID');
if (!is_string($socket) || $socket === '') { fwrite(STDERR,"SKIP: isolated additive-prefix socket required\n"); exit(77); }
if (!is_string($expected) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected)!==1) {
    throw new RuntimeException('Explicit isolated server UUID required');
}
$dsn='mysql:unix_socket='.$socket.';charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO($dsn,'root','',$options);
if ($admin->query('SELECT VERSION()')->fetchColumn()!=='8.0.40'
    || $admin->query('SELECT @@server_uuid')->fetchColumn()!==$expected) throw new RuntimeException('Wrong isolated lab identity');

final class AdditiveReadOnlyNativePdo extends PDO
{
    public int $reads=0;
    public int $writes=0;
    private function selectOnly(string $sql): void
    {
        if (preg_match('/^SELECT\b/',ltrim($sql))!==1) { ++$this->writes; throw new LogicException('Planner attempted non-SELECT'); }
        ++$this->reads;
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    { $this->selectOnly($query); return parent::prepare($query,$options); }
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    { $this->selectOnly($query); return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$args); }
    public function exec(string $statement): int|false
    { ++$this->writes; throw new LogicException('Planner must not exec'); }
}

$database=dirname(__DIR__).'/database/migrations/';
$guard=new StructureAdditivePrefixGuard();
$prefix='migration_lab_addprefix_'.bin2hex(random_bytes(4));
$results=[];
$assertions=0;
echo json_encode(['new_synthetic_lab_prefix'=>$prefix],JSON_THROW_ON_ERROR)."\n";

function additiveCheck(bool $ok,string $label): void
{ global $assertions; if (!$ok) throw new RuntimeException('FAIL '.$label); ++$assertions; }

function additiveExec(PDO $db,string $sql): void
{
    if (preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|REPLACE)\b/i',$sql)===1
        || preg_match('/(?:^|;)\s*(?:UPDATE|DELETE)\b/i',$sql)===1) throw new LogicException('Forbidden fixture SQL');
    $db->exec($sql);
}

function additiveBase(): array
{
    global $admin,$prefix,$dsn,$options,$results;
    $schema=$prefix.'_'.str_pad((string)count($results),2,'0',STR_PAD_LEFT);
    additiveCheck(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)===1,'new isolated schema');
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new PDO($dsn.';dbname='.$schema,'root','',$options);
    additiveExec($db,'CREATE TABLE usoc_validation_decision (ID BIGINT NOT NULL PRIMARY KEY,
        ID_INSC BIGINT NOT NULL,STATE VARCHAR(30) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    additiveExec($db,'CREATE TABLE aeat_submission_attempt (ID BIGINT NOT NULL PRIMARY KEY,
        ENVIRONMENT VARCHAR(20) NOT NULL,ENDPOINT_CODE VARCHAR(80) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    additiveExec($db,'CREATE TABLE factura (ID BIGINT NOT NULL PRIMARY KEY,UUID_FACTURA CHAR(36) NOT NULL UNIQUE)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    additiveExec($db,'CREATE TABLE commercial_operation (UUID_OPERATION CHAR(36) NOT NULL PRIMARY KEY)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    additiveExec($db,"INSERT INTO commercial_operation VALUES('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee')");
    additiveExec($db,'CREATE TABLE usoc_lifecycle_execution (ID BIGINT NOT NULL PRIMARY KEY,
        ID_INSC BIGINT NOT NULL,IDPAG BIGINT NOT NULL,OPERATION VARCHAR(30) NOT NULL,STATE VARCHAR(30) NOT NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    additiveExec($db,"INSERT INTO usoc_validation_decision VALUES(1,101,'COMMITTED')");
    additiveExec($db,"INSERT INTO aeat_submission_attempt VALUES(1,'test','synthetic')");
    additiveExec($db,"INSERT INTO factura VALUES(1,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee')");
    additiveExec($db,"INSERT INTO usoc_lifecycle_execution VALUES(1,101,9001,'CANCELLATION','COMPLETED')");
    additiveExec($db,"CREATE TABLE notification_outbox (ID BIGINT AUTO_INCREMENT PRIMARY KEY,
        UUID_NOTIFICATION CHAR(36) NOT NULL UNIQUE,STATUS VARCHAR(30) NOT NULL DEFAULT 'PENDING',
        NEXT_ATTEMPT_AT DATETIME(6) NULL,PAYLOAD_JSON JSON NOT NULL,SENT_AT DATETIME(6) NULL)
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    additiveExec($db,"INSERT INTO notification_outbox(UUID_NOTIFICATION,STATUS,NEXT_ATTEMPT_AT,PAYLOAD_JSON,SENT_AT)
        VALUES('11111111-2222-4333-8444-555555555555','PENDING','2030-01-02 03:04:05.123456',
            JSON_OBJECT('synthetic','pending'),NULL),
        ('22222222-3333-4444-8555-666666666666','SENT',NULL,
            JSON_OBJECT('synthetic','sent'),'2020-01-02 03:04:05.654321')");
    return [$db,new AdditiveReadOnlyNativePdo($dsn.';dbname='.$schema,'root','',$options)];
}

function additiveOriginalRows(PDO $db): array
{
    $out=[];
    // Project original columns so that additive fields do not hide data changes.
    foreach (['usoc_validation_decision'=>'ID,ID_INSC,STATE','aeat_submission_attempt'=>'ID,ENVIRONMENT,ENDPOINT_CODE',
        'factura'=>'ID,UUID_FACTURA','usoc_lifecycle_execution'=>'ID,ID_INSC,IDPAG,OPERATION,STATE'] as $table=>$fields) {
        $out[$table]=$db->query('SELECT '.$fields.' FROM '.$table.' ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    }
    $out['notification_outbox']=$db->query('SELECT * FROM notification_outbox ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    foreach (['debt_claim_case','debt_claim_event','sif_seed_migration','commercial_operation','novice_secretary_decision_journal'] as $table) {
        $exists=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$table."'")->fetchColumn();
        if ((int)$exists===1) $out[$table]=$db->query('SELECT * FROM '.$table.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $out;
}

function additivePhysicalState(PDO $db): array
{
    $state=[];
    foreach (['TABLES'=>'TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION',
        'COLUMNS'=>'TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION',
        'STATISTICS'=>'TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX,NON_UNIQUE,COLUMN_NAME,SUB_PART',
        'TABLE_CONSTRAINTS'=>'TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE',
        'TRIGGERS'=>'TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_STATEMENT'] as $catalog=>$columns) {
        $schemaKey=$catalog==='TRIGGERS' ? 'TRIGGER_SCHEMA' : 'TABLE_SCHEMA';
        $rows=$db->query('SELECT '.$columns.' FROM information_schema.'.$catalog.' WHERE '.$schemaKey.'=DATABASE()')->fetchAll(PDO::FETCH_ASSOC);
        usort($rows,static fn(array $a,array $b):int=>strcmp(json_encode($a),json_encode($b)));
        $state[$catalog]=$rows;
    }
    return $state;
}

function additiveCase(string $label,string $file,?callable $fixture=null,bool $review=false,?array $selectedOverride=null): void
{
    global $guard,$database,$results;
    [$db,$readonly]=additiveBase();
    if ($fixture!==null) $fixture($db);
    $before=additiveOriginalRows($db);
    $physical=additivePhysicalState($db);
    $notificationCounter=$db->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notification_outbox'")->fetchColumn();
    $caught=null;
    $sql=null;
    $selected=$selectedOverride??additiveSelected($file);
    try { $sql=$guard->executionSql($readonly,$database.$file,$selected); }
    catch (RuntimeException $error) { $caught=$error->getMessage(); }
    if ($review) {
        additiveCheck($caught!==null,'divergent case must be rejected by guard before execution');
        additiveCheck(str_starts_with($caught,'SIF additive prefix REVIEW:'),
            'expected divergence must not be substituted by an unrelated database error');
        additiveCheck(additivePhysicalState($db)===$physical,'divergent state preserved before DDL');
    } else {
        if ($caught!==null) throw new RuntimeException($caught);
        additiveCheck(is_string($sql),'qualified SQL returned');
        additiveCheck(preg_match('/\\b(?:DROP|TRUNCATE|REPLACE|GRANT|REVOKE)\\b/i',$sql)!==1
            && preg_match('/(?:^|;)\\s*(?:INSERT|UPDATE|DELETE)\\b/i',$sql)!==1,'only additive structural SQL');
        additiveCheck($guard->executionSql($readonly,$database.$file,$selected)===$sql,'deterministic read-only planning');
        additiveExec($db,$sql);
        $guard->assertAfter($readonly,$database.$file,$selected);
        additiveCheck($guard->executionSql($readonly,$database.$file,$selected)==='DO 0','exact source replay no-op');
    }
    additiveCheck(($caught!==null)===$review,'expected outcome');
    $after=additiveOriginalRows($db);
    foreach ($before as $table=>$rows) {
        $actual=$after[$table]??null;
        $preserved=is_array($actual) && count($actual)===count($rows);
        foreach ($rows as $position=>$row) {
            $preserved=$preserved && isset($actual[$position]) && array_intersect_key($actual[$position],$row)===$row;
            if ($table==='notification_outbox') {
                foreach (['CANCELLED_AT','CANCEL_REASON'] as $field) {
                    if (!array_key_exists($field,$row) && array_key_exists($field,$actual[$position])) {
                        $preserved=$preserved && $actual[$position][$field]===null;
                    }
                }
            }
            if ($table==='novice_secretary_decision_journal') {
                foreach (['STUDENT_RECIPIENT_HASH','SECRETARY_RECIPIENT_HASH'] as $field) {
                    if (!array_key_exists($field,$row) && array_key_exists($field,$actual[$position])) {
                        $preserved=$preserved && $actual[$position][$field]===null;
                    }
                }
            }
        }
        additiveCheck($preserved,'all original synthetic row cells preserved: '.$table);
    }
    foreach (array_diff(array_keys($after),array_keys($before)) as $table) additiveCheck($after[$table]===[],'new tables contain no synthesized history');
    additiveCheck($db->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='notification_outbox'")->fetchColumn()===$notificationCounter,
        'notification auto-increment counter preserved');
    additiveCheck($readonly->writes===0 && $readonly->reads>0,'planning and postflight SELECT-only');
    additiveCheck((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='sif_schema_migration'")->fetchColumn()===0,'no canonical migration ledger created');
    $seedLedgerPresent=(int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='sif_seed_migration'")->fetchColumn();
    $expectedSeedLedger=isset($before['sif_seed_migration']) || ($file===ADD_SEED_LEDGER && !$review);
    additiveCheck($seedLedgerPresent===($expectedSeedLedger ? 1 : 0),'only reviewed source creates seed ledger structure');
    $results[]=['label'=>$label,'passed'=>true,'review_expected'=>$review,'rows_preserved'=>true,'planner_write_attempts'=>0];
    echo 'PASS '.$label."\n";
}

function additiveJournalForecastCase(string $file): void
{
    global $guard,$database,$results;
    [$db,$readonly]=additiveBase();
    $before=additiveOriginalRows($db);$physical=additivePhysicalState($db);
    $selected=additiveSelected($file);
    $sql=$guard->executionSql($readonly,$database.$file,$selected);
    additiveCheck(str_starts_with($sql,'ALTER TABLE novice_secretary_decision_journal'),'closed journal future ALTER prepared');
    $rejected=false;
    try { $guard->assertAfter($readonly,$database.$file,$selected); }
    catch (RuntimeException) { $rejected=true; }
    additiveCheck($rejected,'missing journal cannot satisfy future postflight');
    additiveCheck(additiveOriginalRows($db)===$before && additivePhysicalState($db)===$physical,'forecast changed no row or structure');
    additiveExec($db,$guard->executionSql($readonly,$database.ADD_JOURNAL,$selected));
    $guard->assertAfter($readonly,$database.ADD_JOURNAL,$selected);
    additiveExec($db,$guard->executionSql($readonly,$database.$file,$selected));
    $guard->assertAfter($readonly,$database.$file,$selected);
    additiveCheck($guard->executionSql($readonly,$database.$file,$selected)==='DO 0','future ALTER replay no-op after qualified predecessor');
    additiveCheck((int)$db->query('SELECT COUNT(*) FROM novice_secretary_decision_journal')->fetchColumn()===0,'future CREATE synthesized no journal history');
    $after=additiveOriginalRows($db);unset($after['novice_secretary_decision_journal']);
    additiveCheck($after===$before,'all preexisting rows preserved by predecessor and future ALTER');
    additiveCheck($readonly->writes===0 && $readonly->reads>0,'future forecast and postflight SELECT-only');
    additiveCheck((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME IN ('sif_schema_migration','sif_seed_migration')")->fetchColumn()===0,'forecast created no ledger or seed row');
    $label='qualified absent-journal forecast then predecessor '.$file;
    $results[]=['label'=>$label,'passed'=>true,'review_expected'=>false,'rows_preserved'=>true,'planner_write_attempts'=>0];
    echo 'PASS '.$label."\n";
}

try {
    foreach (ADDITIVE_FILES as $file) {
        $fixture=in_array($file,[ADD_JOURNAL_HASH,ADD_JOURNAL_INDEX],true)
            ?static function(PDO $db):void { global $database;additiveExec($db,file_get_contents($database.ADD_JOURNAL)); }
            :null;
        additiveCase('missing canonical objects '.$file,$file,$fixture);
    }
    additiveCase('validation exact column resumes missing unique index',ADD_VALIDATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE usoc_validation_decision ADD COLUMN ACTIVE_ID_INSC BIGINT
            GENERATED ALWAYS AS(CASE WHEN STATE='REQUESTED' THEN ID_INSC ELSE NULL END) STORED");
    });
    additiveCase('release exact column resumes missing index',ADD_RELEASE,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE aeat_submission_attempt ADD COLUMN RELEASE_ID VARCHAR(128) NULL AFTER ENDPOINT_CODE');
    });
    additiveCase('course exact column resumes missing unique index',ADD_COURSE,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE usoc_lifecycle_execution ADD COLUMN ACTIVE_COURSE_CHANGE_KEY VARCHAR(100)
            GENERATED ALWAYS AS(CASE WHEN OPERATION='COURSE_CHANGE' AND STATE IN('REQUESTED','REVIEW_REQUIRED')
            THEN CONCAT(ID_INSC,':',IDPAG) ELSE NULL END) STORED");
    });
    additiveCase('validation observed 0900 table default remains additive',ADD_VALIDATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE usoc_validation_decision DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    });
    additiveCase('course observed 0900 table default remains additive',ADD_COURSE,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE usoc_lifecycle_execution DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    });
    additiveCase('course 0900 exact inherited generated column resumes index',ADD_COURSE,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE usoc_lifecycle_execution DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        additiveExec($db,"ALTER TABLE usoc_lifecycle_execution ADD COLUMN ACTIVE_COURSE_CHANGE_KEY VARCHAR(100)
            GENERATED ALWAYS AS(CASE WHEN OPERATION='COURSE_CHANGE' AND STATE IN('REQUESTED','REVIEW_REQUIRED')
            THEN CONCAT(ID_INSC,':',IDPAG) ELSE NULL END) STORED");
    });
    additiveCase('course 0900 default with divergent generated column collation remains review',ADD_COURSE,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE usoc_lifecycle_execution DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        additiveExec($db,"ALTER TABLE usoc_lifecycle_execution ADD COLUMN ACTIVE_COURSE_CHANGE_KEY VARCHAR(100)
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            GENERATED ALWAYS AS(CASE WHEN OPERATION='COURSE_CHANGE' AND STATE IN('REQUESTED','REVIEW_REQUIRED')
            THEN CONCAT(ID_INSC,':',IDPAG) ELSE NULL END) STORED");
    },true);
    additiveCase('validation divergent generated literal remains review',ADD_VALIDATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE usoc_validation_decision ADD COLUMN ACTIVE_ID_INSC BIGINT
            GENERATED ALWAYS AS(CASE WHEN STATE='requested' THEN ID_INSC ELSE NULL END) STORED");
    },true);
    additiveCase('validation divergent nonunique index remains review',ADD_VALIDATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE usoc_validation_decision ADD COLUMN ACTIVE_ID_INSC BIGINT
            GENERATED ALWAYS AS(CASE WHEN STATE='REQUESTED' THEN ID_INSC ELSE NULL END) STORED,
            ADD KEY uq_usoc_validation_active_inscription(ACTIVE_ID_INSC)");
    },true);
    additiveCase('validation duplicate requested inscriptions remain review',ADD_VALIDATION,static function(PDO $db):void {
        additiveExec($db,"INSERT INTO usoc_validation_decision VALUES(2,202,'REQUESTED'),(3,202,'REQUESTED')");
    },true);
    additiveCase('release divergent width remains review',ADD_RELEASE,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE aeat_submission_attempt ADD COLUMN RELEASE_ID VARCHAR(127) NULL AFTER ENDPOINT_CODE');
    },true);
    additiveCase('release divergent index column order remains review',ADD_RELEASE,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE aeat_submission_attempt ADD COLUMN RELEASE_ID VARCHAR(128) NULL AFTER ENDPOINT_CODE,
            ADD KEY idx_aeat_attempt_release(RELEASE_ID,ENVIRONMENT)');
    },true);
    additiveCase('course duplicate active pairs remain review',ADD_COURSE,static function(PDO $db):void {
        additiveExec($db,"INSERT INTO usoc_lifecycle_execution VALUES(2,202,9002,'COURSE_CHANGE','REQUESTED'),
            (3,202,9002,'COURSE_CHANGE','REVIEW_REQUIRED')");
    },true);
    additiveCase('course divergent prefix index remains review',ADD_COURSE,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE usoc_lifecycle_execution ADD COLUMN ACTIVE_COURSE_CHANGE_KEY VARCHAR(100)
            GENERATED ALWAYS AS(CASE WHEN OPERATION='COURSE_CHANGE' AND STATE IN('REQUESTED','REVIEW_REQUIRED')
            THEN CONCAT(ID_INSC,':',IDPAG) ELSE NULL END) STORED,
            ADD UNIQUE KEY uq_usoc_lifecycle_active_course_change(ACTIVE_COURSE_CHANGE_KEY(20))");
    },true);
    additiveCase('existing source trigger remains review',ADD_RELEASE,static function(PDO $db):void {
        additiveExec($db,"CREATE TRIGGER synthetic_attempt_guard BEFORE INSERT ON aeat_submission_attempt
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic forbidden trigger'");
    },true);
    additiveCase('debt partial exact case table resumes event table',ADD_DEBT,static function(PDO $db):void {
        global $database;
        $source=file_get_contents($database.ADD_DEBT);
        $at=strpos($source,'CREATE TABLE IF NOT EXISTS debt_claim_event');
        if ($at===false) throw new LogicException('Closed source fixture not found');
        additiveExec($db,substr($source,0,$at));
        additiveExec($db,"INSERT INTO debt_claim_case(UUID_CASE,SOURCE_TYPE,SOURCE_ID,STATE,CURRENT_STAGE,POLICY_VERSION,REASON_CODE,CORRELATION_ID,ACTOR_ID)
            VALUES('bbbbbbbb-cccc-4ddd-8eee-ffffffffffff','SYNTHETIC','source-1','OPEN','FIRST','synthetic','TEST','synthetic','test')");
    });
    additiveCase('debt divergent nullable field remains review',ADD_DEBT,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('PAYER_TYPE VARCHAR(30) NULL','PAYER_TYPE VARCHAR(31) NULL',file_get_contents($database.ADD_DEBT)));
    },true);
    additiveCase('debt divergent CHECK literal remains review',ADD_DEBT,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace("'OPEN', 'PAUSED'","'open', 'PAUSED'",file_get_contents($database.ADD_DEBT)));
    },true);
    additiveCase('debt divergent FK delete rule remains review',ADD_DEBT,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('REFERENCES factura(UUID_FACTURA)','REFERENCES factura(UUID_FACTURA) ON DELETE CASCADE',file_get_contents($database.ADD_DEBT)));
    },true);
    additiveCase('debt divergent extra column remains review',ADD_DEBT,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_DEBT));
        additiveExec($db,'ALTER TABLE debt_claim_event ADD COLUMN EXTRA_SOURCE INT NULL');
    },true);
    additiveCase('debt parent incompatible collation remains review',ADD_DEBT,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE factura CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    },true);
    additiveCase('debt parent nontransactional engine remains review',ADD_DEBT,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE factura ENGINE=MyISAM');
    },true);
    additiveCase('notification observed 0900 default remains additive',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    });
    additiveCase('notification exact timestamp column resumes reason only',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL');
    });
    additiveCase('notification exact pair with historical values is preserved',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) NULL');
        additiveExec($db,"INSERT INTO notification_outbox(UUID_NOTIFICATION,STATUS,NEXT_ATTEMPT_AT,PAYLOAD_JSON,SENT_AT,CANCELLED_AT,CANCEL_REASON)
            VALUES('33333333-4444-4555-8666-777777777777','CANCELLED',NULL,JSON_OBJECT('synthetic','already-cancelled'),NULL,
                '2021-02-03 04:05:06.123456','synthetic prior cancellation')");
    });
    additiveCase('notification exact 0900 inherited pair replays',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) NULL');
    });
    additiveCase('notification reverse partial state remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCEL_REASON VARCHAR(120) NULL');
    },true);
    additiveCase('notification divergent timestamp precision remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(3) NULL');
    },true);
    additiveCase('notification divergent reason width remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(119) NULL');
    },true);
    additiveCase('notification divergent timestamp default remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL DEFAULT CURRENT_TIMESTAMP(6)');
    },true);
    additiveCase('notification divergent generated field remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6)
            GENERATED ALWAYS AS(SENT_AT) STORED');
    },true);
    additiveCase('notification divergent field comment remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL COMMENT 'unreviewed marker'");
    },true);
    additiveCase('notification divergent nullable property remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) NOT NULL DEFAULT ''");
    },true);
    additiveCase('notification divergent pair ordinal remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCEL_REASON VARCHAR(120) NULL,
            ADD COLUMN CANCELLED_AT DATETIME(6) NULL');
    },true);
    additiveCase('notification divergent trailing column remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) NULL,ADD COLUMN EXTRA_NOTIFICATION INT NULL');
    },true);
    additiveCase('notification divergent inherited reason collation remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NULL');
    },true);
    additiveCase('notification extra index on cancellation field remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) NULL,ADD KEY idx_unreviewed_cancel(CANCELLED_AT)');
    },true);
    additiveCase('notification extra CHECK on cancellation field remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE notification_outbox ADD COLUMN CANCELLED_AT DATETIME(6) NULL,
            ADD COLUMN CANCEL_REASON VARCHAR(120) NULL,
            ADD CONSTRAINT chk_unreviewed_cancel CHECK(CANCELLED_AT IS NULL OR CANCEL_REASON IS NOT NULL)');
    },true);
    additiveCase('notification unrelated base CHECK remains intact',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE notification_outbox ADD CONSTRAINT chk_synthetic_notification_status
            CHECK(STATUS IN ('PENDING','SENT','CANCELLED'))");
    });
    additiveCase('notification existing trigger remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,"CREATE TRIGGER synthetic_notification_guard BEFORE INSERT ON notification_outbox
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic notification trigger'");
    },true);
    additiveCase('notification divergent base status default remains review',ADD_NOTIFICATION,static function(PDO $db):void {
        additiveExec($db,"ALTER TABLE notification_outbox MODIFY COLUMN STATUS VARCHAR(30) NOT NULL DEFAULT 'SENT'");
    },true);
    additiveCase('seed ledger exact empty table replays without inserting seeds',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
    });
    additiveCase('seed ledger divergent file width remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('SEED_FILE VARCHAR(255)','SEED_FILE VARCHAR(254)',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent hash width remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('SHA256 CHAR(64)','SHA256 CHAR(63)',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger nullable hash remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('SHA256 CHAR(64) NOT NULL','SHA256 CHAR(64) NULL',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent timestamp precision remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('APPLIED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'APPLIED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent timestamp default remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('DEFAULT CURRENT_TIMESTAMP',"DEFAULT '2020-01-02 03:04:05'",file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger extra column remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
        additiveExec($db,'ALTER TABLE sif_seed_migration ADD COLUMN UNREVIEWED_SOURCE INT NULL');
    },true);
    additiveCase('seed ledger reordered columns remain review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
        additiveExec($db,'ALTER TABLE sif_seed_migration MODIFY COLUMN SHA256 CHAR(64) NOT NULL AFTER APPLIED_AT');
    },true);
    additiveCase('seed ledger extra index remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
        additiveExec($db,'ALTER TABLE sif_seed_migration ADD KEY idx_unreviewed_seed_hash(SHA256)');
    },true);
    additiveCase('seed ledger prefix primary key remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('SEED_FILE VARCHAR(255) NOT NULL PRIMARY KEY',
            'SEED_FILE VARCHAR(255) NOT NULL,PRIMARY KEY(SEED_FILE(20))',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger extra CHECK remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
        additiveExec($db,'ALTER TABLE sif_seed_migration ADD CONSTRAINT chk_unreviewed_seed CHECK(CHAR_LENGTH(SHA256)=64)');
    },true);
    additiveCase('seed ledger extra foreign key remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
        additiveExec($db,'CREATE TABLE synthetic_seed_parent (SEED_FILE VARCHAR(255) PRIMARY KEY)
            ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        additiveExec($db,'ALTER TABLE sif_seed_migration ADD CONSTRAINT fk_unreviewed_seed
            FOREIGN KEY(SEED_FILE) REFERENCES synthetic_seed_parent(SEED_FILE)');
    },true);
    additiveCase('seed ledger existing trigger remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,file_get_contents($database.ADD_SEED_LEDGER));
        additiveExec($db,"CREATE TRIGGER synthetic_seed_guard BEFORE INSERT ON sif_seed_migration
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic seed trigger'");
    },true);
    additiveCase('seed ledger nontransactional engine remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        // MEMORY accepts the canonical utf8mb4 VARCHAR(255) key width;
        // MyISAM would fail CREATE at its1000-byte limit before guard review.
        additiveExec($db,str_replace('ENGINE=InnoDB','ENGINE=MEMORY',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent table collation remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('utf8mb4_unicode_ci','utf8mb4_0900_ai_ci',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent column collation remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('SHA256 CHAR(64)','SHA256 CHAR(64) COLLATE utf8mb4_0900_ai_ci',file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent column comment remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,str_replace('SHA256 CHAR(64) NOT NULL',"SHA256 CHAR(64) NOT NULL COMMENT 'unreviewed marker'",file_get_contents($database.ADD_SEED_LEDGER)));
    },true);
    additiveCase('seed ledger divergent table comment remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        global $database;
        additiveExec($db,rtrim(file_get_contents($database.ADD_SEED_LEDGER),"\n;")." COMMENT='unreviewed marker';");
    },true);
    additiveCase('seed ledger view remains review',ADD_SEED_LEDGER,static function(PDO $db):void {
        additiveExec($db,"CREATE VIEW sif_seed_migration AS SELECT CAST('synthetic.sql' AS CHAR(255)) AS SEED_FILE,
            REPEAT('0',64) AS SHA256,CURRENT_TIMESTAMP AS APPLIED_AT WHERE 1=0");
    },true);
    $journalBase=static function(PDO $db):void {
        global $database;additiveExec($db,file_get_contents($database.ADD_JOURNAL));
    };
    $journalHistory=static function(PDO $db) use($journalBase):void {
        $journalBase($db);
        additiveExec($db,"INSERT INTO novice_secretary_decision_journal(UUID_JOURNAL,REQUEST_ID,UUID_OPERATION,
            ID_INSC,DESIRED_VALIDAT,ACTOR_ID,REQUEST_FINGERPRINT,STATE,REQUESTED_AT)
            VALUES('bbbbbbbb-cccc-4ddd-8eee-ffffffffffff','synthetic-journal-request',
                'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',101,1,'synthetic-actor',REPEAT('a',64),
                'OUTBOX_QUEUED','2020-01-02 03:04:05.123456')");
    };
    additiveCase('journal exact populated base is preserved',ADD_JOURNAL,$journalHistory);
    additiveCase('journal replay retains exact selected future fields and indexes',ADD_JOURNAL,
        static function(PDO $db) use($journalHistory):void {
            global $database;$journalHistory($db);
            additiveExec($db,file_get_contents($database.ADD_JOURNAL_HASH));
            additiveExec($db,file_get_contents($database.ADD_JOURNAL_INDEX));
        });
    additiveCase('journal rejects future recipient fields outside selected22',ADD_JOURNAL,
        static function(PDO $db) use($journalBase):void {
            global $database;$journalBase($db);additiveExec($db,file_get_contents($database.ADD_JOURNAL_HASH));
        },true,array_slice(additiveSelected(ADD_JOURNAL),0,22));
    additiveCase('journal rejects future lookup indexes outside selected22',ADD_JOURNAL,
        static function(PDO $db) use($journalBase):void {
            global $database;$journalBase($db);additiveExec($db,file_get_contents($database.ADD_JOURNAL_INDEX));
        },true,array_slice(additiveSelected(ADD_JOURNAL),0,22));
    additiveCase('journal divergent actor width remains review',ADD_JOURNAL,static function(PDO $db):void {
        global $database;additiveExec($db,str_replace('ACTOR_ID VARCHAR(100)','ACTOR_ID VARCHAR(101)',file_get_contents($database.ADD_JOURNAL)));
    },true);
    additiveCase('journal divergent state default remains review',ADD_JOURNAL,static function(PDO $db):void {
        global $database;additiveExec($db,str_replace("DEFAULT 'REQUESTED'","DEFAULT 'REVIEW_REQUIRED'",file_get_contents($database.ADD_JOURNAL)));
    },true);
    additiveCase('journal divergent CHECK state token remains review',ADD_JOURNAL,static function(PDO $db):void {
        global $database;additiveExec($db,str_replace("'LEGACY_COMMITTED'","'legacy_committed'",file_get_contents($database.ADD_JOURNAL)));
    },true);
    additiveCase('journal divergent FK delete behavior remains review',ADD_JOURNAL,static function(PDO $db):void {
        global $database;additiveExec($db,str_replace('REFERENCES commercial_operation(UUID_OPERATION)',
            'REFERENCES commercial_operation(UUID_OPERATION) ON DELETE CASCADE',file_get_contents($database.ADD_JOURNAL)));
    },true);
    additiveCase('journal extra CHECK remains review',ADD_JOURNAL,static function(PDO $db) use($journalBase):void {
        $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal ADD CONSTRAINT chk_extra_journal CHECK(ID_INSC>0)');
    },true);
    additiveCase('journal extra index remains review',ADD_JOURNAL,static function(PDO $db) use($journalBase):void {
        $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal ADD KEY idx_extra_journal(ACTOR_ID)');
    },true);
    additiveCase('journal noncanonical table default remains review',ADD_JOURNAL,static function(PDO $db):void {
        global $database;additiveExec($db,file_get_contents($database.ADD_JOURNAL));
        additiveExec($db,'ALTER TABLE novice_secretary_decision_journal DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
    },true);
    additiveCase('journal parent UUID collation divergence remains review',ADD_JOURNAL,static function(PDO $db):void {
        additiveExec($db,'ALTER TABLE commercial_operation MODIFY COLUMN UUID_OPERATION CHAR(36)
            CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL');
    },true);
    additiveCase('journal preexisting trigger remains review',ADD_JOURNAL,static function(PDO $db) use($journalBase):void {
        $journalBase($db);additiveExec($db,"CREATE TRIGGER synthetic_journal_guard BEFORE INSERT ON novice_secretary_decision_journal
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic journal guard'");
    },true);
    additiveCase('journal recipient ADD preserves historical OUTBOX_QUEUED with NULL hashes',ADD_JOURNAL_HASH,$journalHistory);
    additiveCase('journal recipient partial first field resumes second',ADD_JOURNAL_HASH,
        static function(PDO $db) use($journalHistory):void {
            $journalHistory($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal ADD COLUMN STUDENT_RECIPIENT_HASH CHAR(64) NULL');
        });
    additiveCase('journal recipient exact pair preserves nonNULL existing hash',ADD_JOURNAL_HASH,
        static function(PDO $db) use($journalBase):void {
            global $database;$journalBase($db);additiveExec($db,file_get_contents($database.ADD_JOURNAL_HASH));
            additiveExec($db,"INSERT INTO novice_secretary_decision_journal(UUID_JOURNAL,REQUEST_ID,UUID_OPERATION,
                ID_INSC,DESIRED_VALIDAT,ACTOR_ID,REQUEST_FINGERPRINT,STUDENT_RECIPIENT_HASH,SECRETARY_RECIPIENT_HASH)
                VALUES('bbbbbbbb-cccc-4ddd-8eee-ffffffffffff','synthetic-hashed-request',
                    'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',101,1,'synthetic-actor',REPEAT('a',64),REPEAT('b',64),NULL)");
        });
    additiveCase('journal reverse partial recipient fields remain review',ADD_JOURNAL_HASH,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal ADD COLUMN SECRETARY_RECIPIENT_HASH CHAR(64) NULL');
        },true);
    additiveCase('journal recipient wrong width remains review',ADD_JOURNAL_HASH,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal ADD COLUMN STUDENT_RECIPIENT_HASH CHAR(63) NULL');
        },true);
    additiveCase('journal recipient default remains review',ADD_JOURNAL_HASH,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,"ALTER TABLE novice_secretary_decision_journal ADD COLUMN STUDENT_RECIPIENT_HASH CHAR(64) NULL DEFAULT ''");
        },true);
    additiveCase('journal recipient wrong collation remains review',ADD_JOURNAL_HASH,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal ADD COLUMN STUDENT_RECIPIENT_HASH
                CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NULL');
        },true);
    additiveCase('journal lookup first existing index resumes other',ADD_JOURNAL_INDEX,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal
                ADD INDEX idx_uc111_journal_student_notice(STUDENT_UUID_NOTIFICATION)');
        });
    additiveCase('journal lookup reverse partial index is additive',ADD_JOURNAL_INDEX,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal
                ADD INDEX idx_uc111_journal_secretary_notice(SECRETARY_UUID_NOTIFICATION)');
        });
    additiveCase('journal lookup unique variant remains review',ADD_JOURNAL_INDEX,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal
                ADD UNIQUE INDEX idx_uc111_journal_student_notice(STUDENT_UUID_NOTIFICATION)');
        },true);
    additiveCase('journal lookup prefix variant remains review',ADD_JOURNAL_INDEX,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal
                ADD INDEX idx_uc111_journal_student_notice(STUDENT_UUID_NOTIFICATION(20))');
        },true);
    additiveCase('journal lookup wrong target remains review',ADD_JOURNAL_INDEX,
        static function(PDO $db) use($journalBase):void {
            $journalBase($db);additiveExec($db,'ALTER TABLE novice_secretary_decision_journal
                ADD INDEX idx_uc111_journal_student_notice(SECRETARY_UUID_NOTIFICATION)');
        },true);
    additiveJournalForecastCase(ADD_JOURNAL_HASH);
    additiveJournalForecastCase(ADD_JOURNAL_INDEX);
    $report=['format'=>'PRISMA_STRUCTURE_ADDITIVE_PREFIX_NATIVE_V1','mysql'=>'8.0.40','cases'=>$results,
        'passed'=>count($results),'failed'=>0,'assertions'=>$assertions,
        'runtime_source_sha256'=>hash_file('sha256',dirname(__DIR__).'/src/Database/StructureAdditivePrefixGuard.php'),
        'test_source_sha256'=>hash_file('sha256',__FILE__),
        'canonical_sources_sha256'=>array_combine(ADDITIVE_FILES,array_map(static fn(string $file):string=>hash_file('sha256',$database.$file),ADDITIVE_FILES)),
        'only_new_lab_schemas'=>true,'manual_ledger_changes'=>false,'seed_payloads_executed'=>0,
        'drop_truncate_executed'=>false,'fiscal_services_called'=>false,'application_allowed'=>false];
    $output=getenv('PRISMA_ADDITIVE_PREFIX_EVIDENCE');
    if (is_string($output) && $output!=='') {
        $handle=fopen($output,'x');
        if ($handle===false) throw new RuntimeException('Evidence must be new');
        chmod($output,0600); fwrite($handle,json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n"); fclose($handle);
    }
    echo 'RESULT '.count($results).' PASS / 0 FAIL; '.$assertions." assertions\n";
} catch (Throwable $error) { fwrite(STDERR,'FAIL '.$error->getMessage()."\n"); exit(1); }
