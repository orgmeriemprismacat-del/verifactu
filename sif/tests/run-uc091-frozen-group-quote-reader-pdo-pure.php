<?php
declare(strict_types=1);
require_once __DIR__ . '/../../web/app/inc/Uc091GroupTierQuotePolicy.php';
require_once __DIR__ . '/../../web/app/inc/Uc091GroupTierQuoteSeal.php';
require_once __DIR__ . '/../../web/app/inc/Uc091GroupQuoteAcceptance.php';
require_once __DIR__ . '/../src/Service/Uc091FrozenGroupQuoteContract.php';
require_once __DIR__ . '/../src/Repository/Uc091FrozenGroupQuoteReader.php';
require_once __DIR__ . '/../src/Exception/SifException.php';
require_once __DIR__ . '/../src/Repository/ManualInvoiceOriginalPricingReader.php';
require_once __DIR__ . '/../src/Repository/EnrollmentFamilyHistoryEvidenceReader.php';

use Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader;
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader;
final class QuoteFakeStmt extends PDOStatement {
    private int $pos=0;
    private string $sqlState='00000';
    public function __construct(private array $rows, private ?int $failAfter=null) {}
    public function execute(?array $params=null): bool {return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {
        if ($this->failAfter !== null && $this->pos >= $this->failAfter) {
            $this->sqlState='HY000';
            return false;
        }
        return $this->rows[$this->pos++] ?? false;
    }
    public function errorCode(): ?string {return $this->sqlState;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        $rows=[];while(($row=$this->fetch($mode))!==false)$rows[]=$row;
        return $rows;
    }
    public function closeCursor(): bool {return true;}
}
final class QuoteFakeDb extends PDO {
    public bool $active=true;
    public string $database='web_dev';
    public string $session='123';
    public string $engine='InnoDB';
    public bool $persistent=false;
    public bool $denySnapshot=false;
    public bool $denyQuote=false;
    public int $rollbacks=0;
    public bool $instrumented=true;
    public string $isolation='REPEATABLE READ';
    public array $sql=[];
    public array $quoteRows=[];
    public array $members=[];
    public array $manualRows=[];
    public bool $manualSif=false;
    public bool $denyInstrumentation=false;
    public bool $failPrepare=false;
    public ?int $evidenceReadFailsAfter=null;
    public ?int $quoteReadFailsAfter=null;
    public ?int $memberReadFailsAfter=null;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function getAttribute(int $attribute): mixed {
        return match($attribute) {PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_PERSISTENT=>$this->persistent, default=>throw new RuntimeException('Unexpected attribute')};
    }
    public function exec(string $statement): int|false {
        $this->sql[]=$statement;
        if ($statement!=='SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY') throw new RuntimeException('Unexpected transaction SQL');
        if ($this->denySnapshot) {
            $e=new PDOException('private SQL error');$e->errorInfo=['42000',1142,'private'];
            throw $e;
        }
        return 0;
    }
    public function beginTransaction(): bool {if($this->active)return false;$this->active=true;return true;}
    public function rollBack(): bool {$this->rollbacks++;$this->active=false;return true;}
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->sql[]=$query;
        if(str_contains($query,'CONNECTION_ID()')) return new QuoteFakeStmt([['DB_NAME'=>$this->database,'SESSION_ID'=>$this->session]]);
        if(str_contains($query,'information_schema.TABLES')) return new QuoteFakeStmt(array_map(
            fn($name)=>['TABLE_NAME'=>$name,'ENGINE'=>$this->engine],
            ['inscripcions','curs','uc091_group_quote_snapshot','group_enrollment_attempts']));
        throw new RuntimeException('Unexpected SQL in snapshot');
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        $this->sql[]=$query;
        if ($this->failPrepare) return false;
        if ($this->manualSif && (str_contains($query,'FROM commercial_operation WHERE')
            ||str_contains($query,'FROM redsys_payment_intent'))) return new QuoteFakeStmt([]);
        if($this->manualRows!==[] && str_contains($query,'AS MARKERS')) {
            if(str_contains($query,'WHERE ID=? LIMIT 2')) return new QuoteFakeStmt([$this->manualRows[0]]);
            if(str_contains($query,'WHERE IDPAG=? ORDER BY ID LIMIT 501')) return new QuoteFakeStmt($this->manualRows);
            if(str_contains($query,'JOIN inscripcions m ON m.IDPAG=i.IDPAG')) return new QuoteFakeStmt(
                array_map(static function($row){unset($row['NET']);return $row;},$this->manualRows));
            throw new RuntimeException('Unexpected manual pricing SQL');
        }
        if ($this->denyInstrumentation && str_contains($query,'events_transactions_current')) {
            $e=new PDOException('private performance_schema denial');$e->errorInfo=['42000',1142,'private'];throw $e;
        }
        if (str_contains($query,'events_transactions_current')) return new QuoteFakeStmt(
            $this->instrumented ? [['STATE'=>$this->active?'ACTIVE':'COMMITTED',
                'ISOLATION_LEVEL'=>$this->isolation]] : [], $this->evidenceReadFailsAfter);
        if (str_contains($query,'uc091_group_quote_snapshot')) {
            if ($this->denyQuote) {$e=new PDOException('private quote SQL');$e->errorInfo=['42000',1142,'private'];throw $e;}
            return new QuoteFakeStmt($this->quoteRows, $this->quoteReadFailsAfter);
        }
        if (str_contains($query,'FROM inscripcions')) return new QuoteFakeStmt($this->members, $this->memberReadFailsAfter);
        throw new RuntimeException('Unexpected SQL in reader');
    }
}
function makeFixture(): QuoteFakeDb {
    $tiers=[['ID_PREU'=>33,'NUM_ALUMN_MIN'=>3,'NUM_ALUMN_MAX'=>4,'PREU'=>'100.00','DATAI'=>'2026-01-01','DATAF'=>null]];
    $quote=Uc091GroupTierQuotePolicy::resolve(33,3,'120.00','2026-01-01',null,$tiers,'2026-10-24 15:00:00');
    $quote['edition']=['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33];
    $quote['group_payload_sha256']=str_repeat('f',64);
    $quote['group_quoted_snapshot_sha256']=str_repeat('c',64);
    $sealed=Uc091GroupTierQuoteSeal::seal($quote,[101,102,103]);
    $json=json_encode($sealed,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $key=str_repeat('a',32);
    $db=new QuoteFakeDb();
    $token=Uc091GroupQuoteAcceptance::issue($quote,$key,'fixture-session',str_repeat('S',48),1792854000);
    $db->quoteRows=[['REQUEST_KEY'=>$key,'PAYLOAD_SHA256'=>str_repeat('f',64),
        'ACCEPTANCE_TOKEN_SHA256'=>hash('sha256',$token),'SNAPSHOT_JSON'=>$json,
        'SNAPSHOT_SHA256'=>hash('sha256','77|'.$key.'|'.$json)]];
    $db->members=array_map(static fn($id)=>['ID'=>$id,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'10','TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'100.00','ID_PREU'=>33],[101,102,103]);
    return $db;
}
$passed=0;$errors=[];
$test=static function(string $name,callable $fn)use(&$passed,&$errors):void{try{$fn();$passed++;}catch(Throwable $e){$errors[]=$name.': '.$e::class.' '.$e->getMessage();}};
$reject=static function(callable $fn):void{try{$fn();}catch(DomainException $e){return;}throw new RuntimeException('Unexpected success');};
$read=static fn(QuoteFakeDb $db,string $amount='75.00',string $paid='0.00',string $source='IDPAG:77|PAID_BEFORE:0')
    =>(new Uc091FrozenGroupQuoteReader())->read($db,77,$amount,$paid,$source);
$test('commercial-stage-reads-accepted-quote-without-bank-identity',static function():void{
    $db=makeFixture();
    $commercial=(new Uc091FrozenGroupQuoteReader())->readCommercial($db,77);
    if($commercial['scope']['commercial_total']!=='300.00'
        ||isset($commercial['scope']['paid_before'])
        ||isset($commercial['scope']['event_source_id'])
        ||count($commercial['items'])!==3
        ||count($db->sql)!==3) {
        throw new RuntimeException('Commercial-only WEB reader unexpectedly authorizes a charge');
    }
});
$test('valid-first-fraction',static function()use($read):void{$r=$read(makeFixture());if($r['scope']['commercial_total']!=='300.00')throw new RuntimeException('Wrong total');});
$test('acceptance-reference-is-digest-not-token',static function()use($read):void{
    $r=$read(makeFixture());
    if(!preg_match('/^[a-f0-9]{64}$/D',$r['acceptance_token_sha256']))throw new RuntimeException('No SHA-256 evidence');
    if(strlen($r['acceptance_token_sha256'])!==64)throw new RuntimeException('Raw bearer token leaked');
});
$test('valid-followup-fraction',static function()use($read):void{$r=$read(makeFixture(),'125.00','75.00','IDPAG:77|PAID_BEFORE:7500');if($r['scope']['pending_before']!=='225.00')throw new RuntimeException('Wrong balance');});
$test('two-SELECT-readonly',static function()use($read):void{$db=makeFixture();$read($db);if(count($db->sql)!==3||!str_contains($db->sql[1],'FOR SHARE')||!str_contains($db->sql[1],'LIMIT 2 FOR SHARE')||!str_contains($db->sql[2],'FOR SHARE'))throw new RuntimeException('Unexpected SQL');});
foreach([
 'missing-transaction'=>static function(QuoteFakeDb $db){$db->active=false;},
 'no-transaction-instrumentation'=>static function(QuoteFakeDb $db){$db->instrumented=false;},
 'read-committed'=>static function(QuoteFakeDb $db){$db->isolation='READ COMMITTED';},
 'missing-quote'=>static function(QuoteFakeDb $db){$db->quoteRows=[];},
 'duplicate-quote-result'=>static function(QuoteFakeDb $db){$db->quoteRows[]=$db->quoteRows[0];},
 'evidence-fetch-error-after-valid-row'=>static function(QuoteFakeDb $db){$db->evidenceReadFailsAfter=1;},
 'quote-fetch-error-after-valid-row'=>static function(QuoteFakeDb $db){$db->quoteReadFailsAfter=1;},
 'member-fetch-error-after-all-expected-members'=>static function(QuoteFakeDb $db){$db->memberReadFailsAfter=3;},
 'member-fetch-error-after-two-members'=>static function(QuoteFakeDb $db){$db->memberReadFailsAfter=2;},
 'bad-request-key'=>static function(QuoteFakeDb $db){$db->quoteRows[0]['REQUEST_KEY']='BAD';},
 'missing-acceptance-reference'=>static function(QuoteFakeDb $db){unset($db->quoteRows[0]['ACCEPTANCE_TOKEN_SHA256']);},
 'invalid-acceptance-reference'=>static function(QuoteFakeDb $db){$db->quoteRows[0]['ACCEPTANCE_TOKEN_SHA256']='broken';},
 'tampered-journal-digest'=>static function(QuoteFakeDb $db){$db->quoteRows[0]['SNAPSHOT_SHA256']=str_repeat('0',64);},
 'group-payload-journal-drift'=>static function(QuoteFakeDb $db){$db->quoteRows[0]['PAYLOAD_SHA256']=str_repeat('e',64);},
 'group-payload-journal-missing'=>static function(QuoteFakeDb $db){unset($db->quoteRows[0]['PAYLOAD_SHA256']);},
 'bad-quote-json'=>static function(QuoteFakeDb $db){$db->quoteRows[0]['SNAPSHOT_JSON']='INVALID';$db->quoteRows[0]['SNAPSHOT_SHA256']=hash('sha256','77|'.str_repeat('a',32).'|INVALID');},

 'wrong-registered-price'=>static function(QuoteFakeDb $db){$db->members[0]['A_PAGAR']='99.99';},
 'missing-registered-price'=>static function(QuoteFakeDb $db){unset($db->members[0]['A_PAGAR']);},
 'invalid-registered-price'=>static function(QuoteFakeDb $db){$db->members[0]['A_PAGAR']='99.995';},
 'wrong-kind'=>static function(QuoteFakeDb $db){$db->members[0]['TIPUS_INSC']='C';},
 'invalid-status'=>static function(QuoteFakeDb $db){$db->members[0]['INSC CURS']='9';},
 'extra-non-group-member'=>static function(QuoteFakeDb $db){$db->members[]=['ID'=>104,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'10','TIPUS_INSC'=>'C','INSC CURS'=>'0','A_PAGAR'=>'100.00','ID_PREU'=>33];},
 'missing-course-edition'=>static function(QuoteFakeDb $db){$db->members[0]['ID_PREU']=null;},
 'member-removed'=>static function(QuoteFakeDb $db){array_pop($db->members);},
 'member-added'=>static function(QuoteFakeDb $db){$db->members[]=['ID'=>104,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'10','ID_PREU'=>33];},
 'changed-course'=>static function(QuoteFakeDb $db){$db->members[0]['CURS']='OTHER';},
 'changed-price-code'=>static function(QuoteFakeDb $db){$db->members[0]['ID_PREU']=44;},
 'changed-idpag'=>static function(QuoteFakeDb $db){$db->members[0]['IDPAG']=99;},
 'duplicate-member'=>static function(QuoteFakeDb $db){$db->members[2]['ID']=101;},
 'missing-quote-table'=>static function(QuoteFakeDb $db){$db->failPrepare=true;},
]as$name=>$mut){$test('reject-'.$name,static function()use($mut,$read,$reject){$db=makeFixture();$mut($db);$reject(static fn()=>$read($db));});}
$test('reject-stale-installment',static fn()=>$reject(static fn()=>$read(makeFixture(),'100.00','75.00','IDPAG:77|PAID_BEFORE:0')));
$test('reject-overcharge',static fn()=>$reject(static fn()=>$read(makeFixture(),'300.01')));
// Offline regression: exercise PHP ownership and SQL shape, never a business transaction.
putenv('SIF_ENV=development');
$snapshot=static fn(QuoteFakeDb $db)=>Uc091FrozenGroupQuoteReader::withUc004Snapshot($db,
    static fn(Uc091FrozenGroupQuoteReader $r)=>$r->readUc004Snapshot($db,77));
$test('UC004 snapshot works without privileged instrumentation and does not lock WEB rows',static function()use($snapshot):void{
    $db=makeFixture();$db->active=false;$db->instrumented=false;
    $result=$snapshot($db);
    if($result['scope']['commercial_total']!=='300.00'||$db->active||$db->rollbacks!==1
        ||str_contains(implode(' ',$db->sql),'performance_schema')||str_contains(implode(' ',$db->sql),'FOR SHARE')
        ||!in_array('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY',$db->sql,true))
        throw new RuntimeException('UC004 snapshot violated ownership, evidence or SQL boundary');
});
$test('UC004 rejects ambient transaction without rolling it back',static function()use($snapshot,$reject):void{
    $db=makeFixture();$reject(fn()=>$snapshot($db));if(!$db->active||$db->rollbacks!==0)throw new RuntimeException('Foreign transaction modified');
});
foreach(['database'=>'wrong_db','engine'=>'MyISAM','persistent'=>true] as $property=>$value) {
    $test('UC004 rejects '.$property,static function()use($snapshot,$reject,$property,$value):void{
        $db=makeFixture();$db->active=false;$db->$property=$value;$reject(fn()=>$snapshot($db));
        if($db->active)throw new RuntimeException('Snapshot left open');
    });
}
$test('UC004 rejects escaped reader and changed session',static function()use($reject):void{
    $db=makeFixture();$db->active=false;
    $owner=Uc091FrozenGroupQuoteReader::withUc004Snapshot($db,fn($r)=>$r);
    $reject(fn()=>$owner->readUc004Snapshot($db,77));
    $reject(fn()=>Uc091FrozenGroupQuoteReader::withUc004Snapshot($db,function($r)use($db){$db->session='456';return $r->readUc004Snapshot($db,77);}));
    if($db->active)throw new RuntimeException('Snapshot left open');
});
foreach(['denySnapshot'=>'WEB_SNAPSHOT','denyQuote'=>'WEB_GROUP_QUOTE'] as $property=>$phase) {
    $test('UC004 retains PDO cause and SQL phase '.$phase,static function()use($snapshot,$property,$phase):void{
        $db=makeFixture();$db->active=false;$db->$property=true;
        try{$snapshot($db);}catch(Prisma\Sif\Exception\SifException $e){
            if($e->getMessage()==='UC004_SQL_'.$phase&&$e->getPrevious() instanceof PDOException&&!$db->active)return;
        }
        throw new RuntimeException('Missing diagnostic or rollback');
    });
}
// Exercise the real FAC-036 original-price entry points, not just the UC004
// snapshot helper. Model a dedicated WEB SELECT account with MySQL 1142 on
// performance_schema, plus an unregistered/untouched SIF family.
$manualFixture=static function(bool $locked=false):array{
    $web=makeFixture();$web->active=false;$web->denyInstrumentation=true;
    $web->manualRows=array_map(static fn($r)=>[
        'ID'=>$r['ID'],'IDPAG'=>$r['IDPAG'],'DNI'=>'QA-'.$r['ID'],'TIPUS_INSC'=>'G',
        'ANY'=>$r['ANY'],'MES'=>$r['MES'],'CURS'=>$r['CURS'],'Grup'=>'1',
        'ESTAT'=>'0','MARKERS'=>'','NET'=>$r['A_PAGAR']],$web->members);
    $sif=new QuoteFakeDb();$sif->active=$locked;$sif->manualSif=true;
    return [$web,$sif];
};
foreach([false,true] as $locked){
    $test('FAC036 '.($locked?'locked shared read':'preview read').' uses UC004 snapshot',static function()use($manualFixture,$locked):void{
        [$web,$sif]=$manualFixture($locked);
        $reader=new ManualInvoiceOriginalPricingReader();
        $reply=$locked?$reader->readLockedShared($web,$sif,101):$reader->read($web,$sif,101);
        if($reply['kind']!=='GRUP'||$reply['state']!=='VERIFIED_ORIGINAL_PRICE'
            ||array_column($reply['members'],'original_price')!==['120.00','120.00','120.00']
            ||array_column($reply['members'],'discount')!==['20.00','20.00','20.00']
            ||array_column($reply['members'],'net')!==['100.00','100.00','100.00']
            ||$reply['can_issue_invoice']!==false||$reply['can_register_payment']!==false
            ||$web->active||$web->rollbacks!==1||$sif->active!==$locked||$sif->rollbacks!==0
            ||str_contains(implode(' ',$web->sql),'performance_schema')||str_contains(implode(' ',$web->sql),'FOR SHARE'))
            throw new RuntimeException('Manual group original prices or transaction boundary differ');
    });
}
foreach(['quoteRows'=>[],'engine'=>'MyISAM','database'=>'web_pre','persistent'=>true] as $property=>$value){
    $test('FAC036 rejects '.$property,static function()use($manualFixture,$reject,$property,$value):void{
        [$web,$sif]=$manualFixture();$web->$property=$value;
        $reject(fn()=>(new ManualInvoiceOriginalPricingReader())->read($web,$sif,101));
        if($web->active||$sif->active)throw new RuntimeException('Leaked transaction');
    });
}
$test('FAC036 rejects drift in accepted quote and rolls back',static function()use($manualFixture,$reject):void{
    [$web,$sif]=$manualFixture();$web->members[0]['A_PAGAR']='99.99';
    $reject(fn()=>(new ManualInvoiceOriginalPricingReader())->read($web,$sif,101));
    if($web->active||$web->rollbacks!==1)throw new RuntimeException('Snapshot not rolled back');
});
$test('FAC036 non-DEV retains existing transaction proof',static function()use($manualFixture):void{
    [$web,$sif]=$manualFixture();
    putenv('SIF_ENV=preproduction');
    try {
        try{(new ManualInvoiceOriginalPricingReader())->read($web,$sif,101);}
        catch(PDOException $e){if(($e->errorInfo[1]??null)===1142&&!$web->active)return;throw $e;}
        throw new RuntimeException('Non-DEV boundary changed');
    } finally {putenv('SIF_ENV=development');}
});
echo json_encode(['scope'=>'UC091_AUTH_WEB_QUOTE_READER_PDO_OFFLINE','passed'=>$passed,'failed'=>count($errors),'errors'=>$errors,'mysql'=>'NOT_EXECUTED'],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($errors===[]?0:1);
