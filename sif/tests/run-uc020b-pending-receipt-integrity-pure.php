<?php

declare(strict_types=1);

// UC087 additions are PREPARED ONLY; native PHP execution remains deferred.

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountPendingReceiptIntegrity;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/SensitiveDiscountPendingReceiptIntegrity.php';

const REQUEST_SHA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

function fixture(string $type = '5'): array
{
    $enrollment = [
        'DNI' => '12345678Z', 'CURS' => 'COURSE_A',
        'ANY' => 2026, 'MES' => 'O1', 'TIPUS_DESC' => $type,
        'IDPAG'=>901,'NOM' => 'Protected Person', 'CORREU' => 'private@example.com',
    ];
    // The independent source of this formula is WEB Uc107EnrollmentMutex.
    $academic = 'uc107:reg:' . substr(hash('sha256', json_encode(
        ['web_dev', '12345678Z', 'COURSE_A', 2026, 'O1'],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    )), 0, 54);
    // This order and encoding match UC020bPendingEnrollmentWriter.
    $quote = hash('sha256', json_encode([
        'academic_lock' => $academic,
        'request_hash' => REQUEST_SHA,
        'course' => 'COURSE_A',
        'year' => 2026,
        'edition' => 'O1',
        'type' => (int)$type,
        'gross' => '100.00',
        'net' => '80.00','idpag'=>901,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    return [$enrollment, [
        'REQUEST_HASH' => REQUEST_SHA,
        'ACADEMIC_KEY' => $academic,
        'QUOTE_FINGERPRINT' => $quote,
    ]];
}

$passed=0; $failed=0;
function check(bool $value, string $label): void
{
    global $passed,$failed;
    if ($value) {++$passed;echo "[PASS] $label\n";}
    else {++$failed;fwrite(STDERR,"[FAIL] $label\n");}
}
function blocks(callable $fn, string $label): void
{
    try {$fn();check(false,$label);}
    catch (SifException $e) {check($e->getCode()===409,$label);}
    catch (Throwable $e) {check(false,$label.' unexpected '.$e::class);}
}
[$e,$r]=fixture();
$verified=SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00');
check($verified['academic_key']===$r['ACADEMIC_KEY'],'academic key matches WEB UC107 exact serialization');
check($verified['quote_fingerprint']===$r['QUOTE_FINGERPRINT'],'quote fingerprint matches WEB canonical JSON');
check(count($verified)===2,'only two opaque hashes returned');
check(!str_contains(json_encode($verified),'private@example.com'),'no personal email exposed');
check(!str_contains(json_encode($verified),'Protected Person'),'no beneficiary name exposed');
check($verified===SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'replay fingerprint deterministic');
foreach(['5','6','7','8'] as $category){
    [$subject,$receipt]=fixture($category);
    check(SensitiveDiscountPendingReceiptIntegrity::assertMatches(
        REQUEST_SHA,$subject,$receipt,'100.00','80.00')['quote_fingerprint']===$receipt['QUOTE_FINGERPRINT'],
        'category '.$category.' retains exact byte-compatible quote');
}
[$e,$r]=fixture();$e['FRACCIONAT']=1;
$r['QUOTE_FINGERPRINT']=hash('sha256',json_encode([
    'academic_lock'=>$r['ACADEMIC_KEY'],'request_hash'=>REQUEST_SHA,
    'course'=>'COURSE_A','year'=>2026,'edition'=>'O1','type'=>5,
    'gross'=>'100.00','net'=>'80.00','idpag'=>901,'fractionated'=>1
],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
check(SensitiveDiscountPendingReceiptIntegrity::assertMatches(
    REQUEST_SHA,$e,$r,'100.00','80.00')['quote_fingerprint']===$r['QUOTE_FINGERPRINT'],
    'fractional preference is signed without authorizing payment');
$e['FRACCIONAT']=0;
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(
    REQUEST_SHA,$e,$r,'100.00','80.00'),'cannot change installment receipt to single payment');
$e['FRACCIONAT']=2;
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(
    REQUEST_SHA,$e,$r,'100.00','80.00'),'invalid persisted installment state rejected');
[$e,$r]=fixture();$r['ACADEMIC_KEY']='uc107:reg:'.str_repeat('f',54);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'altered academic key rejected');
[$e,$r]=fixture();$r['QUOTE_FINGERPRINT']=str_repeat('b',64);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'well-formed but altered quote hash rejected');
[$e,$r]=fixture();$r['REQUEST_HASH']=str_repeat('b',64);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'foreign request hash rejected');
foreach([
    ['DNI','87654321Z'],['CURS','COURSE_B'],['ANY',2027],['MES','O2'],
    ['TIPUS_DESC','8'],['DNI','12345678z'],['DNI','12345678Ž'],
    ['CURS','course_a'],['MES','O123'],['ANY',2026.5],['TIPUS_DESC',4],
] as [$key,$value]){
    [$e,$r]=fixture();$e[$key]=$value;
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),
        'invalid or changed enrollment '.$key.' rejected');
}
foreach([['99.99','80.00'],['100.00','79.99'],['100.000','80.00'],
    ['100.00',80.0],['100.00','0.00'],['100.00','-1.00']] as [$gross,$net]){
    [$e,$r]=fixture();
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,(string)$gross,(string)$net),
        'drifting or invalid money rejected: '.$gross.'/'.$net);
}
[$e,$r]=fixture();unset($r['QUOTE_FINGERPRINT']);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'missing quote checksum rejected');
[$e,$r]=fixture();unset($e['DNI']);
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),'missing identity rejected');
[$e,$r]=fixture();
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches('bad',$e,$r,'100.00','80.00'),'malformed request hash rejected');

