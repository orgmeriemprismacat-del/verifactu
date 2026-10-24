<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Domain/UuidGenerator.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceEnrollmentPolicy.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceEnrollmentStager.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentPolicy;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentStager;

final class Uc116FakePdo extends PDO
{
    public bool $active = false;
    public static array $lockOrder = [];
    public string $role;
    public string $engine = 'InnoDB';
    public array $enrollments = [];
    public array $ops = [];
    public array $parties = [];
    public array $validations = [];
    public array $grants = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    private ?array $backup = null;

    public function __construct(string $role = '') { $this->role = $role; }
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        if ($this->active) throw new RuntimeException('Nested transaction');
        $this->backup = [$this->ops, $this->parties, $this->validations, $this->grants];
        $this->active = true;
        return true;
    }
    public function commit(): bool { $this->active = false; $this->backup = null; $this->commits++; return true; }
    public function rollBack(): bool
    {
        [$this->ops, $this->parties, $this->validations, $this->grants] = $this->backup;
        $this->backup = null; $this->active = false; $this->rollbacks++;
        return true;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc116FakeStmt($this,$query); }
    public function run(string $sql,array $params): array
    {
        if (str_contains($sql, 'information_schema.TABLES')) return [['ENGINE' => $this->engine]];
        if (str_contains($sql, 'FROM inscripcions WHERE ID = ?')) {
            self::$lockOrder[] = $this->role . ':WEB_ENROLLMENT';
            return isset($this->enrollments[$params[0]]) ? [$this->enrollments[$params[0]]] : [];
        }
        if (str_contains($sql, 'FROM inscripcions WHERE IDPAG = ?')) {
            return array_values(array_filter($this->enrollments, fn($x)=>(int)$x['IDPAG']===$params[0]));
        }
        if (str_contains($sql, 'FROM commercial_operation WHERE IDEMPOTENCY_KEY')) {
            self::$lockOrder[] = $this->role . ':SIF_IDEMPOTENCY';
            return array_values(array_filter($this->ops, fn($x)=>$x['IDEMPOTENCY_KEY']===$params[0]));
        }
        if (str_contains($sql, 'FROM commercial_operation WHERE SOURCE_TYPE')) {
            return array_values(array_filter($this->ops, fn($x)=>$x['SOURCE_TYPE']==='UC116_DOC'&&$x['SOURCE_ID']===$params[0]));
        }
        if (str_starts_with($sql, 'INSERT INTO commercial_operation ')) {
            $this->ops[] = ['UUID_OPERATION'=>$params[0],'IDEMPOTENCY_KEY'=>$params[1],
                'SOURCE_TYPE'=>$params[4],'SOURCE_ID'=>$params[5],'PRODUCT_CODE'=>$params[7],
                'PRODUCT_EDITION'=>$params[8],'CLASSIFICATION'=>$params[9], 'STATUS'=>$params[11]];
            return [];
        }
        if (str_starts_with($sql, 'INSERT INTO commercial_operation_party')) {
            $this->parties[] = ['UUID_OPERATION'=>$params[0], 'PARTY_KEY'=>$params[1],
                'PARTY_ROLE'=>$params[2]];
            return [];
        }
        if (str_contains($sql, 'FROM commercial_operation_party')) {
            return array_map(static fn($x)=>['PARTY_KEY'=>$x['PARTY_KEY']], array_values(array_filter($this->parties, fn($x)=>$x['UUID_OPERATION']===$params[0] && $x['PARTY_ROLE']==='PARTICIPANT')));
        }
        if (str_contains($sql, 'FROM discount_validation')) {
            return array_values(array_filter($this->validations, fn($x)=>$x['UUID_OPERATION']===$params[0]));
        }
        if (str_starts_with($sql, 'INSERT INTO discount_validation')) {
            $this->validations[]=['UUID_VALIDATION'=>$params[0],'UUID_OPERATION'=>$params[1],
                'DISCOUNT_TYPE'=>$params[2], 'SUBJECT_PARTY_KEY'=>$params[3],'STATUS'=>$params[4]];
            return [];
        }
        if (str_contains($sql, 'FROM discount_evidence_access_grant')) {
            return array_values(array_filter($this->grants, fn($x)=>$x['UUID_VALIDATION']===$params[0]
                && $x['ACTOR_ID']===$params[1] && $x['ACTION_CODE']===$params[2]));
        }
        if (str_starts_with($sql, 'INSERT INTO discount_evidence_access_grant')) {
            $this->grants[]=['UUID_VALIDATION'=>$params[0],'ACTOR_ID'=>$params[1],
                'ACTION_CODE'=>$params[2],'GRANTED_BY'=>$params[3], 'EXPIRES_AT'=>$params[4], 'REVOKED_AT'=>null];
            return [];
        }
        throw new RuntimeException('Unexpected SQL: ' . substr($sql,0,100));
    }
}
final class Uc116FakeStmt extends PDOStatement
{
    private array $rows = [];
    private int $cursor = 0;
    public function __construct(private Uc116FakePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->rows = $this->db->run($this->sql,$params ?? []); $this->cursor=0; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = $this->rows[$this->cursor++] ?? false;
        return $row === false ? false : ($mode === PDO::FETCH_COLUMN ? reset($row) : $row);
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows=$this->rows; $this->cursor=count($rows);
        return $mode === PDO::FETCH_COLUMN ? array_map(static fn($r)=>reset($r),$rows) : $rows;
    }
    public function fetchColumn(int $column=0): mixed { $row=$this->rows[$this->cursor++]??false; return $row===false?false:array_values($row)[$column]; }
}
$ok=0;
function expect(bool $good,string $name):void { global $ok; if(!$good)throw new RuntimeException('FAIL: '.$name); $ok++; }
function rejects(callable $fn,int $status,string $name):void
{
    try {$fn();} catch(SifException $error) { expect($error->getCode()===$status,$name); return; }
    throw new RuntimeException('FAIL: '.$name.' not rejected');
}
$valid=['ID'=>42,'IDPAG'=>712,'TIPUS_DESC'=>5,'VALID_DESC'=>0,'DNI'=>' AB-1234 ' ,'CURS'=>'FORM01',
    'ANY'=>2026,'MES'=>'10','INSC CURS'=>'0','TIPUS_INSC'=>null,'PAGAMENT'=>'0.00',
    'GENERAT'=>0,'FACTURA_RELACIONADA'=>null];
