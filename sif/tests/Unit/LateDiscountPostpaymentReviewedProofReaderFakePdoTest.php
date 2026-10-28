<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentReviewedProofReader.php';

use Prisma\Sif\Service\LateDiscountPostpaymentReviewedProofReader;

final class Uc090ReviewedProofDb extends PDO {
    public bool $active=true;
    public array $rows=[];
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        if(!str_contains($sql,'FROM uc090_postpayment_reviewed_proof'))throw new RuntimeException('Unexpected SQL');
        return new Uc090ReviewedProofStmt($this);
    }
}
final class Uc090ReviewedProofStmt extends PDOStatement {
    public function __construct(private Uc090ReviewedProofDb $db){}
    public function execute(?array $args=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->db->rows;}
}
$pass=0;
$ok=static function(bool $yes,string $message)use(&$pass):void{
    if(!$yes)throw new RuntimeException('UC090 private source FAIL '.$message);
    ++$pass;
};
$reject=static function(callable $call,string $message)use($ok):void{
    try{$call();}catch(DomainException|LogicException|RuntimeException $error){$ok(true,$message);return;}
    throw new RuntimeException('Expected private review denial '.$message);
};
$base=sys_get_temp_dir().'/uc090-private-review-'.bin2hex(random_bytes(5));
$root=$base.'/private';$public=$base.'/public';
mkdir($base,0700);mkdir($root,0700);mkdir($public,0700);
mkdir($root.'/discount-evidence',0700);
$uuid='11111111-1111-4111-8111-111111111111';
$ref='discount-evidence/'.$uuid.'.bin';
// A tiny, synthetically generated PNG, not a real personal document.
$bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL/nwAAAABJRU5ErkJggg==',true);
$file=$root.'/'.$ref;
file_put_contents($file,$bytes);chmod($file,0600);
$hash=hash('sha256',$bytes);$size=strlen($bytes);
$verifyPrivate=static function(string $relative,string $digest,int $length) use ($root):array {
    $path=$root.'/'.$relative;
    if(!is_file($path)||is_link($path))throw new RuntimeException('Private object missing');
    $bytes=file_get_contents($path);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if(strlen($bytes)!==$length || !hash_equals($digest,hash('sha256',$bytes)) || $mime!=='image/png'){
        throw new RuntimeException('Private object inconsistent');
    }
    return ['storage_ref'=>$relative,'content_hash'=>$digest,'size_bytes'=>$length,'mime_type'=>$mime];
};
$intake=[
 'request_id'=>'44444444-4444-4444-8444-444444444444',
 'id_insc'=>42,'requested_discount_type'=>5,
 'source_fingerprint'=>str_repeat('a',64),'status'=>'PENDING_COMMERCIAL_REVIEW',
 'snapshot'=>['charge_at'=>'2026-10-26 12:00:00'],
];
$rule=['origin'=>'AUTHORIZED_RULE_REGISTRY','rule_ref'=>'DOC-RULE-5','rule_version'=>'v1'];
$quote=['origin'=>'LOCKED_PRICING_AUTHORITY','id_insc'=>42,
 'intake_source_hash'=>str_repeat('a',64),'original_quote_hash'=>str_repeat('b',64),
 'approved_price_fingerprint'=>str_repeat('c',64)];