function typedFixture(string $number, string $type = 'PASSAPORT', string $country = 'FR'): array
{
    [$enrollment,$receipt]=fixture();
    $enrollment['DNI']=$number;
    $enrollment['TIPUS_DOCUMENT']=$type;
    $enrollment['PAIS_EMISSOR_DOCUMENT']=$country;
    $academic='uc107:reg:'.substr(hash('sha256',json_encode(
        ['web_dev',$number,'COURSE_A',2026,'O1'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),0,54);
    $receipt['ACADEMIC_KEY']=$academic;
    $receipt['QUOTE_FINGERPRINT']=hash('sha256',json_encode([
        'academic_lock'=>$academic,'request_hash'=>REQUEST_SHA,'course'=>'COURSE_A',
        'year'=>2026,'edition'=>'O1','type'=>5,'gross'=>'100.00','net'=>'80.00','idpag'=>901,
        'academic_document'=>['number'=>$number,'type'=>$type,'country'=>$country],
    ],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    return [$enrollment,$receipt];
}
foreach (['DNI','NIE','PASSAPORT','DOC_ID_ESTRANGER','ALTRE_ACREDITATIU'] as $type) {
    $number=$type==='DNI'?'12345678Z':($type==='NIE'?'X1234567L':'AB /- C123');
    [$e,$r]=typedFixture($number,$type,in_array($type,['DNI','NIE'],true)?'ES':'FR');
    $verified=SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00');
    check($verified['quote_fingerprint']===$r['QUOTE_FINGERPRINT']&&count($verified)===2,
        'typed '.$type.' preserves exact commitment and opaque output');
}
foreach (['AB1',str_repeat('A',30)] as $number) {
    [$e,$r]=typedFixture($number);
    check(SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00')['quote_fingerprint']===$r['QUOTE_FINGERPRINT'],
        'typed foreign number boundary '.strlen($number).' verified');
}
foreach (['DNI'=>'AB2','TIPUS_DOCUMENT'=>'DOC_ID_ESTRANGER','PAIS_EMISSOR_DOCUMENT'=>'DE'] as $key=>$value) {
    [$e,$r]=typedFixture('AB1');$e[$key]=$value;
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),
        'typed commitment rejects changed '.$key);
}
[$e,$r]=fixture();$e['TIPUS_DOCUMENT']='DNI';$e['PAIS_EMISSOR_DOCUMENT']='ES';
blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),
    'typed row never falls back to old receipt formula');
[$e,$r]=fixture();$e['TIPUS_DOCUMENT']=null;$e['PAIS_EMISSOR_DOCUMENT']=null;
check(SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00')['quote_fingerprint']===$r['QUOTE_FINGERPRINT'],
    'wholly absent persisted declaration retains the original receipt formula');