foreach ([5,6,7,8] as $type) {
    $row=$valid; $row['TIPUS_DESC']=$type;
    $v=DiscountEvidenceEnrollmentPolicy::validate($row,42,712);
    expect($v['discount_type']===(string)$type && str_starts_with($v['subject'],'legacy-dni-sha256:'), 'category '.$type);
}
$invalid=[['VALID_DESC',1],['VALID_DESC',2],['TIPUS_DESC',4],['TIPUS_DESC',9],
    ['PAGAMENT','0.01'],['GENERAT',1],['FACTURA_RELACIONADA','inv1'],['INSC CURS','D'],
    ['TIPUS_INSC','T'],['DNI','?'],['CURS',''],['ANY','202'],['MES',13],['IDPAG',713]];
foreach ($invalid as [$k,$v]) {
    $row=$valid;$row[$k]=$v;
    rejects(fn()=>DiscountEvidenceEnrollmentPolicy::validate($row,42,712),409,'reject '.$k.' '.$v);
}
rejects(fn()=>DiscountEvidenceEnrollmentPolicy::validate($valid,41,712),409,'wrong ID');
rejects(fn()=>DiscountEvidenceEnrollmentPolicy::validate($valid,42,713),409,'wrong IDPAG');
$sif=new Uc116FakePdo('SIF');$web=new Uc116FakePdo('WEB');$web->enrollments[42]=$valid;
Uc116FakePdo::$lockOrder=[];
$stager=new DiscountEvidenceEnrollmentStager(new UuidGenerator());
$res=$stager->stage($sif,$web,42,712,'web-uc116',3600);
expect(!$res['idempotency_reused'] && $res['status']==='PENDING','creates pending');
$locks=Uc116FakePdo::$lockOrder;
expect(($locks[0]??null)==='SIF:SIF_IDEMPOTENCY'
    && in_array('WEB:WEB_ENROLLMENT',$locks,true)
    && array_search('SIF:SIF_IDEMPOTENCY',$locks,true)
        < array_search('WEB:WEB_ENROLLMENT',$locks,true),
    'SIF source lock always precedes WEB enrollment lock');
expect(count($sif->ops)===1 && $sif->ops[0]['CLASSIFICATION']==='NON_BILLABLE','nonbillable');
expect(count($sif->validations)===1 && count($sif->grants)===1,'validation and scoped grant');
expect($sif->grants[0]['ACTION_CODE']==='SUBMIT_EVIDENCE','no decision grant');
expect(count($sif->parties)===1 && $sif->parties[0]['PARTY_KEY']===$sif->validations[0]['SUBJECT_PARTY_KEY'],'subject bound');
$again=$stager->stage($sif,$web,42,712,'web-uc116',3600);
expect($again['idempotency_reused'] && $again['uuid_validation']===$res['uuid_validation'],'idempotent replay');
expect(count($sif->ops)===1 && count($sif->validations)===1 && count($sif->grants)===1,'no duplicate rows');
$sif->grants[0]['REVOKED_AT']='2026-10-17 00:00:00';
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',3600),403,'revocation not renewed');
$sif->grants[0]['REVOKED_AT']=null;$sif->grants[0]['EXPIRES_AT']='2026-01-01 00:00:00';
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',3600),403,'expired not renewed');
$sif->grants[0]['EXPIRES_AT']='2030-01-01 00:00:00';
$web->enrollments[42]['DNI']='ZZ987654';
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',3600),409,'changed identity refused');
$web->enrollments[42]=$valid;$web->enrollments[42]['PAGAMENT']='4.00';
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',3600),409,'payment after case creation refused');
$web->enrollments[42]=$valid;$web->engine='MyISAM';
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',3600),503,'MyISAM fail closed');
$web->engine='InnoDB';$web->enrollments[17]=$valid;$web->enrollments[17]['ID']=17;
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',3600),409,'IDPAG duplicate refused');
expect(!$sif->active && !$web->active, 'no open transactions');
expect($sif->rollbacks>=3 && $web->rollbacks>=5,'rollbacks on bad binding');
rejects(fn()=>$stager->stage($sif,$web,42,712,'',3600),422,'actor required');
rejects(fn()=>$stager->stage($sif,$web,42,712,'web-uc116',0),422,'ttl required');
echo "UC116 enrollment stager: {$ok} PASS / 0 FAIL\n";
