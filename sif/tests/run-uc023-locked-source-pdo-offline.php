<?php

declare(strict_types=1);

// Mocked PDO schema/locking/attestation contract; no real SIF connection.
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionLockedEvidenceReader;
use Prisma\Sif\Service\ManualFirstFractionSignedEvidenceSource;

const EV_KEY_ID='source-fixture-v1';
const EV_KEY_HEX='0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
const EV_REF='BANK-RECEIPT-100';
const EV_OPERATION='11111111-1111-4111-8111-111111111111';
function evSourceRow(): array {
    $row=[
        'version'=>'UC023-MANUAL-RECEIPT-v1','key_id'=>EV_KEY_ID,'environment'=>'test',
        'status'=>'CONFIRMED','provenance'=>'BANK_RECONCILIATION',
        'uuid_operation'=>EV_OPERATION,'inscription_id'=>10,'idpag'=>15,
        'reference'=>EV_REF,'method'=>'TRANSFERENCIA','source_channel'=>'INTRANET',
        'amount'=>'40.00','movement_date'=>'2026-10-19','bank'=>'BANC',
        'evidence_id'=>'22222222-2222-4222-8222-222222222222',
        'evidence_sha256'=>hash('sha256','synthetic evidence bytes'),
        'verified_by'=>'authorized independent signer','verified_at'=>'2026-10-20 05:01:02',
    ];
    $row['mac']=hash_hmac('sha256',ManualFirstFractionSignedEvidenceSource::canonicalMessage($row),hex2bin(EV_KEY_HEX));
    return $row;
}
function evDbRow(array $row): array {
    return [
        'VERSION'=>$row['version'],'KEY_ID'=>$row['key_id'],'ENVIRONMENT'=>$row['environment'],
        'STATUS'=>$row['status'],'PROVENANCE'=>$row['provenance'],
        'UUID_OPERATION'=>$row['uuid_operation'],'ID_INSC'=>(string)$row['inscription_id'],
        'IDPAG'=>(string)$row['idpag'],'RECEIPT_REFERENCE'=>$row['reference'],
        'METHOD'=>$row['method'],'SOURCE_CHANNEL'=>$row['source_channel'],
        'AMOUNT'=>$row['amount'],'MOVEMENT_DATE'=>$row['movement_date'],
        'BANK_NAME'=>$row['bank'],'EVIDENCE_ID'=>$row['evidence_id'],
        'EVIDENCE_SHA256'=>$row['evidence_sha256'],'VERIFIED_BY'=>$row['verified_by'],
        'VERIFIED_AT'=>$row['verified_at'],'ATTESTATION_MAC'=>$row['mac'],
    ];
}
final class EvPdo extends PDO {
    public int $readCount=0;
    public function __construct(public array $rows=[], public bool $active=true,public bool $throwSql=false){}
    public function inTransaction(): bool{return $this->active;}
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if($this->throwSql)throw new PDOException('do not disclose private SQL');
        if(!str_contains($query,'FROM manual_first_fraction_attested_receipt')
            || !str_contains($query,'LIMIT 2 FOR UPDATE')) throw new RuntimeException('Source query not locked/bounded');
        ++$this->readCount;
        return new EvStatement($this);
    }
}
final class EvStatement extends PDOStatement {
    private string $reference='';
    public function __construct(private EvPdo $db){}
    public function execute(?array $params=null):bool {
        if(!is_array($params)||count($params)!==1||!is_string($params[0]))
            throw new RuntimeException('Source query lacks one exact reference');
        $this->reference=$params[0];
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        return array_values(array_filter($this->db->rows,
            fn(array $r):bool=>($r['RECEIPT_REFERENCE']??null)===$this->reference));
    }
}
function evReader(EvPdo $pdo,int $id=10,string $reference=EV_REF):array {
    $locked=(new ManualFirstFractionLockedEvidenceReader())->asLoader();
    $verified=(new ManualFirstFractionSignedEvidenceSource($locked,EV_KEY_ID,EV_KEY_HEX,EV_OPERATION,'test'))->asLoader();
    return $verified($pdo,$id,$reference);
}
function evReject(callable $call,int $expected=409):void {
    try{$call();}catch(SifException $error){if($error->getCode()===$expected)return;throw $error;}
    throw new RuntimeException('Unsafe evidence accepted');
}
$pass=$fail=0;
function evCheck(string $name,callable $fn):void{global $pass,$fail;try{$fn();echo "PASS $name\n";++$pass;}catch(Throwable $e){fwrite(STDERR,"FAIL $name {$e->getMessage()}\n");++$fail;}}
evCheck('one attested receipt under SELECT FOR UPDATE',static function():void {
    $pdo=new EvPdo([evDbRow(evSourceRow())]);$result=evReader($pdo);
    if($result['evidence_id']!=='22222222-2222-4222-8222-222222222222'||$pdo->readCount!==1)throw new RuntimeException('Missing validated source');
});
evCheck('query requires active transaction before SQL',static function():void {$pdo=new EvPdo([evDbRow(evSourceRow())],false);evReject(static fn()=>evReader($pdo));if($pdo->readCount!==0)throw new RuntimeException('Executed query outside transaction');});
evCheck('empty source fails closed',static fn()=>evReject(static fn()=>evReader(new EvPdo([]))));
evCheck('duplicate source fails closed',static fn()=>evReject(static fn()=>evReader(new EvPdo([evDbRow(evSourceRow()),evDbRow(evSourceRow())]))));
evCheck('other enrollment fails',static fn()=>evReject(static fn()=>evReader(new EvPdo([evDbRow(evSourceRow())]),11)));
evCheck('other bank reference fails',static fn()=>evReject(static fn()=>evReader(new EvPdo([evDbRow(evSourceRow())]),10,'OTHER')));
evCheck('source reference from another row fails',static function():void{$r=evDbRow(evSourceRow());$r['RECEIPT_REFERENCE']='OTHER';evReject(static fn()=>evReader(new EvPdo([$r])));});
evCheck('source inscription from another row fails',static function():void{$r=evDbRow(evSourceRow());$r['ID_INSC']='11';evReject(static fn()=>evReader(new EvPdo([$r])));});
evCheck('SQL or absent table does not leak details',static fn()=>evReject(static fn()=>evReader(new EvPdo([],true,true)),503));
evCheck('attestation amount tampering after signing fails',static function():void{$r=evDbRow(evSourceRow());$r['AMOUNT']='41.00';evReject(static fn()=>evReader(new EvPdo([$r])));});
evCheck('foreign signed operation fails commercial binding',static function():void{$r=evSourceRow();$r['uuid_operation']='33333333-3333-4333-8333-333333333333';$r['mac']=hash_hmac('sha256',ManualFirstFractionSignedEvidenceSource::canonicalMessage($r),hex2bin(EV_KEY_HEX));evReject(static fn()=>evReader(new EvPdo([evDbRow($r)])));});
evCheck('noncanonical bank reference cannot be reconciled',static fn()=>evReject(static fn()=>evReader(new EvPdo([evDbRow(evSourceRow())]),10,"BAD\nREFERENCE")));
printf("UC023 locked attestation reader PDO: %d PASS / %d FAIL\n",$pass,$fail);
exit($fail===0&&$pass===12?0:1);