foreach (['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'] as $field) {
    [$e,$r]=typedFixture('AB1');unset($e[$field]);
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),
        'missing typed field cannot choose legacy '.$field);
}
foreach ([['TIPUS_DOCUMENT'=>null],['PAIS_EMISSOR_DOCUMENT'=>null],
    ['PAIS_EMISSOR_DOCUMENT'=>'fr'],['DNI'=>'ab1'],['DNI'=>str_repeat('A',31)]] as $changes) {
    [$e,$r]=typedFixture('AB1');$e=array_replace($e,$changes);
    blocks(fn()=>SensitiveDiscountPendingReceiptIntegrity::assertMatches(REQUEST_SHA,$e,$r,'100.00','80.00'),
        'partial or noncanonical typed declaration rejected');
}

final class Uc087PendingDocumentSchemaPdo extends PDO
{
    public ?Uc087PendingDocumentSchemaStmt $statement=null;
    public function __construct(public array $columns,public string $failure=''){}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if(!str_starts_with($query,'SELECT COLUMN_NAME FROM information_schema.COLUMNS')){
            throw new LogicException('Only synthetic metadata reads are allowed');
        }
        if($this->failure==='prepare_false')return false;
        return $this->statement=new Uc087PendingDocumentSchemaStmt($this);
    }
}
final class Uc087PendingDocumentSchemaStmt extends PDOStatement
{
    public int $closes=0;
    private bool $fetched=false;
    public function __construct(private Uc087PendingDocumentSchemaPdo $db){}
    public function execute(?array $params=null):bool{return $this->db->failure!=='execute_false';}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {
        $this->fetched=true;
        return $this->db->failure==='fetch_hy000'?array_slice($this->db->columns,0,1):$this->db->columns;
    }
    public function errorCode():?string
    {return $this->db->failure==='fetch_hy000'&&$this->fetched?'HY000':'00000';}
    public function errorInfo():array
    {
        if($this->db->failure==='info_empty')return [];
        return $this->db->failure==='fetch_hy000'&&$this->fetched?['HY000',2013,'Synthetic metadata failure']:['00000',null,null];
    }
    public function closeCursor():bool{++$this->closes;return $this->db->failure!=='close_false';}
}
$readyColumns=[['COLUMN_NAME'=>'TIPUS_DOCUMENT'],['COLUMN_NAME'=>'PAIS_EMISSOR_DOCUMENT']];
foreach([[[],true],[$readyColumns,true],[[['COLUMN_NAME'=>'TIPUS_DOCUMENT']],false],
    [[['COLUMN_NAME'=>'TIPUS_DOCUMENT'],['COLUMN_NAME'=>'TIPUS_DOCUMENT']],false],[[[]],false]] as [$columns,$accepted]){
    $db=new Uc087PendingDocumentSchemaPdo($columns);$actual=null;$error=null;
    try{$actual=SensitiveDiscountPendingReceiptIntegrity::documentColumnSuffix($db);}
    catch(SifException $failure){$error=$failure;}
    check($accepted?($error===null&&$actual===($columns===[]?'':',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT')):
        ($error?->getCode()===503),'optional0/2 physical classification columns are explicit');
    check($db->statement?->closes===1,'metadata cursor closed once');
}
foreach(['prepare_false','execute_false','fetch_hy000','info_empty','close_false'] as $fault){
    $db=new Uc087PendingDocumentSchemaPdo($readyColumns,$fault);$error=null;
    try{SensitiveDiscountPendingReceiptIntegrity::documentColumnSuffix($db);}
    catch(SifException $failure){$error=$failure;}
    check($error?->getCode()===503,'metadata '.$fault.' fails unavailable');
    check($fault==='prepare_false'?$db->statement===null:$db->statement?->closes===1,
        'metadata failure closes any created cursor once');
}
// Regression for WEB->PAY UC116: the standalone fingerprint verifier already
// handles FRACCIONAT=1, but the actual case-registration SELECT must fetch it.
// Otherwise a real 1 from web_dev becomes a default 0 during re-verification.
$bridgeSource=file_get_contents(__DIR__.'/../src/Service/Uc020bEnrollmentEvidenceBridge.php');
check(is_string($bridgeSource)
    && preg_match('/SELECT ID,DNI,CURS,`ANY`,MES,IDPAG,TIPUS_DESC,VALID_DESC,\\s*A_PAGAR,PAGAMENT,FRACCIONAT\\x27/s',
        $bridgeSource)===1,
    'UC116 re-reads FRACCIONAT from committed WEB row before fingerprint check');
check(is_string($bridgeSource)
    && str_contains($bridgeSource,'SensitiveDiscountPendingReceiptIntegrity::assertMatches('),
    'UC116 uses the authoritative existing receipt verifier');

echo "UC020b pending receipt integrity: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
