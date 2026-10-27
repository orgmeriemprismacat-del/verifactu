<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require dirname(__DIR__) . '/src/Service/DiscountEvidenceCommercialProjectionPolicy.php';
use Prisma\Sif\Service\DiscountEvidenceCommercialProjectionPolicy as P;
use Prisma\Sif\Exception\SifException;
$n=0;
function ok(bool $v,string $desc):void { global $n; if(!$v)throw new RuntimeException('FAIL '.$desc); $n++; }
function rejected(callable $call,string $desc,int $code=409):void { try{$call();}catch(SifException $e){ok($e->getCode()===$code,$desc);return;}throw new RuntimeException('FAIL accepted '.$desc); }
$source=['ID'=>42,'IDPAG'=>16,'TIPUS_DESC'=>5,'VALID_DESC'=>0,'DNI'=>'AB-2341',
    'CURS'=>'COURSE','ANY'=>'2026','MES'=>'10','INSC CURS'=>'0',
    'PAGAMENT'=>'0.00','A_PAGAR'=>'74.00','GENERAT'=>0,'FACTURA_RELACIONADA'=>null];
$decision=['ID_INSC'=>42,'IDPAG'=>16,'DISCOUNT_TYPE'=>'5','DECISION'=>'APPROVED',
    'SUBJECT_PARTY_KEY'=>'legacy-dni-sha256:'.hash('sha256','AB2341'),
    'PRODUCT_CODE'=>'COURSE','PRODUCT_EDITION'=>'2026/10'];
foreach([null,'',0,'0'] as $relation){$row=$source;$row['FACTURA_RELACIONADA']=$relation;ok(P::plan($row,$decision,'100.00','74.00',false,null)['target_amount']==='74.00','legitimate absence marker');}
$approved=P::plan($source,$decision,'100.00','74.00',false,null);
ok($approved['state']==='APPLIED','approval projected');
ok($approved['target_type']===5,'approval category');
ok($approved['target_amount']==='74.00','approval precise net');
$denied=$decision;$denied['DECISION']='REJECTED';
$ordinary=P::plan($source,$denied,'100.00','74.00',false,null);
ok($ordinary['state']==='APPLIED','rejected tariff applies without student acceptance');
ok($ordinary['target_type']===0 && $ordinary['target_amount']==='100.00','ordinary fallback');
$ap=P::plan($source,$denied,'100.00','74.00',true,'82.00');
ok($ap['target_type']===1 && $ap['target_amount']==='82.00','AP fallback');
foreach ([['ID',43],['IDPAG',17],['TIPUS_DESC',4],['VALID_DESC',1],
    ['PAGAMENT','0.01'],['GENERAT',1],['FACTURA_RELACIONADA','xyz'],
    ['INSC CURS','D'],['DNI','XY9'],['CURS','WRONG'],['MES','11'],
] as [$field,$value]) {
    $changed=$source;$changed[$field]=$value;
    rejected(fn()=>P::plan($changed,$decision,'100.00','74.00',false,null),$field.' binding denied',$field==='FACTURA_RELACIONADA'?503:409);
}
foreach ([['100.00','75.00',false,null],['100.00','74.001',false,null],
    ['70.00','74.00',false,null],['100.00','74.00',true,'100.00'],
    ['100.00','74.00',true,'-1.00'],['100.00','74.00',true,'101.00'],
] as [$base,$document,$eligible,$fallback]) {
    rejected(fn()=>P::plan($source,$denied,$base,$document,$eligible,$fallback),'price contradiction');
}
$badDecision=$decision;$badDecision['DECISION']='AUTO_APPROVED';
rejected(fn()=>P::plan($source,$badDecision,'100.00','74.00',false,null),'automatic approval denied');
$badDecision=$decision;$badDecision['SUBJECT_PARTY_KEY']='other';
rejected(fn()=>P::plan($source,$badDecision,'100.00','74.00',false,null),'other identity denied');
echo "UC116 commercial projection policy: $n PASS / 0 FAIL\n";