$actor='secretaria-A';
$source=[
 'request_id'=>$intake['request_id'],'id_insc'=>42,'discount_type'=>5,
 'rule_ref'=>'DOC-RULE-5','rule_version'=>'v1',
 'original_quote_hash'=>$quote['original_quote_hash'],
 'approved_price_hash'=>$quote['approved_price_fingerprint'],
 'reviewer_id'=>$actor,'reviewed_at'=>'2026-10-26 13:00:00',
 'reason_code'=>'PROVA_DOCUMENTAL','evidence_ref'=>$ref,'evidence_hash'=>$hash,
 'evidence_size_bytes'=>$size,'evidence_mime'=>'image/png',
 'eligibility_confirmed'=>true,'retroactivity_confirmed'=>true,'subject_confirmed'=>true,
 'status'=>'APPROVED',
];
$record=[
 'REQUEST_ID'=>$source['request_id'],'ID_INSC'=>'42','DISCOUNT_TYPE'=>'5',
 'RULE_REF'=>'DOC-RULE-5','RULE_VERSION'=>'v1',
 'ORIGINAL_QUOTE_HASH'=>$quote['original_quote_hash'],
 'APPROVED_PRICE_HASH'=>$quote['approved_price_fingerprint'],
 'REVIEWER_ID'=>$actor,'REVIEWED_AT'=>$source['reviewed_at'],
 'REASON_CODE'=>$source['reason_code'],'EVIDENCE_REF'=>$ref,
 'EVIDENCE_HASH'=>$hash,'EVIDENCE_SIZE_BYTES'=>(string)$size,
 'EVIDENCE_MIME'=>'image/png','ELIGIBILITY_CONFIRMED'=>'1',
 'RETROACTIVITY_CONFIRMED'=>'1','SUBJECT_CONFIRMED'=>'1',
 'STATUS'=>'APPROVED','SNAPSHOT_HASH'=>LateDiscountPostpaymentReviewedProofReader::digest($source),
];
$db=new Uc090ReviewedProofDb();$db->rows=[$record];
$reader=new LateDiscountPostpaymentReviewedProofReader($verifyPrivate);
$inspect=static fn()=>$reader->inspect($db,$intake,$rule,$quote,$actor);
try {
 $result=$inspect();
 $ok($result['origin']==='VERIFIED_PRIVATE_REVIEW','server-side file actually verified');
 $ok($result['evidence_hash']===$hash,'byte digest recovered');
 $ok($result['eligibility_verified']===true,'explicit independent reviewed case');
 $ok($result['financial_effect_authorized']===false,'no financial authority');
 $ok(!array_key_exists('bytes',$result),'sensitive private contents not exposed');
 $saved=$record;$db->rows=[];
 $reject($inspect,'missing approved review');
 $db->rows=[$saved,$saved];
 $reject($inspect,'ambiguous approved review');
 $db->rows=[$saved];
 $other=$saved;$other['REVIEWER_ID']='secretaria-B';$db->rows=[$other];
 $reject($inspect,'untrusted reviewer cannot claim case');
 $other=$saved;$other['APPROVED_PRICE_HASH']=str_repeat('e',64);$db->rows=[$other];
 $reject($inspect,'cannot use other commercial price');
 $other=$saved;$other['SNAPSHOT_HASH']=str_repeat('0',64);$db->rows=[$other];
 $reject($inspect,'hash mismatch denied');
 $other=$saved;$other['ELIGIBILITY_CONFIRMED']='0';$db->rows=[$other];
 $reject($inspect,'unapproved eligibility denied');
 $other=$saved;$other['STATUS']='PENDING';$db->rows=[$other];
 $reject($inspect,'pending document is not approved');
 $other=$saved;$other['REVIEWED_AT']='2026-10-26 11:00:00';$db->rows=[$other];
 $reject($inspect,'review cannot precede original CHARGE');
 $other=$saved;$other['EVIDENCE_SIZE_BYTES']=(string)($size+1);$db->rows=[$other];
 $reject($inspect,'private size tampering denied');
 $db->rows=[$saved];
 unlink($file);
 $reject($inspect,'missing underlying private file denies approval');
 file_put_contents($file,'tampered private document');chmod($file,0600);
 $reject($inspect,'tampered private bytes denied');
 $db->active=false;
 $reject($inspect,'transaction required');
 $db->active=true;
 $ok($pass===17,'all proof checks');
 echo "$pass PASS / 0 FAIL\n";
} finally {
 if(is_file($file))unlink($file);
 rmdir($root.'/discount-evidence');rmdir($root);rmdir($public);rmdir($base);
}
