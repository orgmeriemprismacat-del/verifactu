<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Database\TransitionalWebGrantBoundary as Boundary;
use Prisma\Sif\Service\ManualWorkspaceSpecialistCommand as Command;
use Prisma\Sif\Service\ManualLinkedRuntime as Runtime;
function verify(bool $c,string $message):void{if(!$c)throw new RuntimeException($message);}
function reject(array $grants,string $profile='invoice_summary'):void{
    try{Boundary::assertGrants($grants,'web_dev',$profile);}
    catch(DomainException){return;}
    throw new RuntimeException('Unexpected WEB DML accepted');
}
$columns='UUID_FACTURA, SOURCE_TYPE, SOURCE_ID, VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY';
$grants=[
    'GRANT SELECT ON `web\\_dev`.* TO account',
    'GRANT UPDATE (FACTURA_RELACIONADA, OBSERVACIONS) ON `web_dev`.`inscripcions` TO account',
    'GRANT UPDATE (OBSERVACIONS) ON `web_dev`.`regal` TO account',
    'GRANT SELECT, INSERT ('.$columns.'), UPDATE (VERSION_NO, NUM_VISIBLE, ESTAT_COBRAMENT, SNAPSHOT_HASH, PROJECTION_KEY, UPDATED_AT) ON `web_dev`.`sif_legacy_summary_state` TO account',
    'GRANT INSERT ('.$columns.') ON `web_dev`.`sif_legacy_summary_history` TO account',
];
Boundary::assertGrants($grants,'web_dev','invoice_summary');
reject(array_slice($grants,0,3));
reject(array_merge($grants,['GRANT UPDATE (VERSION_NO) ON `web_dev`.`sif_legacy_summary_history` TO account']));
reject(array_merge($grants,['GRANT INSERT ON `web_dev`.`regal` TO account']));
reject(array_merge($grants,['GRANT UPDATE (FACT_REL) ON `web_dev`.`regal` TO account']));
reject(array_merge($grants,['GRANT DELETE ON `web_dev`.`sif_legacy_summary_state` TO account']));
reject($grants,'reader');
Boundary::assertGrants([$grants[0]],'web_dev','reader');
$invoice='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';$payment='bbbbbbbb-cccc-dddd-eeee-ffffffffffff';
$p=['version'=>2,'uuid_factura'=>$invoice,'uuid_payment'=>$payment,'estat_cobrament'=>'PAID','relations'=>[['source_type'=>'REGAL','source_id'=>7,'factura_relacionada'=>null]]];
$e=['STATUS'=>'VERIFIED','payload'=>$p];
verify(Command::giftSummaryMatches($e,$invoice,$payment,7),'original summary not recognized');
verify(!Command::giftSummaryMatches($e,$invoice,$payment,8),'foreign gift accepted');
verify(!Command::giftSummaryMatches($e,$invoice,$invoice,7),'foreign receipt accepted');
verify(!Command::giftSummaryMatches(['STATUS'=>'PENDING','payload'=>$p],$invoice,$payment,7),'pending falsely acknowledged');
verify(!Command::giftSummaryMatches(['STATUS'=>'VERIFIED','payload'=>array_replace($p,['version'=>1])],$invoice,$payment,7),'unversioned summary acknowledged');
verify(Runtime::action('SPECIALIST_WORKSPACE_RECOVER_PROJECTION')===['SPECIALIST',true],'projection bypasses write gate');
$row=['ID'=>11,'IDPAG'=>22,'ANY'=>'2026','MES'=>'12','CURS'=>'X1','A_PAGAR'=>'10.00','PAGAMENT'=>'0.00',
    'TIPUS_DESC'=>4,'VALID_DESC'=>1,'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING','ENTITAT'=>'USOC','DATA_BAIXA'=>null,'STATE'=>'0'];
$snapshot=['inscription'=>['ANY'=>'2026','MES'=>'12','CURS'=>'X1']];
verify(Command::usocOrderScope($row,$snapshot,11,22,'10.00'),'valid original student scope refused');
foreach([['PAGAMENT'=>'1.00'],['USOC_PAYMENT_MODEL'=>'AFFILIATE_DISCOUNT'],['A_PAGAR'=>'90.00'],['MES'=>'11'],
    ['STATE'=>'X'],['DATA_BAIXA'=>'2026-12-01'],['IDPAG'=>23],['VALID_DESC'=>0]] as $change)
    verify(!Command::usocOrderScope(array_replace($row,$change),$snapshot,11,22,'10.00'),'foreign or materialized USOC student intent admitted');
echo "REGAL summary identity, least privilege and USOC original scope: PASS\n";
