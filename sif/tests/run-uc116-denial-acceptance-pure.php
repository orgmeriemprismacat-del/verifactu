<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Domain/DecimalAmount.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceDenialAcceptancePolicy.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DiscountEvidenceDenialAcceptancePolicy as P;

$n=0;
function assertU116(bool $value,string $label):void{global $n;if(!$value)throw new RuntimeException('FAIL '.$label);$n++;}
function denyU116(callable $call,string $label):void{
    try{$call();}catch(SifException $error){assertU116(in_array($error->getCode(),$label==='enrollment FACTURA_RELACIONADA'?[503]:[409,422],true),$label);return;}
    throw new RuntimeException('FAIL allowed '.$label);
}
$en=['ID'=>42,'IDPAG'=>710,'DNI'=>'AB-123456','TIPUS_DESC'=>5,'VALID_DESC'=>0,
     'PAGAMENT'=>'0.00','A_PAGAR'=>'65.00','GENERAT'=>0,'INSC CURS'=>'0','FACTURA_RELACIONADA'=>null];
$pr=['ID_INSC'=>42,'IDPAG'=>710,'ORIGINAL_TYPE'=>5,'ORIGINAL_AMOUNT'=>'65.00','DECISION'=>'REJECTED',
     'STATE'=>'AWAITING_RECONFIRMATION','UUID_VALIDATION'=>'12345678-1234-4234-8234-123456789012',
     'TARGET_TYPE'=>1,'TARGET_AMOUNT'=>'82.00','REQUEST_ID'=>'UC116:REVIEW:12345'];
$quote=['discount_type'=>1,'net_amount'=>'82.00','requires_reconfirmation'=>true];
$subject='legacy-dni-sha256:'.hash('sha256','AB123456');
foreach([5,6,7,8] as $type){$e=$en;$p=$pr;$e['TIPUS_DESC']=$type;$p['ORIGINAL_TYPE']=$type;
    $res=P::assertAcceptable($e,$p,$quote,'UC116:ACCEPT:12345',$subject);
    assertU116($res['target_type']===1&&$res['target_amount']==='82.00','accepted type '.$type);
}
foreach ([
    ['ID',43],['IDPAG',711],['DNI','ZZ999'],['TIPUS_DESC',4],['VALID_DESC',1],
    ['PAGAMENT','0.01'],['A_PAGAR','64.00'],['GENERAT',1],['INSC CURS','D'],
    ['FACTURA_RELACIONADA','F-100']
] as [$field,$value]){$e=$en;$e[$field]=$value;
    denyU116(fn()=>P::assertAcceptable($e,$pr,$quote,'UC116:ACCEPT:12345',$subject),'enrollment '.$field);
}
foreach ([
    ['ID_INSC',43],['IDPAG',711],['ORIGINAL_TYPE',7],['ORIGINAL_AMOUNT','64.00'],
    ['DECISION','APPROVED'],['STATE','APPLIED'],['UUID_VALIDATION','x'],
    ['TARGET_TYPE',5],['TARGET_AMOUNT','80.00'],['REQUEST_ID','']
] as [$field,$value]){$p=$pr;$p[$field]=$value;
    denyU116(fn()=>P::assertAcceptable($en,$p,$quote,'UC116:ACCEPT:12345',$subject),'projection '.$field);
}
foreach ([['net_amount','83.00'],['net_amount','NaN'],['discount_type',0],['requires_reconfirmation',false]] as [$field,$value]){
    $q=$quote;$q[$field]=$value;
    denyU116(fn()=>P::assertAcceptable($en,$pr,$q,'UC116:ACCEPT:12345',$subject),'quote '.$field);
}
denyU116(fn()=>P::assertAcceptable($en,$pr,$quote,'bad',$subject),'bad acceptance id');
denyU116(fn()=>P::assertAcceptable($en,$pr,$quote,'UC116:ACCEPT:12345','legacy-dni-sha256:'.str_repeat('0',64)),'wrong actor binding');
echo "UC116 denied offer acceptance policy: $n PASS / 0 FAIL\n";
