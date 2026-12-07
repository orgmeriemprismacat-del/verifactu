<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticeContent.php';
use Prisma\Sif\Service\DiscountEvidenceNoticeContent;
use Prisma\Sif\Exception\SifException;
$count=0;
function checkOne(bool $ok,string $label):void{global $count;if(!$ok)throw new RuntimeException('FAIL '.$label);$count++;}
$notice=DiscountEvidenceNoticeContent::build('Student@Example.test');
checkOne($notice['to']==='student@example.test','normalized recipient');
checkOne($notice['attachments']===[],'no documents attached');
checkOne(!str_contains($notice['html'],'href='),'no bearer URLs');
checkOne(!str_contains($notice['text'],'http'),'no payment URLs');
checkOne(count($notice)===5,'fixed fields');
foreach(['discapacitat','violencia','monoparental','família nombrosa','diagnostic','document pdf','NIF','DNI','rebutjat','denegat'] as $word){
    checkOne(!str_contains(strtolower(json_encode($notice,JSON_UNESCAPED_UNICODE)),$word),'sensitive reason excluded');
}
foreach(['a@b.test\r\nBcc:other@example.test','bad','',"\r\n"] as $bad){
    try{DiscountEvidenceNoticeContent::build($bad);throw new RuntimeException('invalid recipient accepted');}
    catch(SifException $e){checkOne($e->getCode()===422,'invalid recipient rejected');}
}
echo "UC116 generic notice content: {$count} PASS / 0 FAIL\n";
