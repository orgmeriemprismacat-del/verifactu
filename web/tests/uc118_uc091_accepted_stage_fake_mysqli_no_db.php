<?php
declare(strict_types=1);
/** Real UC118/UC091 graph and HMAC; only mysqli IO is synthetic. No network/DB/SMTP. */
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('Requires php -n without mysqli extension');
}
class mysqli
{
    public array $queries = [];
    public array $statements = [];
    public array $writes = [];
    public array $academic = ['2026-11-01','2027-01-31','30',null];
    public array $faults = [];
    public string $price = '100.00';
    public string $transaction = 'ACTIVE';
    public string $isolation = 'REPEATABLE READ';
    public string $payload;
    public array $members;
    public function __construct()
    {
        $this->payload = str_repeat('e',64);
        $this->members = [[1,'C01',2026,'B2','G','0','100.00'],
            [2,'C01',2026,'B2','G','0','100.00'],[3,'C01',2026,'B2','G','0','100.00']];
    }
    public function prepare(string $sql): mysqli_stmt
    {
        $this->queries[]=$sql;
        if (str_starts_with($sql,'SELECT DATAI, DATAF')) {
            $kind='academic';$rows=[$this->academic];
        } elseif (str_starts_with($sql,'SELECT DATE_FORMAT')) {
            $kind='clock';$rows=[['2026-10-27 10:00:00']];
        } elseif (str_contains($sql,'SELECT c.ID_PREU')) {
            $kind='tariff';$rows=[['33','30','120.00','2026-01-01',null]];
        } elseif (str_contains($sql,'FROM descomptes_grup')) {
            $kind='tiers';$rows=[['33','TOTS','TOTS','3','5',$this->price,'2026-01-01',null]];
        } elseif (str_contains($sql,'FROM group_enrollment_attempts')) {
            $kind='attempt';$rows=[['101',$this->payload]];
        } elseif (str_contains($sql,'FROM inscripcions')) {
            $kind='members';$rows=$this->members;
        } elseif (str_starts_with($sql,'INSERT INTO uc091_group_quote_snapshot')) {
            $kind='insert';$rows=[];
        } elseif (str_contains($sql,'FROM uc091_group_quote_snapshot')) {
            $kind='existing';$rows=[];
            if ($this->writes) { $p=$this->writes[0];$rows=[[$p[1],$p[2],$p[3]]]; }
        } else {
            throw new LogicException('Unexpected SQL in offline test');
        }
        if (isset($this->faults[$kind]['rows'])) $rows=$this->faults[$kind]['rows'];
        $stmt=new mysqli_stmt($this,$kind,$rows,$this->faults[$kind]??[]);
        $this->statements[]=$stmt;
        return $stmt;
    }
}
class mysqli_stmt
{
    public int $errno=0;
    public int $affected_rows=0;
    public bool $closed=false;
    public array $arguments=[];
    private array $outputs=[];
    private int $index=0;
    public function __construct(private mysqli $db, private string $kind, private array $rows, private array $faults) {}
    public function bind_param(string $types,mixed &...$args):bool
    { $this->arguments=[$types,$args];return !($this->faults['bind_param_fail']??false); }
    public function execute():bool
    {
        if ($this->faults['execute_fail']??false) return false;
        if ($this->kind==='insert') { $this->db->writes[]=$this->arguments[1];$this->affected_rows=1; }
        return true;
    }
    public function bind_result(mixed &...$outputs):bool
    { foreach($outputs as $i=>&$v) $this->outputs[$i]=&$v;return true; }
    public function fetch():?bool
    {
        $index=$this->index++;
        if (($this->faults['false_at']??null)===$index) {
            $this->errno=$this->faults['errno']??0;return false;
        }
        if (!isset($this->rows[$index])) {
            $this->errno=$this->faults['eof_errno']??0;return null;
        }
        foreach($this->outputs as $i=>&$v) $v=$this->rows[$index][$i]??null;
        return true;
    }
    public function close():bool { $this->closed=true;return true; }
}
final class ConnexioBBDDSTMT {
    public function __construct(private mysqli $db) {}
    public function assertActiveGroupTransaction(mysqli $db): void {
        if ($db !== $this->db || $db->transaction !== 'ACTIVE') {
            throw new RuntimeException('UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
        }
        if (str_replace(' ', '-', $db->isolation) !== 'REPEATABLE-READ') {
            throw new DomainException('UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH');
        }
    }
}
require_once __DIR__.'/../app/inc/Uc118Uc091GroupHandoff.php';
session_id('uc118-stage-'.bin2hex(random_bytes(8)));
if (!session_start()) throw new RuntimeException('Synthetic session failed');
$oldSecret=getenv('UC091_GROUP_QUOTE_HMAC_SECRET');
putenv('UC091_GROUP_QUOTE_HMAC_SECRET='.str_repeat('s',48));
$passed=0;$failures=[];
$check=static function(string $name,callable $fn)use(&$passed,&$failures):void {
    try { $fn();++$passed; } catch(Throwable $e) { $failures[]=$name.': '.$e::class.' '.$e->getMessage(); }
};
$assert=static function(bool $ok):void { if(!$ok)throw new LogicException('Assertion failed'); };
$reject=static function(callable $fn):void {
    try { $fn(); } catch(DomainException|RuntimeException|InvalidArgumentException $expected) { return; }
    throw new LogicException('Expected rejection');
};
$fixture=static function(bool $entry=true,int $getAge=10,int $acceptAge=0):array {
    $_SESSION=[];
    $context=['request_key'=>str_repeat('a',32),'commercial_sha256'=>str_repeat('b',64),
        'course'=>'C01','year'=>2026,'month'=>'B2','price_id'=>33,'member_count'=>3,
        'unit_base'=>'120.00','unit_group'=>'100.00'];
    $quote=Uc091GroupTierQuotePolicy::resolve(33,3,'120.00','2026-01-01',null,
        [['ID_PREU'=>'33','CURS'=>'TOTS','MES'=>'TOTS','NUM_ALUMN_MIN'=>'3','NUM_ALUMN_MAX'=>'5',
        'PREU'=>'100.00','DATAI'=>'2026-01-01','DATAF'=>null]],'2026-10-26 10:00:00',
        ['course'=>'C01','edition'=>'B2','hours'=>'30']);
    $quote['edition']=['course_code'=>'C01','year'=>2026,'month'=>'B2','id_preu'=>33];
    $quote['group_quoted_snapshot_sha256']=$context['commercial_sha256'];
    $db=new mysqli();$now=time();$acceptedAt=$now-$acceptAge;
    $_SERVER['REQUEST_METHOD']='GET';
    $commercialToken=Uc118Uc091GroupHandoff::present($_SESSION,$context,$quote,session_id(),$now-$getAge);
    $academicToken=Uc118GroupPresentedQuoteGate::present($_SESSION,
        Uc118GroupPresentedQuoteGate::fingerprint($context['commercial_sha256'],'grup',$db->academic),
        session_id(),$now-$getAge);
    $_SERVER['REQUEST_METHOD']='POST';
    $handoff=Uc118Uc091GroupHandoff::verifyPost($_SESSION,$context,$quote,$commercialToken,session_id(),$acceptedAt);
    $handoff['uc118_consent']=Uc118GroupPresentedQuoteGate::captureAccepted(
        $_SESSION,$context,$db->academic,'grup',$academicToken,'1',session_id(),$acceptedAt);
    if($entry) Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($handoff,$context,$acceptedAt);
    return [$db,$context,$handoff];
};
$stage=static fn(mysqli $db,array $c,array $h,array $ids=[1,2,3]):string=>
    Uc118Uc091GroupHandoff::stageBeforeCommit($db,$h,101,$c['request_key'],str_repeat('e',64),$ids,new ConnexioBBDDSTMT($db));
$check('real-graph-stages-one-immutable-quote',static function()use($fixture,$stage,$assert):void {
    [$db,$c,$h]=$fixture();$result=$stage($db,$c,$h);
    $json=json_decode($db->writes[0][3],true,512,JSON_THROW_ON_ERROR);
    $assert($result==='STAGED_UNCOMMITTED' && count($db->writes)===1);
    $assert($json['group_quoted_snapshot_sha256']===$c['commercial_sha256']
        && $json['group_payload_sha256']===str_repeat('e',64)
        && $json['inscription_ids']===[1,2,3] && $json['group_total']==='300.00');
    $assert($db->writes[0][4]===hash('sha256',$h['token'])
        && !str_contains($db->writes[0][3],$h['token']));
    $assert(str_ends_with($db->queries[0],' FOR SHARE'));
    foreach($db->statements as $stmt) $assert($stmt->closed);
});
$check('valid-acceptance-not-expired-retroactively-at-entry',static function()use($fixture,$assert):void {
    [$db,$c,$h]=$fixture(false,902,3);
    Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($h,$c,time());
    $assert($db->queries===[]);
});
$check('slow-transaction-preserves-accepted-get',static function()use($fixture,$stage,$assert):void {
    [$db,$c,$h]=$fixture(true,2000,1101);
    $assert($stage($db,$c,$h)==='STAGED_UNCOMMITTED' && count($db->writes)===1);
});
$check('stage-without-verified-entry-has-no-sql',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture(false);
    $reject(static fn()=>$stage($db,$c,$h));$assert($db->queries===[]);
});
foreach([0=>'2026-11-02',1=>'2027-02-01',2=>'40',3=>'2026-10-27'] as $field=>$value) {
    $check('changed-academic-before-stage-'.$field,static function()use($fixture,$stage,$reject,$assert,$field,$value):void {
        [$db,$c,$h]=$fixture();$db->academic[$field]=$value;
        $reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
    });
}
foreach(['academic'=>1,'clock'=>1,'tariff'=>1,'tiers'=>1,'attempt'=>1,'members'=>3,'existing'=>0] as $kind=>$at) {
    $check('partial-read-'.$kind,static function()use($fixture,$stage,$reject,$assert,$kind,$at):void {
        [$db,$c,$h]=$fixture();$db->faults[$kind]=['false_at'=>$at,'errno'=>0];
        $reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
    });
}
$check('changed-tariff-not-silently-repriced',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();$db->price='99.00';$reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
});
$check('changed-member-not-resealed',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();$db->members[2][0]=4;$reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
});
$check('wrong-final-payload-hash',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();$db->payload=str_repeat('f',64);$reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
});
$check('non-RR-rejected',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();$db->isolation='READ COMMITTED';$reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
});
$check('inactive-transaction-rejected',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();$db->transaction='COMMITTED';$reject(static fn()=>$stage($db,$c,$h));$assert($db->writes===[]);
});
foreach([[1,2,'3'],[1,2,3.0],[1,2,0],[1,2,2],[1,2,3,4],[1,2]] as $i=>$ids) {
    $check('invalid-inserted-ids-'.$i,static function()use($fixture,$stage,$reject,$assert,$ids):void {
        [$db,$c,$h]=$fixture();$reject(static fn()=>$stage($db,$c,$h,$ids));$assert($db->queries===[]);
    });
}
$check('cannot-backdate-acceptance',static function()use($fixture,$reject):void {
    [$db,$c,$h]=$fixture(false);$h['verified_at']--;
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($h,$c,time()));
});
$check('hmac-tamper-rejected',static function()use($fixture,$reject):void {
    [$db,$c,$h]=$fixture(false);$h['token'][10]=$h['token'][10]==='a'?'b':'a';
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($h,$c,time()));
});
$check('live-session-revocation-prevents-staging',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();Uc118Uc091GroupHandoff::invalidate($_SESSION);
    $reject(static fn()=>$stage($db,$c,$h));$assert($db->queries===[]);
});
$check('second-stage-cannot-insert-again',static function()use($fixture,$stage,$reject,$assert):void {
    [$db,$c,$h]=$fixture();$stage($db,$c,$h);$reject(static fn()=>$stage($db,$c,$h));$assert(count($db->writes)===1);
});
$check('active-php-session-required',static function()use($fixture,$reject):void {
    [$db,$c,$h]=$fixture(false);session_write_close();
    $reject(static fn()=>Uc118Uc091GroupHandoff::assertVerifiedBeforeEffects($h,$c,time()));
    if(!session_start()) throw new RuntimeException('Session restart failed');
});
if($oldSecret===false) putenv('UC091_GROUP_QUOTE_HMAC_SECRET');
else putenv('UC091_GROUP_QUOTE_HMAC_SECRET='.$oldSecret);
session_destroy();
echo 'UC118/091 accepted stage REAL graph: '.$passed.' PASS / '.count($failures).' FAIL; fake mysqli only'.PHP_EOL;
foreach($failures as $failure) fwrite(STDERR,'FAIL '.$failure.PHP_EOL);
exit($failures?1:0);
