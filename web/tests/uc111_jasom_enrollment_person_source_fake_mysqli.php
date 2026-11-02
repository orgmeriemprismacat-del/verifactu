<?php

declare(strict_types=1);

/** Real persisted-person reader and real SIF key normalization; no DB/network. */
if (class_exists('mysqli',false)) { fwrite(STDERR,"Requires php -n\n");exit(2); }
final class PersonStmt {
    public int $num_rows;public bool $closed=false;public array $parameters=[];
    private array $targets=[];
    public function __construct(private array $plan) {$this->num_rows=count($plan['rows']??[]);}
    public function bind_param(string $type,&...$args):bool {$this->parameters=[$type,$args];return $this->plan['bind_ok']??true;}
    public function execute():bool {
        if($this->plan['throw']??false)throw new RuntimeException('private document/SQL error');
        return $this->plan['execute_ok']??true;
    }
    public function store_result():bool {return $this->plan['store_ok']??true;}
    public function bind_result(&...$targets):bool {foreach($targets as &$target)$this->targets[]=&$target;return $this->plan['result_ok']??true;}
    public function fetch():?bool {
        if($this->plan['fetch_error']??false)return false;
        if(!isset($this->plan['rows'][0]))return null;
        foreach($this->plan['rows'][0] as $i=>$value)$this->targets[$i]=$value;
        return true;
    }
    public function close():void {$this->closed=true;}
}
if (!class_exists('mysqli',false)) {
class mysqli {
    public array $queries=[];public array $statements=[];
    public function __construct(public array $plan) {}
    public function prepare(string $sql):PersonStmt|false {
        $this->queries[]=$sql;if(($this->plan['prepare_ok']??true)===false)return false;
        return $this->statements[]=new PersonStmt($this->plan);
    }
}
}
require dirname(__DIR__).'/app/inc/Uc111JasomEnrollmentPersonSource.php';
require dirname(__DIR__).'/app/inc/Uc111JasomStageTrustedContext.php';
require dirname(__DIR__,2).'/sif/src/autoload.php';
$pass=0;
function personCheck(bool $ok,string $case):void {global $pass;if(!$ok)throw new RuntimeException('FAIL '.$case);++$pass;}
function personDenied(callable $fn,string $case):void {
    try {$fn();} catch(RuntimeException $error) {
        personCheck($error->getMessage()==='UC111_STAGE_PERSON_SOURCE_UNAVAILABLE'&&$error->getCode()===503,$case);return;
    }
    throw new RuntimeException('Accepted '.$case);
}
function personRow(array $delta=[]):array {
    return array_replace(['id'=>77,'idpag'=>90,'document'=>'12345678Z','course'=>'JASOM',
        'state'=>0,'novice'=>0,'receipt_channel'=>'CURS','receipt_status'=>'COMMITTED','receipt_idpag'=>90,
        'document_type'=>'DNI','document_country'=>'ES'],$delta);
}
$fp=hash('sha256','uc111:stage-intent:v1|77|90');
$base=Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(),77,90,$fp);
personCheck($base['authority']==='PERSISTED_WEB_ENROLLMENT_DOCUMENT','honest persisted-document authority');
personCheck($base['person_ref']==='WEB:INSCRIPCIO:77','trace actual enrollment');
personCheck(!str_contains(json_encode($base),'12345678Z'),'no document in output');
personCheck($base['party_key']==='legacy-dni-sha256:'.hash('sha256','12345678Z'),'existing SIF namespace');
// Compare against the actual SIF participant normalizer, without constructing
// repositories or a PDO connection. This proves parity, not a copied algorithm.
$sif=new ReflectionClass(Prisma\Sif\Service\CoursePaymentCommercialStager::class);
$stager=$sif->newInstanceWithoutConstructor();$method=$sif->getMethod('participantPartyKey');
foreach (['12345678Z',' 12.345.678-z ','00000001R','x1234567l','Y0000000Z','Z7654321H'] as $document) {
    $type=in_array(strtoupper(trim($document))[0],['X','Y','Z'],true)?'NIE':'DNI';
    $person=Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(['document'=>$document,'document_type'=>$type]),77,90,$fp);
    personCheck($person['party_key']===$method->invoke($stager,['DNI'=>$document]),'exact SIF participant key parity');
}
personCheck($base===Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(['document'=>'12.345.678-z']),77,90,$fp),
    'cosmetic changes preserve identity and provenance');
