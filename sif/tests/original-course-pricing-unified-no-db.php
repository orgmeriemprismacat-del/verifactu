<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Service\HistoricalCourseDiscountResolver as History;
use Prisma\Sif\Service\Uc023ManualCommercialSnapshotProducer as Producer;
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler as Assembler;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder as Builder;
use Prisma\Sif\Service\Uc004InvoicePresentation as Presentation;
use Prisma\Sif\Service\Uc004MultilineEconomicPlan as Economic;
use Prisma\Sif\Service\GroupedUc004Coverage as Coverage;
use Prisma\Sif\Service\InvoiceDiscountLineSplitter as Splitter;

function same(mixed $actual,mixed $expected,string $label):void{
    if($actual!==$expected)throw new RuntimeException($label.': '.json_encode($actual));
}
$row=['ID'=>11,'IDPAG'=>50,'TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','VALID_DESC'=>'1','ESTAT'=>'1',
    'DATA_INSC'=>'2025-11-10 12:00:00','DATA_BAIXA'=>null,'HAS_GIFT'=>'0','FACTURA_RELACIONADA'=>null,
    'OBSERVACIONS'=>'','PAGAMENT'=>'0.00','A_PAGAR'=>'77.00','ID_PREU'=>'4'];
$p=History::fromEvidence($row,[['IMPORT'=>'90.00']]);
same($p['gross'],'90.00','gross');
same($p['discount'],'13.00','generic historical discount');
same($p['components'][0]['text'],'Descompte','neutral label');
same(History::fromEvidence($row,[['IMPORT'=>'90.00'],['IMPORT'=>'92.00']]),null,'ambiguous tariff');
same(History::fromEvidence(array_replace($row,['OBSERVACIONS'=>'CANVI CURS']),[['IMPORT'=>'90.00']]),null,'adjustment rejected');
same(History::fromEvidence(array_replace($row,['TIPUS_DESC'=>'5']),[['IMPORT'=>'90.00']]),null,'documentary cannot be inferred');
same(History::fromEvidence(array_replace($row,['PAGAMENT'=>'1.00']),[['IMPORT'=>'90.00']]),null,'previous receipt requires frozen evidence');
same(History::fromEvidence(array_replace($row,['HAS_GIFT'=>'1']),[['IMPORT'=>'90.00']]),null,'gift is not discount');
same(History::fromEvidence($row,[]),null,'missing tariff');
same(History::fromEvidence($row,[['IMPORT'=>'77.00']]),null,'no discount');
same(Producer::price(['inscription'=>$row,'qualification'=>'NOT_DOCUMENTARY','promotion_snapshot_present'=>false,'historical_price'=>$p],'77.00'),$p,'manual and editor share proof');
same(History::snapshot($p)['amount'],'13.00','Redsys snapshot');
$commercial=[['id_insc'=>11,'base'=>'90.00','discount'=>'13.00','net'=>'77.00',
    'source'=>'CURS_HISTORICAL_TARIFF','components'=>[['origin'=>'DESCOMPTE','amount'=>'13.00']]]];
$selection=[$row+['ANY'=>2025,'MES'=>'11','CURS'=>'CF','NOM_CURS'=>'Consciència Fonològica','NOM'=>'Persona','COGNOMS'=>'Prova','INSC_CURS'=>'1']];
$billing=['entity_id'=>7,'name'=>'Entitat Prova','nif'=>'B12345678'];
$context=['additional_detail'=>'','original_course_pricing'=>$commercial,'fiscal_year'=>2027];
$assembler=new Assembler();
$payload=(new Builder())->build($assembler->buildInput($selection,$billing,$context));
same($payload['lines'][0]['concept'],'Curs Consciència Fonològica','course concept');
same($payload['totals']['import_base'],'90.00','gross fiscal');
same($payload['totals']['discount'],'13.00','frozen discount');
same($payload['totals']['total'],'77.00','net invoice');
same(Coverage::validate($payload)[11]['amount'],'77.00','net collection owner');
$display=Presentation::freeze($payload)['lines'];
same(array_column($display,'total'),['90.00','-13.00'],'preview display');
same($display[1]['concept'],'Descompte','historical public label');
$multiline=['course_discount'=>'0.00','free_lines'=>[],'course_text'=>['concept'=>'Curs Consciència Fonològica','detail'=>'Realitzat per: Persona Prova.'],'presentation_version'=>2];
$v7=(new Builder())->build($assembler->buildInput($selection,$billing,$context+['multiline'=>$multiline]));
same(Economic::targets($v7)['M:11']['total'],7700,'V7 net capacity');
same(array_column(Presentation::freeze($v7)['lines'],'total'),['90.00','-13.00'],'V7 preview');
same($v7['totals']['total'],'77.00','no double discount');
$modern=$commercial;
$modern[0]['source']='CURS_FROZEN_PROMOTION';$modern[0]['components']=[['origin'=>'CODI_PROMO','amount'=>'13.00']];
$modernPayload=(new Builder())->build($assembler->buildInput($selection,$billing,array_replace($context,['original_course_pricing'=>$modern])));
same(Presentation::freeze($modernPayload)['lines'][1]['concept'],'Descompte promocional','modern named discount');
$canonical=(new Splitter())->split(['lines'=>[$payload['lines'][0]],'totals'=>$payload['totals']],$p['components']);
same(array_column($canonical['lines'],'total'),['90.00','-13.00'],'modern fiscal split');
same($canonical['lines'][0]['source_id'],11,'product owner');
same(isset($canonical['lines'][1]['source_id']),false,'discount no new owner');
echo "Unified original pricing: PASS\n";
