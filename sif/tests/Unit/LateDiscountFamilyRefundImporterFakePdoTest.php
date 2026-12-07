<?php

declare(strict_types=1);
require dirname(__DIR__,2).'/src/autoload.php';
use Prisma\Sif\Service\LateDiscountFamilyData as D;
use Prisma\Sif\Service\LateDiscountFamilyRefundAttestationImporter as Importer;

final class FamilyImportStmt extends PDOStatement
{
    private array $result=[];
    private int $affected=0;
    public function __construct(private FamilyImportDb $db,private string $sql){}
    public function execute(?array $params=null):bool
    {
        $this->result=[];$this->affected=0;$args=$params??[];
        if(str_contains($this->sql,'SELECT CASE_ID,PAYER_PARTY_KEY,AMOUNT_CENTS,STATUS FROM uc090_family_payer_case')){
            $this->result=$this->db->payerRows;
            return true;
        }
        if(str_contains($this->sql,'SELECT CASE_ID,CHOICE_OPTION,CREATED_AT FROM uc090_family_payer_consent')){
            $this->result=$this->db->consentRows;
            return true;
        }
        if(str_contains($this->sql,'SELECT * FROM uc090_family_refund_attestation')){
            $this->result=$this->db->bankRows;
            return true;
        }
        if(str_contains($this->sql,'INSERT INTO uc090_family_refund_attestation')){
            if(!$this->db->active || count($args)!==10)throw new RuntimeException('Invalid bank custody insert');
            $this->db->writes++;
            $this->affected=1;
            $this->db->bankRows=[[
                'EVIDENCE_ID'=>$args[0],'CASE_ID'=>$args[1],
                'SETTLEMENT_REQUEST_ID'=>$args[2],
                'EXTERNAL_REFERENCE'=>$args[3],
                'ENVIRONMENT'=>$args[4],'KEY_ID'=>$args[5],
                'STATUS'=>'CONFIRMED','EVIDENCE_JSON'=>$args[6],
                'EVIDENCE_HASH'=>$args[7],
                'EXTERNAL_SIGNATURE'=>$args[8],'IMPORTED_BY'=>$args[9],
            ]];
            return true;
        }
        throw new RuntimeException('UC090 unexpected importer SQL: '.$this->sql);
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->result;}
    public function rowCount():int{return $this->affected;}
    public function fetchColumn(int $column=0):mixed{return 'sif_dev';}
}
final class FamilyImportDb extends PDO
{
    public bool $active=false;
    public bool $commitOk=true;
    public int $writes=0;
    public array $payerRows=[],$consentRows=[],$bankRows=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool{$this->active=true;return true;}
    public function commit():bool{if(!$this->commitOk)return false;$this->active=false;return true;}
    public function rollBack():bool{$this->active=false;return true;}
    public function getAttribute(int $attr):mixed{return $attr===PDO::ATTR_ERRMODE?PDO::ERRMODE_EXCEPTION:null;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        if($query!=='SELECT DATABASE()')throw new RuntimeException('Bad environment inspection');
        return new FamilyImportStmt($this,$query);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return new FamilyImportStmt($this,$query);
    }
}

$case='UC090.FAMILY.'.str_repeat('a',64);
$request='22222222-2222-4222-8222-222222222222';
$e=[
    'version'=>'UC090-FAMILY-EXTERNAL-REFUND-V1','environment'=>'development',
    'evidence_id'=>'11111111-1111-4111-8111-111111111111','case_id'=>$case,
    'settlement_request_id'=>$request,
    'payer_party_key'=>'verified-receipt-'.str_repeat('b',64),
    'plan_hash'=>str_repeat('c',64),'amount'=>'20.00',
    'movement_date'=>'2026-10-27 10:00:00','external_source'=>'BANK_STATEMENT_VERIFIED',
    'external_reference'=>'BANK-REF-20261027-A','bank_name'=>'BANK_QA',
    'payer_account_proof_sha256'=>str_repeat('d',64),
    'bank_receipt_sha256'=>str_repeat('e',64),
    'verified_by'=>'independent-bank-qa','verified_at'=>'2026-10-27 11:00:00',
];
$keypair=sodium_crypto_sign_keypair();$priv=sodium_crypto_sign_secretkey($keypair);
$config=['environment'=>'development','key_id'=>'bank-provider-qa',
  'public_key_hex'=>bin2hex(sodium_crypto_sign_publickey($keypair)),
  'approved_verifiers'=>['independent-bank-qa']];
