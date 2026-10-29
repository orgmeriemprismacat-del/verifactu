<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/Exception/SifException.php';
require dirname(__DIR__,2).'/src/Repository/LegacySummaryProjectionJournal.php';
require dirname(__DIR__).'/Support/Uc047JournalPdo.php';
use Prisma\Sif\Repository\LegacySummaryProjectionJournal;
use Prisma\Sif\Tests\Support\Uc047JournalPdo;
use Prisma\Sif\Exception\SifException;
$journal=new LegacySummaryProjectionJournal();
$payload=['version'=>2,'uuid_factura'=>'11111111-1111-4111-8111-111111111111','uuid_payment'=>null,'num_visible'=>'A2026/7',
'estat_cobrament'=>'PAID','revision'=>1,'snapshot_hash'=>hash('sha256',json_encode(['A2026/7','PAID'],JSON_THROW_ON_ERROR)),
'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>11,'factura_relacionada'=>100]]];
$pass=0;$fail=0;
function checkItem(bool $ok,string $name):void{global $pass,$fail;if($ok){$pass++;echo "PASS $name\n";}else{$fail++;echo "FAIL $name\n";}}
$db=new Uc047JournalPdo();$db->dropItemInsert=true;
try{$journal->beginAttempt($db,$payload);checkItem(false,'Silent item INSERT rejected before WEB begins');}
catch(SifException $e){checkItem($e->getCode()===409,'Silent item INSERT rejected before WEB begins (409)');}
checkItem($db->items===[] && $db->projections===[] && $db->events===[] && !$db->inTransaction(), 'Failed begin rolls back header/items/events');
$db->dropItemInsert=false;
$key=$journal->beginAttempt($db,$payload);
checkItem(count($db->items)===1 && $db->projections[$key]['STATUS']==='PENDING' && count($db->events)===1,'Nominal item exists before work');
$journal->beginAttempt($db,$payload);
checkItem(count($db->items)===1 && $db->projections[$key]['ATTEMPTS']===2 && count($db->events)===2,'Idempotent second attempt preserves item');
$db->items[$key.':INSCRIPCIO:11']['RESULT']='UNEXPECTED';
try{$journal->beginAttempt($db,$payload);checkItem(false,'Corrupt item result rejected before work');}
catch(SifException $e){checkItem($e->getCode()===409,'Corrupt item result rejected before work (409)');}
checkItem($db->items[$key.':INSCRIPCIO:11']['RESULT']==='UNEXPECTED' && count($db->events)===2,'Corrupt item does not forge new attempt');
echo "UC047 journal begin item postconditions: $pass PASS / $fail FAIL\n";exit($fail===0?0:1);