$next=Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(['id'=>78,'idpag'=>91,'receipt_idpag'=>91]),78,91,hash('sha256','uc111:stage-intent:v1|78|91'));
personCheck($next['party_key']===$base['party_key']&&$next['verification_sha256']!==$base['verification_sha256'],
    'same person across enrollments with separately bound provenance');
foreach (['87654321X','X1234567L','01234567L'] as $other) {
    $type=$other[0]==='X'?'NIE':'DNI';
    personCheck(Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(['document'=>$other,'document_type'=>$type]),77,90,$fp)['party_key']!==$base['party_key'],
        'complete document including letters, never USUARI digits');
}
$numeric=personRow(['id'=>'77','idpag'=>'90','receipt_idpag'=>'90','state'=>'0','novice'=>'0']);
personCheck($base===Uc111JasomEnrollmentPersonSource::fromPersistedRow($numeric,77,90,$fp),'MySQL int/string parity');
foreach ([
 ['id'=>78],['id'=>'077'],['idpag'=>91],['idpag'=>90.0],['receipt_idpag'=>91],
 ['course'=>'OTHER'],['novice'=>1],['novice'=>true],['state'=>2],
 ['receipt_channel'=>'PACK'],['receipt_status'=>'STARTED'],['receipt_status'=>null],
 ['document'=>null],['document'=>''],['document'=>'12345678'],['document'=>'X1234567'],
 ['document'=>'B12345678'],['document'=>'PASSPORT-1234'],['document'=>str_repeat('x',65)],
 ['document'=>"12345678Z\n"],['document'=>"12345678\u{200b}Z"],['document'=>"\xff"],
 ['document_type'=>null,'document_country'=>null],['document_type'=>null],['document_country'=>null],
 ['document_type'=>'PASSAPORT'],['document_type'=>'DOC_ID_ESTRANGER'],['document_type'=>'ALTRE_ACREDITATIU'],
 ['document_type'=>'NIE'],['document_country'=>'FR'],['document_country'=>'es'],
 ['document'=>'12345678A'],['document'=>'X1234567A','document_type'=>'NIE'],
 ['USUARI'=>'12345678'],
] as $delta) personDenied(static fn()=>Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow($delta),77,90,$fp),'untrusted persisted source');
personDenied(static fn()=>Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(),77,90,str_repeat('a',64)),'wrong intent');
personDenied(static fn()=>Uc111JasomEnrollmentPersonSource::fromPersistedRow(personRow(),0,90,$fp),'wrong enrollment');
$reader=new Uc111JasomEnrollmentPersonSource();
$dbRow=array_values(personRow());$db=new mysqli(['rows'=>[$dbRow]]);
personCheck($reader->resolve($db,77,90,$fp)===$base,'real SQL reader agrees');
personCheck($db->statements[0]->parameters===['ii',[77,90]],'only bound source IDs');
personCheck($db->statements[0]->closed,'success closes statement');
personCheck(str_contains($db->queries[0],'uc107_enrollment_receipt')&&str_contains($db->queries[0],'INNODB')
    &&str_contains($db->queries[0],'LIMIT 2'),'committed unambiguous InnoDB origin');
personCheck(!str_contains($db->queries[0],'USUARI')&&!str_contains($db->queries[0],'CORREU'),'no account/email identity inference');
personCheck(str_contains($db->queries[0],'i.TIPUS_DOCUMENT')&&str_contains($db->queries[0],'i.PAIS_EMISSOR_DOCUMENT'),
    'classification read from the same persisted row, never inferred');
foreach ([['rows'=>[]],['rows'=>[$dbRow,$dbRow]],['rows'=>[array_values(personRow(['receipt_status'=>'STARTED']))]],
    ['prepare_ok'=>false],['execute_ok'=>false],['store_ok'=>false],['result_ok'=>false],
    ['bind_ok'=>false],['fetch_error'=>true],['throw'=>true]] as $plan) {
    $db=new mysqli($plan);personDenied(static fn()=>$reader->resolve($db,77,90,$fp),'bad database evidence');
    if($db->statements!==[])personCheck($db->statements[0]->closed,'failure closes statement');
}
echo "UC111 persisted DNI/NIE person source: {$pass} PASS / 0 FAIL; no DB, directory or fiscal approval.\n";
