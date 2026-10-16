<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require dirname(__DIR__, 2) . '/web/inc/WebUc116PrivateEvidenceClient.php';

use Prisma\Sif\Service\DiscountEvidenceEnrollmentPolicy;

$pass=0;$fail=0;
function uc116ok(bool $ok, string $name): void {
    global $pass,$fail;
    if ($ok) { $pass++; echo "PASS $name\n"; }
    else { $fail++; echo "FAIL $name\n"; }
}
function uc116reject(array $row,array $course,string $name): void {
    try {DiscountEvidenceEnrollmentPolicy::fromWeb($row,$course);uc116ok(false,$name);}
    catch (\Throwable $e) {uc116ok($e->getCode()===409,$name);}
}
$valid=[
    'ID'=>'512','IDPAG'=>'90012','TIPUS_DESC'=>'5','VALID_DESC'=>'0','INSC CURS'=>'0',
    'TIPUS_INSC'=>null,'DNI'=>' 1234 5678 Z ','CURS'=>'CUR-1','ANY'=>'2026',
    'MES'=>'10','PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>null,'A_PAGAR'=>'100.00',
];
$course=['NOM_CURS'=>'Curs sintètic'];
$expected=DiscountEvidenceEnrollmentPolicy::fromWeb($valid,$course);
uc116ok($expected['id_insc']===512 && $expected['idpag']===90012,'authoritative identity');
uc116ok($expected['subject_party_key']==='legacy-dni-sha256:'.hash('sha256','12345678Z'),'hash canonical identity');
uc116ok($expected['discount_type']==='5' && $expected['edition']==='2026/10','category and edition');
foreach (['5','6','7','8'] as $type) {
    $r=$valid;$r['TIPUS_DESC']=$type;
    uc116ok(DiscountEvidenceEnrollmentPolicy::fromWeb($r,$course)['discount_type']===$type,'category '.$type);
}
foreach(['0','1','2','3','4','9','15','-1','05','x',''] as $type){$r=$valid;$r['TIPUS_DESC']=$type;uc116reject($r,$course,'reject category '.$type);}
foreach(['1','2',null,''] as $status){$r=$valid;$r['VALID_DESC']=$status;uc116reject($r,$course,'reject decision '.var_export($status,true));}
foreach(['D','M','X',''] as $status){$r=$valid;$r['INSC CURS']=$status;uc116reject($r,$course,'reject enrollment status '.$status);}
foreach(['1','0.01','-0.01','not-money','',null] as $value){$r=$valid;$r['PAGAMENT']=$value;uc116reject($r,$course,'reject settlement '.var_export($value,true));}
foreach(['1','not-null'] as $value){$r=$valid;$r['FACTURA_RELACIONADA']=$value;uc116reject($r,$course,'reject invoice link '.$value);}
foreach(['','?', 'abc'] as $bad){$r=$valid;$r['DNI']=$bad;uc116reject($r,$course,'reject weak identity '.$bad);}
foreach(['0','-2','2147483648','abc'] as $bad){$r=$valid;$r['IDPAG']=$bad;uc116reject($r,$course,'reject bad IDPAG '.$bad);}
foreach(['','-9','9999999999'] as $bad){$r=$valid;$r['ANY']=$bad;uc116reject($r,$course,'reject bad year '.$bad);}
$r=$valid;$r['TIPUS_INSC']='T';uc116reject($r,$course,'exclude TALLER');
$r=$valid;$r['A_PAGAR']='100.001';uc116reject($r,$course,'invalid price');
$r=$valid;$r['CURS']='';uc116reject($r,$course,'missing course');
uc116reject($valid,['NOM_CURS'=>''],'missing authoritative course');
$client=new WebUc116PrivateEvidenceClient([
    'env'=>'development','actor'=>'uc116-web-channel','role'=>'DOCUMENT_EVIDENCE_SUBMITTER',
    'key_id'=>'test-key','secret'=>str_repeat('Z',48)
]);
$p=$client->prepare('provision',['id_insc'=>512]);
uc116ok($p['path']==='/api/discount-evidence/provision.php','signed provision path');
uc116ok(str_contains($p['body'],'"action":"provision"'),'server action derived');
$s=$client->prepare('submit',['uuid_validation'=>'00000000-0000-4000-8000-000000000001']);
uc116ok($s['path']==='/api/discount-evidence/manage.php','signed submission path');
function headers(array $h):array{$out=[];foreach($h as $line){$a=explode(': ',$line,2);$out[$a[0]]=$a[1]??'';}return $out;}
$h=headers($p['headers']);
$canonical=implode("\n",['POST',$p['path'],$h['X-SIF-Timestamp'],$h['X-SIF-Request-Id'],$h['X-SIF-Actor-Id'],$h['X-SIF-Actor-Roles'],hash('sha256',$p['body'])]);
uc116ok(hash_equals(hash_hmac('sha256',$canonical,str_repeat('Z',48)),$h['X-SIF-Signature']),'canonical HMAC covers body, method, path, roles, actor and nonce');
uc116ok($h['X-SIF-Actor-Id']==='uc116-web-channel' && $h['X-SIF-Actor-Roles']==='DOCUMENT_EVIDENCE_SUBMITTER','server actor and scoped role');
$p2=$client->prepare('provision',['id_insc'=>512]);
uc116ok(headers($p2['headers'])['X-SIF-Request-Id']!==$h['X-SIF-Request-Id'],'fresh transport nonce');
foreach (['test','local','production2',''] as $env) {
    try{new WebUc116PrivateEvidenceClient(['env'=>$env,'actor'=>'actor','role'=>'R','key_id'=>'k','secret'=>str_repeat('X',48)]);uc116ok(false,'reject env '.$env);}catch(\Throwable){uc116ok(true,'reject env '.$env);}
}
try{$client->prepare('preview',[]);uc116ok(false,'reject unknown action');}catch(\InvalidArgumentException){uc116ok(true,'reject unknown action');}
try{$client->prepare('submit',['content_base64'=>str_repeat('A',3000000)]);uc116ok(false,'reject huge payload');}catch(\InvalidArgumentException){uc116ok(true,'reject huge payload');}
echo "TOTAL PASS=$pass FAIL=$fail\n";
exit($fail?1:0);
