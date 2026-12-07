<?php

declare(strict_types=1);

/** UC-116 read-only review/retention regressions; NO MySQL, HTTP, or deletion. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceReviewGate;
use Prisma\Sif\Service\DiscountEvidenceRetentionGate;

final class UC116Rows extends PDO
{
    public array $validation;
    public array $evidence;
    public array $queries=[];
    public bool $tx=false;
    public function __construct(array $v,array $e) {$this->validation=$v;$this->evidence=$e;}
    public function inTransaction(): bool {return $this->tx;}
    public function beginTransaction(): bool {$this->tx=true;return true;}
    public function commit(): bool {$this->tx=false;return true;}
    public function rollBack(): bool {$this->tx=false;return true;}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if (preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i',$query)) throw new RuntimeException('SQL write found');
        $this->queries[]=$query;
        return new UC116Stmt($this,$query);
    }
}
final class UC116Stmt extends PDOStatement
{
    private array $params=[];
    public function __construct(private UC116Rows $db,private string $query) {}
    public function execute(?array $params=null): bool {$this->params=$params??[];return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed
    {return str_contains($this->query,'FROM discount_validation') && $this->params[0]===$this->db->validation['UUID_VALIDATION'] ? $this->db->validation : false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {return str_contains($this->query,'FROM discount_evidence') ? $this->db->evidence : [];}
}
function v116():array {return ['UUID_VALIDATION'=>'12345678-1234-4234-8234-123456789abc','UUID_OPERATION'=>'op-1','SUBJECT_PARTY_KEY'=>'person-1','DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING'];}
function e116():array {return ['UUID_EVIDENCE'=>'12345678-1234-4234-8234-123456789abd','UUID_VALIDATION'=>v116()['UUID_VALIDATION'],'EVIDENCE_TYPE'=>'SOCIAL_DISCOUNT_PROOF','STORAGE_REF'=>'discount-evidence/12345678-1234-4234-8234-123456789abd.bin','CONTENT_HASH'=>str_repeat('a',64),'MIME_TYPE'=>'application/pdf','SIZE_BYTES'=>128,'ACCESS_CLASSIFICATION'=>'RESTRICTED','PURPOSE_CODE'=>'DISCOUNT_VALIDATION','RETENTION_POLICY_CODE'=>'THREE_MONTHS_AFTER_MANUAL_RESOLUTION','STORAGE_STATUS'=>'READY','STORED_AT'=>'2026-01-10 10:00:00','DELETE_AFTER'=>null,'DELETED_AT'=>null,'DELETION_PROOF_HASH'=>null];}
function g116(?Closure $scope=null,?Closure $verify=null,?array $grants=null):DiscountEvidenceReviewGate
{
    $scope??=static fn($actor,$validation,$operation,$subject,$action):bool=>$actor==='sec-1'&&$operation==='op-1'&&$subject==='person-1';
    $verify??=static fn($ref,$hash,$size):array=>['storage_ref'=>$ref,'content_hash'=>$hash,'size_bytes'=>$size,'mime_type'=>'application/pdf'];
    $grants??=[DiscountEvidenceReviewGate::READ=>['SECRETARIA_VIEW'],DiscountEvidenceReviewGate::DECIDE=>['SECRETARIA_DECIDE']];
    return new DiscountEvidenceReviewGate($grants,['5','6','7','8'],'THREE_MONTHS_AFTER_MANUAL_RESOLUTION',$scope,$verify);
}
function check116(Closure $run,?int $expect=null):void
{
    try {$result=$run();if($expect!==null)throw new RuntimeException('Expected error '.$expect);if(!is_array($result))throw new RuntimeException('Expected safe result');}
    catch(SifException $e) {if($e->getCode()!==$expect)throw new RuntimeException('Wrong HTTP error '.$e->getCode());}
}
$pass=0;$fail=0;
function case116(string $name,Closure $run):void
{
    global $pass,$fail;
    try {$run();$pass++;echo 'PASS '.$name."\n";}
    catch(Throwable $e) {$fail++;fwrite(STDERR,'FAIL '.$name.': '.$e->getMessage()."\n");}
}
$review=function(array $v=[],array $proof=[],?int $error=null,?Closure $scope=null,?Closure $verify=null,?array $roles=null,bool $tx=false):void {
    $db=new UC116Rows(array_replace(v116(),$v),$proof===[]?[e116()]:$proof);
    $gate=g116($scope,$verify);
    if($tx)$db->beginTransaction();
    $run=static fn()=>$tx ? $gate->assertDecidable($db,'sec-1',$roles??['SECRETARIA_DECIDE'],v116()['UUID_VALIDATION'],'op-1','person-1') : $gate->preview($db,'sec-1',$roles??['SECRETARIA_VIEW'],v116()['UUID_VALIDATION'],'op-1','person-1');
    check116($run,$error);
    foreach($db->queries as $sql) {
        if($tx!==str_contains($sql,'FOR UPDATE'))throw new RuntimeException('Transaction/read lock mismatch');
    }
};
case116('valid read-only preview and binding',static function()use($review):void{$review();});
case116('valid decision preflight inside transaction',static function()use($review):void{$review(tx:true);});
case116('decision outside transaction rejected',static function():void {
    $db=new UC116Rows(v116(),[e116()]);
    check116(static fn()=>g116()->assertDecidable($db,'sec-1',['SECRETARIA_DECIDE'],v116()['UUID_VALIDATION'],'op-1','person-1'),409);
});
case116('missing grants deny by default',static function():void {
    $db=new UC116Rows(v116(),[e116()]);
    check116(static fn()=>g116(grants:[])->preview($db,'sec-1',['SECRETARIA_VIEW'],v116()['UUID_VALIDATION'],'op-1','person-1'),403);
    if($db->queries!==[])throw new RuntimeException('Unauthorized DB read');
});
case116('case scope denial before SQL',static function()use($review):void{$review(error:403,scope:static fn()=>false);});
case116('no ability to decide with view role',static function()use($review):void{$review(error:403,roles:['SECRETARIA_VIEW'],tx:true);});
case116('other role cannot access bytes',static function()use($review):void{$review(error:403,roles:['FACTURACIO']);});
case116('wrong commercial operation blocked',static function()use($review):void{$review(v:['UUID_OPERATION'=>'other'],error:409);});
case116('wrong enrolled subject blocked',static function()use($review):void{$review(v:['SUBJECT_PARTY_KEY'=>'other'],error:409);});
case116('resolved case not pending',static function()use($review):void{$review(v:['STATUS'=>'DENIED'],error:409);});
case116('USOC not documentary proof',static function()use($review):void{$review(v:['DISCOUNT_TYPE'=>'USOC'],error:409);});
case116('two active versions ambiguous',static function()use($review):void{$review(proof:[e116(),e116()],error:409);});
foreach(['PREPARED','FAILED','LEGACY_UNVERIFIED','DELETED'] as $status) {
    case116($status.' not reviewable',static function()use($review,$status):void{$review(proof:[array_replace(e116(),['STORAGE_STATUS'=>$status])],error:409);});
}
case116('nonrestricted evidence denied',static function()use($review):void{$review(proof:[array_replace(e116(),['ACCESS_CLASSIFICATION'=>'PUBLIC'])],error:409);});
case116('public path cannot be used',static function()use($review):void{$review(proof:[array_replace(e116(),['STORAGE_REF'=>'/var/www/carnets/id.pdf'])],error:409);});
case116('evidence hash tamper fails',static function()use($review):void{$review(error:409,verify:static fn($ref,$hash,$size)=>['content_hash'=>'bad','size_bytes'=>$size,'mime_type'=>'application/pdf']);});
case116('missing bytes 503',static function()use($review):void{$review(error:503,verify:static fn()=>throw SifException::unavailable('missing'));});
case116('read returns no path or bytes',static function():void {
    $db=new UC116Rows(v116(),[e116()]);
    $result=g116()->preview($db,'sec-1',['SECRETARIA_VIEW'],v116()['UUID_VALIDATION'],'op-1','person-1');
    if(isset($result['storage_ref'])||isset($result['bytes'])||count($db->queries)!==2)throw new RuntimeException('private data leaked');
});
$rGate=new DiscountEvidenceRetentionGate('THREE_MONTHS_AFTER_MANUAL_RESOLUTION',['APPROVED','DENIED']);
$v=array_replace(v116(),['STATUS'=>'APPROVED','VALIDATED_BY'=>'sec-1','VALIDATED_AT'=>'2026-01-15 12:00:00']);
$e=array_replace(e116(),['DELETE_AFTER'=>'2026-04-15 12:00:00']);
$due=new DateTimeImmutable('2026-04-15T12:00:00+00:00');
$now=new DateTimeImmutable('2026-04-16T12:00:00+00:00');
$retain=function(array $vDiff=[],array $eDiff=[],?int $error=null,bool $hold=false,?DateTimeImmutable $when=null,?DateTimeImmutable $dueAt=null)use($rGate,$v,$e,$due,$now):void{
    check116(static fn()=>$rGate->assertEligible(array_replace($v,$vDiff),array_replace($e,$eDiff),$dueAt??$due,$when??$now,$hold),$error);
};
case116('authorized due date is candidate only, no removal',static function()use($retain):void{$retain();});
case116('retention deadline is mandatory even with a historical hold',static function()use($retain):void{$retain(hold:true);});
case116('unreviewed pending cannot purge',static function()use($retain):void{$retain(vDiff:['STATUS'=>'PENDING'],error:409);});
case116('no reviewer cannot purge',static function()use($retain):void{$retain(vDiff:['VALIDATED_BY'=>null],error:409);});
case116('premature deletion blocked',static function()use($retain,$due):void{$retain(error:409,when:$due->modify('-1 second'));});
case116('wrong due date blocked',static function()use($retain):void{$retain(eDiff:['DELETE_AFTER'=>'2026-04-14 12:00:00'],error:409);});
case116('one month insufficient even if due agrees',static function()use($retain):void{$retain(eDiff:['DELETE_AFTER'=>'2026-02-15 12:00:00'],error:409,dueAt:new DateTimeImmutable('2026-02-15T12:00:00+00:00'));});
case116('overflow into fourth month is rejected',static function()use($retain):void{$retain(vDiff:['VALIDATED_AT'=>'2026-01-31 12:00:00'],eDiff:['DELETE_AFTER'=>'2026-05-03 12:00:00'],error:409,dueAt:new DateTimeImmutable('2026-05-03T12:00:00+00:00'));});
case116('January month end clamps to April 30 at the same UTC time',static function()use($retain):void{$retain(vDiff:['VALIDATED_AT'=>'2026-01-31 12:00:00'],eDiff:['DELETE_AFTER'=>'2026-04-30 12:00:00'],when:new DateTimeImmutable('2026-04-30T12:00:00Z'),dueAt:new DateTimeImmutable('2026-04-30T12:00:00Z'));});
case116('month-end deadline still rejects one second early',static function()use($retain):void{$retain(vDiff:['VALIDATED_AT'=>'2026-01-31 12:00:00'],eDiff:['DELETE_AFTER'=>'2026-04-30 12:00:00'],error:409,when:new DateTimeImmutable('2026-04-30T11:59:59Z'),dueAt:new DateTimeImmutable('2026-04-30T12:00:00Z'));});
case116('calendar clamping handles leap year and year boundary',static function():void{foreach(['2027-11-30 23:15:42'=>'2028-02-29 23:15:42','2026-11-30 23:15:42'=>'2027-02-28 23:15:42','2026-10-31 23:15:42'=>'2027-01-31 23:15:42'] as $from=>$to){if(DiscountEvidenceRetentionGate::dueAfterManualResolution(new DateTimeImmutable($from,new DateTimeZone('UTC')))->format('Y-m-d H:i:s')!==$to)throw new RuntimeException('wrong three-month calendar deadline');}});
case116('invalid calendar date rejected',static function()use($retain):void{$retain(eDiff:['DELETE_AFTER'=>'2026-02-30 12:00:00'],error:409);});
case116('already deleted cannot delete again',static function()use($retain):void{$retain(eDiff:['DELETED_AT'=>'2026-04-16 12:00:00'],error:409);});
case116('wrong policy does not allow purge',static function()use($retain):void{$retain(eDiff:['RETENTION_POLICY_CODE'=>'OTHER'],error:409);});
case116('failed storage cannot purge',static function()use($retain):void{$retain(eDiff:['STORAGE_STATUS'=>'FAILED'],error:409);});
case116('other validation cannot purge',static function()use($retain):void{$retain(eDiff:['UUID_VALIDATION'=>'other'],error:409);});
printf("UC-116 synthetic review + retention: %d PASS / %d FAIL (no MySQL/HTTP/deletion)\n",$pass,$fail);
exit($fail>0?1:0);