$sign=static fn(array $v):string=>bin2hex(sodium_crypto_sign_detached(
    "UC090\0FAMILY_EXTERNAL_REFUND\0".D::json($v),$priv));
$db=new FamilyImportDb();
$db->payerRows=[['CASE_ID'=>$case,'PAYER_PARTY_KEY'=>$e['payer_party_key'],
    'AMOUNT_CENTS'=>'2000','STATUS'=>'CHOICE_RECORDED_PENDING_SETTLEMENT']];
$db->consentRows=[['CASE_ID'=>$case,'CHOICE_OPTION'=>'REFUND',
    'CREATED_AT'=>'2026-10-27 09:00:00']];
putenv('SIF_ENV=development');
putenv('SIF_UC090_FAMILY_REFUND_COLLECTOR_DEV_ENABLED=1');
putenv('SIF_UC090_FAMILY_REFUND_IMPORT_DEV_ENABLED=0');
$service=new Importer();$n=0;
$ok=static function(bool $yes,string $why)use(&$n):void{if(!$yes)throw new RuntimeException('UC090 importer '.$why);++$n;};
$deny=static function(Closure $act,string $why)use($ok):void{
    try{$act();}catch(DomainException|LogicException|RuntimeException|InvalidArgumentException){$ok(true,$why);return;}
    throw new RuntimeException('UC090 expected importer rejection '.$why);
};
$ack=$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa');
$ok($ack['status']==='CONFIRMED','first bank proof custody');
$ok($ack['reused']===false,'first import not replay');
$ok($ack['payment_registered']===false,'custody never creates refund');
$ok($db->writes===1 && !$db->active,'one committed insert');
$ok($db->bankRows[0]['CASE_ID']===$case,'verified case bound');
$ack=$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa');
$ok($ack['reused']===true,'identical source replay');
$ok($db->writes===1,'no second bank custody on replay');
$other=$e;$other['evidence_id']='33333333-3333-4333-8333-333333333333';
$deny(fn()=>$service->importFromVerifiedCollector($db,$other,$sign($other),$config,'external-bank-qa'),'changed signed evidence under same case');
$other=$e;$other['payer_party_key']='verified-receipt-'.str_repeat('f',64);
$deny(fn()=>$service->importFromVerifiedCollector($db,$other,$sign($other),$config,'external-bank-qa'),'unverified foreign payer');
$other=$e;$other['amount']='20.01';
$deny(fn()=>$service->importFromVerifiedCollector($db,$other,$sign($other),$config,'external-bank-qa'),'different amount rejected');
$wrong=$db->consentRows;$db->consentRows[0]['CHOICE_OPTION']='CREDIT_BALANCE';
$deny(fn()=>$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa'),'customer has not chosen REFUND');
$db->consentRows=$wrong;
$db->consentRows[0]['CREATED_AT']='2026-10-27 12:00:00';
$deny(fn()=>$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa'),'bank move predates consent');
$db->consentRows=$wrong;
$db->active=true;
$deny(fn()=>$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa'),'caller transaction not allowed');
$db->active=false;
$deny(fn()=>$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'short'),'unapproved collector actor shape');
putenv('SIF_UC090_FAMILY_REFUND_COLLECTOR_DEV_ENABLED=0');
$deny(fn()=>$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa'),'flag OFF denies new import');
putenv('SIF_UC090_FAMILY_REFUND_COLLECTOR_DEV_ENABLED=1');
$deny(fn()=>$service->import($db,$e,$sign($e),$config,'external-bank-qa'),'independent CLI gate required');
putenv('SIF_ENV=production');
$deny(fn()=>$service->importFromVerifiedCollector($db,$e,$sign($e),$config,'external-bank-qa'),'production gate independent');
putenv('SIF_ENV=development');
$ok($db->writes===1,'invalid attempts did not create bank transfers');
echo "$n PASS / 0 FAIL\n";
