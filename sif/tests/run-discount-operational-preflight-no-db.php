<?php
declare(strict_types=1);

/** Real inspector, synthetic PDO and private filesystem; no MySQL, network or SMTP. */
if (PHP_SAPI !== 'cli') exit(2);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\DiscountValidationOperationalPreflight;

final class DiscountPreflightStatement extends PDOStatement
{
    public function __construct(private array $rows,private ?array $params = null) {}
    public function execute(?array $params = null): bool
    { if ($this->params !== null && $params !== $this->params) throw new RuntimeException('Bound parameters changed'); return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { return array_values($this->rows[0] ?? [])[$column] ?? false; }
    public function errorCode(): ?string { return '00000'; }
}
final class DiscountPreflightDb extends PDO
{
    public array $queries = [];
    public array $engines = [];
    public bool $duplicate = false;
    public bool $nullable = true;
    public bool $unique = true;
    public bool $foreignKey = true;
    public bool $badExpression = false;
    public int $apartats = 1;
    public array $profile = [['VALOR'=>'synthetic@example.invalid|fixture-secret|Fixture']];
    public function __construct(public string $schema,public array $columns) {}
    public function inTransaction(): bool { return false; }
    public function getAttribute(int $attribute): mixed { return PDO::ERRMODE_EXCEPTION; }
    public function exec(string $statement): int|false { throw new LogicException('Mutation attempted'); }
    public function query(string $query,?int $fetchMode = null,mixed ...$args): PDOStatement|false
    {
        $this->queries[] = $query;
        if ($query === 'SELECT DATABASE() AS schema_name' || $query === 'SELECT DATABASE()') return new DiscountPreflightStatement([['schema_name'=>$this->schema]]);
        if (str_starts_with($query,'SHOW TABLE STATUS WHERE Name IN (')) {
            return new DiscountPreflightStatement(array_map(fn($name)=>['Name'=>$name,'Engine'=>$this->engines[$name] ?? 'InnoDB'],array_keys($this->columns)));
        }
        if (preg_match('/^SHOW COLUMNS FROM `([a-z_]+)`$/D',$query,$m)) {
            return new DiscountPreflightStatement(array_map(fn($field)=>['Field'=>$field,
                'Null'=>$field === 'UUID_EVIDENCE' && !$this->nullable ? 'NO' : 'YES',
                'Extra'=>$field === 'CASE_REVIEW_KEY' ? 'STORED GENERATED' : ''],$this->columns[$m[1]] ?? []));
        }
        if ($query === 'SHOW INDEX FROM `discount_evidence_work`') return new DiscountPreflightStatement([
            ['Key_name'=>'uq_uc116_case_review','Non_unique'=>$this->unique ? 0 : 1,'Column_name'=>'CASE_REVIEW_KEY']]);
        if ($query === 'SHOW CREATE TABLE `discount_evidence_work`') {
            $expression = $this->badExpression ? "'OTHER'" : 'UUID_VALIDATION';
            return new DiscountPreflightStatement([['Create Table'=>
                "CREATE TABLE `discount_evidence_work` (\n  `CASE_REVIEW_KEY` varchar(80) GENERATED ALWAYS AS ((case when (`WORK_KIND` in (_utf8mb4'REVIEW',_utf8mb4'PRICE_PROJECTION')) then concat(`WORK_KIND`,_utf8mb4':',{$expression}) else NULL end)) STORED,\n"
                .($this->foreignKey ? '  CONSTRAINT `fk_uc116_work_evidence` FOREIGN KEY (`UUID_EVIDENCE`) REFERENCES `discount_evidence` (`UUID_EVIDENCE`)' : '').'\n)']]);
        }
        if (str_starts_with($query,'SELECT 1 AS duplicate_found FROM discount_evidence_work')) return new DiscountPreflightStatement($this->duplicate ? [['duplicate_found'=>1]] : []);
        throw new LogicException('Unexpected SQL, possible mutation: '.$query);
    }
    public function prepare(string $query,array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (str_starts_with($query,'SELECT COUNT(*) AS total FROM apartats')) return new DiscountPreflightStatement([['total'=>$this->apartats]],['/alumnes/validar-descomptes/']);
        if (str_starts_with($query,'SELECT VALOR FROM params')) return new DiscountPreflightStatement($this->profile,['autentificacioSecretaria']);
        throw new LogicException('Unexpected prepared SQL');
    }
}
$n = 0;
$assert = static function(bool $condition,string $label) use (&$n): void {
    if (!$condition) throw new RuntimeException($label);++$n;echo 'PASS '.$label.PHP_EOL;
};
$root = sys_get_temp_dir().'/discount-preflight-'.bin2hex(random_bytes(7));
mkdir($root.'/private/config',0700,true);mkdir($root.'/public',0700,true);
$files = ['config/private/uc020b-projection-hooks.php','vendor/phpmailer/src/Exception.php',
    'vendor/phpmailer/src/PHPMailer.php','vendor/phpmailer/src/SMTP.php',
    'scripts/comvive-usoc-secretary-notifications.php','scripts/comvive-discount-evidence-notices.php',
    'scripts/comvive-novice-secretary-notifications.php','templates/mail/discount-validation/enrollment.php',
    'templates/mail/discount-validation/payment-instructions.php'];
foreach ($files as $file) { if (!is_dir(dirname($root.'/'.$file))) mkdir(dirname($root.'/'.$file),0700,true);file_put_contents($root.'/'.$file,"<?php\n"); }
$config = ['env'=>'development','internal_api'=>['key_id'=>'fixture','secret'=>str_repeat('x',32)]];
$env = array_fill_keys(['SIF_UC019_SECRETARIA_DEV_ENABLED','SIF_UC019_NOTIFICATION_SMTP_DEV_ENABLED',
    'SIF_UC116_SMTP_DEV_ENABLED','SIF_UC020B_INTAKE_DEV_ENABLED','SIF_UC020B_PROJECTION_DEV_ENABLED',
    'SIF_NOVICE_SECRETARY_DECISION_ENABLED','SIF_UC111_SECRETARY_SMTP_ENABLED','SIF_NOTIFICATION_SMTP_ENABLED'],'1') + [
    'SIF_ENV'=>'development','SIF_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.invalid',
    'WEB_DEV_SMTP_MODE'=>'redirect','WEB_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.invalid',
    'SIF_UC116_PRIVATE_ROOT'=>$root.'/private','SIF_NOVICE_EVIDENCE_PRIVATE_ROOT'=>$root.'/private',
    'SIF_NOVICE_EVIDENCE_RETENTION_POLICY_CODE'=>'FIXTURE_ONLY',
];
foreach (['SIF_UC019_WEB_WRITE','SIF_UC020B_PROJECTION_WEB_WRITE'] as $prefix) {
    $env[$prefix.'_DSN']='mysql:host=127.0.0.1;dbname=web_dev';$env[$prefix.'_USER']='fixture';$env[$prefix.'_PASSWORD']='private-fixture';
}
$dbs = [
    'SIF'=>new DiscountPreflightDb('sif_dev',[
        'discount_validation'=>['UUID_VALIDATION','UUID_OPERATION','STATUS'],
        'discount_evidence'=>['UUID_EVIDENCE','UUID_VALIDATION','CONTENT_HASH','STORAGE_REF','DELETE_AFTER'],
        'discount_evidence_access_grant'=>['UUID_VALIDATION','ACTOR_ID','ACTION_CODE','REVOKED_AT','EXPIRES_AT'],
        'discount_evidence_work'=>['UUID_VALIDATION','UUID_EVIDENCE','WORK_KIND','CASE_REVIEW_KEY'],
        'novice_secretary_decision_journal'=>['REQUEST_ID','ID_INSC'],
        'notification_outbox'=>['UUID_NOTIFICATION','RECIPIENT_TYPE','STATUS','PAYLOAD_JSON'],
        'notification_delivery_attempt'=>['UUID_DELIVERY_ATTEMPT','UUID_NOTIFICATION','STATUS'],
    ]),
    'WEB'=>new DiscountPreflightDb('web_dev',[
        'inscripcions'=>['ID','IDPAG','VALID_DESC','TIPUS_DESC','USOC_PAYMENT_MODEL'],
        'recent_titulat'=>['ID_INSC','VALIDAT'],
        'usoc_affiliate_enrollment_price_snapshot'=>['ID_INSC'],
        'usoc_enrollment_contract_quote'=>['ID_INSC'],'usoc_secretary_denial_offer'=>['ID_INSC'],
        'params'=>['TIPUS','DATAI','DATAF','VALOR'],
    ]),
    'INTRA'=>new DiscountPreflightDb('intra_dev',[
        'apartats'=>['URL','ROLS_VISUALITZAR','ROLS_EDITAR'],'usuaris'=>['USUARI','ROLS','PASSWORD'],
    ]),
];
$run = static function() use (&$config,$root,&$dbs,&$env): array {
    return DiscountValidationOperationalPreflight::inspect($config,$root,static fn($key)=>$dbs[$key],static fn($key)=>$env[$key] ?? false);
};
$remove = static function(string $dir) use (&$remove): void {
    foreach (scandir($dir) as $name) { if ($name === '.' || $name === '..') continue;$p=$dir.'/'.$name;
        if (is_dir($p) && !is_link($p)) $remove($p);else unlink($p); }rmdir($dir);
};
try {
    $r=$run();
    $assert($r['checks_passed'] && $r['status']==='PREREQUISITES_READY_NO_SEND','complete independent metadata fixture passes bounded checks');
    $assert(!$r['smtp_verified'] && !$r['intra_runtime_verified'] && !$r['writer_privileges_verified']
        && !$r['case_grants_verified'] && !$r['http_roundtrip_verified'] && !$r['validation_performed'],'metadata never asserts SMTP, authority, writes or HTTP proof');
    $assert($r['smtp_profile']['status_code']==='PROFILE_READY_NO_SMTP_TEST','original Secretaria source inspected without transport');
    $encoded=json_encode($r);
    foreach (['fixture-secret','private-fixture','synthetic@example.invalid','qa@example.invalid','127.0.0.1',$root] as $secret) $assert(!str_contains($encoded,$secret),'report omits private values');
    $dbs['WEB']->schema='gestio';$dbs['WEB']->queries=[];$r=$run();
    $assert(!$r['checks_passed'] && count($dbs['WEB']->queries)===1,'wrong WEB target stops before schema or credentials');
    $dbs['WEB']->schema='web_dev';
    $config['env']='production';$reads=count($dbs['SIF']->queries);$r=$run();
    $assert($r['status']==='DEV_ONLY' && count($dbs['SIF']->queries)===$reads,'production diagnostic never opens database');$config['env']='development';
    $dbs['WEB']->engines['inscripcions']='MyISAM';$r=$run();
    $assert($r['databases']['WEB']['tables']['inscripcions']['status']==='INNODB_REQUIRED' && !$r['checks_passed'],'nontransactional enrollment cannot become ready');$dbs['WEB']->engines=[];
    $old=$dbs['SIF']->columns['discount_evidence_work'];unset($dbs['SIF']->columns['discount_evidence_work']);$r=$run();
    $assert(!$r['checks_passed'] && !$r['checks']['migration_117_structure'],'missing migration table is reported, not queried for data');$dbs['SIF']->columns['discount_evidence_work']=$old;
    foreach (['nullable','unique','foreignKey'] as $property) {
        $dbs['SIF']->$property=false;$r=$run();$assert(!$r['checks']['migration_117_structure'],'incomplete physical migration117 is rejected: '.$property);$dbs['SIF']->$property=true;
    }
    foreach (['badExpression','duplicate'] as $property) {
        $dbs['SIF']->$property=true;$r=$run();$assert(!$r['checks']['migration_117_structure'],'conflicting review identity rejected: '.$property);$dbs['SIF']->$property=false;
    }
    $dbs['INTRA']->apartats=2;$r=$run();$assert(!$r['checks']['canonical_apartat_unique'],'duplicate canonical apartat blocks readiness');$dbs['INTRA']->apartats=1;
    $dbs['WEB']->profile=[];$r=$run();$assert(!$r['checks_passed'] && $r['smtp_profile']['status_code']==='PROFILE_MISSING_OR_MULTIPLE','missing dated Secretaria profile cannot pass');$dbs['WEB']->profile=[['VALOR'=>'synthetic@example.invalid|fixture-secret|Fixture']];
    $env['WEB_DEV_SMTP_TEST_RECIPIENT']='different@example.invalid';$r=$run();$assert(!$r['checks']['web_qa_compatible'],'different WEB/PAY QA mailbox is blocked');$env['WEB_DEV_SMTP_TEST_RECIPIENT']='qa@example.invalid';
    $env['SIF_UC116_PRIVATE_ROOT']=$root.'/public';$r=$run();$assert(!$r['checks']['SIF_UC116_PRIVATE_ROOT_private_readable'],'public document storage is rejected');$env['SIF_UC116_PRIVATE_ROOT']=$root.'/private';
    $env['SIF_UC111_SECRETARY_SMTP_ENABLED']='0';$r=$run();$assert(!$r['checks']['SIF_UC111_SECRETARY_SMTP_ENABLED'],'novice SMTP readiness remains independent');$env['SIF_UC111_SECRETARY_SMTP_ENABLED']='1';
    $readOnly=true;
    foreach ($dbs as $db) foreach ($db->queries as $query) $readOnly=$readOnly && preg_match('/^(SELECT|SHOW)\s/',$query)===1;
    $assert($readOnly,'all executed diagnostic statements are SELECT or SHOW');
    $r=$run();$assert(DiscountValidationOperationalPreflight::save($root,$r),'private FTP-readable report saved atomically');
    $reportFile=$root.'/private/logs/discount-validation-preflight-last.json';
    $assert((fileperms($reportFile)&0777)===0600,'report permissions are owner only');
    $assert(json_decode(file_get_contents($reportFile),true)['checks_passed']===true,'saved report contains actual computed result');
    unlink($reportFile);symlink($root.'/public/leak.json',$reportFile);
    $assert(!DiscountValidationOperationalPreflight::save($root,$r) && !file_exists($root.'/public/leak.json'),'symlink report never writes into webroot');
    unlink($reportFile);
    // No-argument wrapper checks arguments before loading host configuration.
    $p=proc_open([PHP_BINARY,dirname(__DIR__).'/scripts/comvive-discount-validation-preflight.php','--send'],
        [1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($p);
    $assert($exit===64 && $out==='' && trim($err)==='DISCOUNT_PREFLIGHT_ARGUMENTS_NOT_ALLOWED','send argument rejected before private config or IO');
    echo "Discount operational preflight: {$n} checks PASS, synthetic PDO/files only\n";
} finally { $remove($root); }
