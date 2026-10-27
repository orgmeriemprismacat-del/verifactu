<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__) . '/src/Service/FiscalYearResolver.php';
require_once dirname(__DIR__) . '/src/Service/LegacyGroupInvoicePayloadBuilder.php';
require_once dirname(__DIR__) . '/src/Service/Uc091FrozenGroupQuoteContract.php';
require_once dirname(__DIR__) . '/src/Service/Uc091FrozenGroupSnapshotEnricher.php';
require_once dirname(__DIR__) . '/src/Service/Uc091GroupInvoicePayloadVerifier.php';

use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\FiscalYearResolver;
use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract;
use Prisma\Sif\Service\Uc091FrozenGroupSnapshotEnricher;
use Prisma\Sif\Service\Uc091GroupInvoicePayloadVerifier;

// Fixture deliberately has a 300.00 commercial obligation and 75.00 charge.
$prices=['source'=>'descomptes_grup','id_preu'=>33,'participant_count'=>3,
 'tier_min'=>3,'tier_max'=>4,'unit_base_amount'=>'120.00','unit_group_amount'=>'100.00',
 'base_valid_from'=>'2026-01-01 00:00:00','base_valid_to'=>null,
 'tier_valid_from'=>'2026-01-01 00:00:00','tier_valid_to'=>null];
$sorted=$prices;ksort($sorted,SORT_STRING);
$prices['rule_hash']=hash('sha256',json_encode($sorted,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$q=['edition'=>['course_code'=>'G01','year'=>2026,'month'=>'10','id_preu'=>33],
 'pricing'=>$prices,'participant'=>['IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
 'group_total'=>'300.00','inscription_ids'=>[101,102,103],
 'quoted_at'=>'2026-10-24 15:00:00','group_payload_sha256'=>str_repeat('f',64), 'group_quoted_snapshot_sha256' => str_repeat('c',64)];
$canonical=$q;ksort($canonical,SORT_STRING);
$q['snapshot_sha256']=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$raw=['responsible'=>['NOM'=>'Responsable','DNI'=>'TEST-ONLY','ADRECA'=>'Prova','CORREU'=>'test@example.invalid'],
 'payment'=>['idpag'=>77,'amount'=>'75.00'],
 'items'=>array_map(static fn(int $id):array=>['inscription'=>[
  'ID'=>$id,'IDPAG'=>77,'CURS'=>'G01','ANY'=>2026,'MES'=>'10','NOM'=>'Participant',
  'TIPUS_INSC'=>'G','INSC CURS'=>'0','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'],
  'course'=>['NOM_CURS'=>'Curs de prova','DATAI'=>'2026-01-01','DATAF'=>'2026-12-31']], [101,102,103])];
$previous=array_map(static fn($item):array=>['inscription'=>$item['inscription']+[
 'IMPORT_BASE'=>'120.00','DESC_IMPORT'=>'20.00','TOTAL'=>'100.00'],
 'course'=>$item['course']+['ID_PREU'=>33]],$raw['items']);
$scope=Uc091FrozenGroupQuoteContract::verify($q,$previous,77,'75.00','0.00','IDPAG:77|PAID_BEFORE:0');
$trusted=['quote'=>$q,'scope'=>$scope,'acceptance_token_sha256'=>str_repeat('a',64)];
$pass=0;$errors=[];
$check=static function(string $name,callable $fn)use(&$pass,&$errors):void{
 try{$fn();$pass++;}catch(Throwable $e){$errors[]=$name.': '.$e::class.' '.$e->getMessage();}
};
$assert=static function(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);};
$builder=new LegacyGroupInvoicePayloadBuilder(new FiscalYearResolver(new DateTimeImmutable('2026-10-24T15:00:00+02:00')));
$enriched=Uc091FrozenGroupSnapshotEnricher::enrich($raw,$trusted,77,'75.00','0.00','IDPAG:77|PAID_BEFORE:0');
$payload=$builder->build($enriched);
$check('fiscal-totals-preserve-gross',static fn()=>$assert($payload['totals']['import_base']==='360.00','not 360'));
$check('fiscal-totals-preserve-discount',static fn()=>$assert($payload['totals']['discount']==='60.00','not 60'));
$check('fiscal-totals-preserve-obligation',static fn()=>$assert($payload['totals']['total']==='300.00','not 300'));
$check('bank-amount-does-not-reprice-invoice',static fn()=>$assert($enriched['payment']['amount']==='75.00' && $payload['totals']['total']==='300.00','fraction confused with full invoice'));
$check('three-inscription-fiscal-lines',static fn()=>$assert(count($payload['lines'])===3,'not three'));
foreach($payload['lines'] as $i=>$line){
 $check('line-'.$i.'-gross',static fn()=>$assert($line['import_base']==='120.00','incorrect base'));
 $check('line-'.$i.'-discount',static fn()=>$assert($line['discount_amount']==='20.00','incorrect discount'));
 $check('line-'.$i.'-net',static fn()=>$assert($line['total']==='100.00','incorrect net'));
 $check('line-'.$i.'-id',static fn()=>$assert((int)$line['source_id']===101+$i,'incorrect enrollment source ID'));
}
$check('one-charge-identity-multiple-enrolments',static fn()=>$assert($payload['source_type']==='GRUP' && count($payload['relations'])===4,'group relations mismatch'));
$check('actual-builder-payload-passes-uc091-final-guard',static function()use($enriched,$payload):void{
    Uc091GroupInvoicePayloadVerifier::assertMatches($enriched,$payload);
});
$denyAlteredRelation=static function(array $changed)use($enriched):void{
    try {Uc091GroupInvoicePayloadVerifier::assertMatches($enriched,$changed);}
    catch (DomainException $e) {return;}
    throw new RuntimeException('UC091 final guard accepted a misattributed fiscal relation');
};
$check('actual-builder-cross-group-relation-denied',static function()use($payload,$denyAlteredRelation):void{
    $changed=$payload;$changed['relations'][1]['idpag']=78;
    $denyAlteredRelation($changed);
});
$check('actual-builder-extraneous-member-relation-denied',static function()use($payload,$denyAlteredRelation):void{
    $changed=$payload;$changed['relations'][1]['source_id']=999;
    $denyAlteredRelation($changed);
});
$check('origin-audited-without-PII-token',static fn()=>$assert($enriched['uc091_acceptance_token_sha256']===str_repeat('a',64) && !array_key_exists('acceptanceToken',$payload),'token privacy'));
$check('fiscal-exemption-maintained',static fn()=>$assert($payload['totals']['iva_regim']==='EXEMPT','exemption lost'));
echo json_encode(['scope'=>'UC091_VERIFIED_QUOTE_TO_REAL_LEGACY_GROUP_INVOICE_BUILDER','passed'=>$pass,
 'failed'=>count($errors),'failures'=>$errors,'mysql'=>'NOT_EXECUTED','redsys'=>'NOT_EXECUTED'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),PHP_EOL;
exit($errors===[]?0:1);
