<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/HistoricalTpvRecoveryPlan.php';
use Prisma\Sif\Service\HistoricalTpvRecoveryPlan as P;
function ensure(bool $b):void {if(!$b)throw new RuntimeException('assertion');}
function reject(callable $f):void {try{$f();}catch(RuntimeException){return;}throw new RuntimeException('expected rejection');}
$a=['legacy_id'=>'123','ds_order'=>'1650543628','movement_date'=>'2022-04-21 14:21:00','uuid_factura'=>'12345678-aaaa-bbbb-cccc-123456789012','amount'=>'60.00','invoice_payment_date'=>'2022-04-21 14:21:00'];
$b=array_replace($a,['legacy_id'=>'124','ds_order'=>'1650543629','uuid_factura'=>'12345678-aaaa-bbbb-cccc-123456789013','amount'=>'40.00']);
$p=P::payload($a);
ensure($p['source_channel']==='MIGRATION'&&$p['method']==='REDSYS'&&$p['movement_type']==='CHARGE');
ensure($p['idempotency_key']==='MIGRATION|GESTIO|TPV|123|1650543628');
ensure($p['allocations'][0]['amount']==='60.00'&&!isset($p['provider_ref']));
$m=P::manifest([$a,$b]);ensure($m['count']===2&&$m['amount_cents']===10000&&$m['sha256']===P::manifest([$b,$a])['sha256']);
ensure(P::manifest([$a,array_replace($b,['amount'=>'40.01'])])['sha256']!==$m['sha256']);
reject(fn()=>P::manifest([$a,$a]));reject(fn()=>P::manifest([$a,array_replace($b,['ds_order'=>$a['ds_order']])]));
reject(fn()=>P::manifest([$a,array_replace($b,['uuid_factura'=>$a['uuid_factura']])]));
reject(fn()=>P::payload(array_replace($a,['movement_date'=>'2026-10-28 00:00:00'])));
reject(fn()=>P::payload(array_replace($a,['amount'=>'0.00'])));
reject(fn()=>P::payload(array_replace($a,['movement_date'=>'2022-02-31 00:00:00'])));
reject(fn()=>P::manifest([array_replace($a,['amount'=>'130148.53'])]));
ensure(P::manifest([])['count']===0);
echo "PASS historical TPV exact payload, manifest, scope, duplicates and audit ceiling\n";


[$sql,$params]=P::sourceBinding([$a,$b]);
ensure(substr_count($sql,'SELECT CAST(? AS UNSIGNED)')===2&&substr_count($sql,'?')===8);
ensure($params===['123','1650543628','2022-04-21 14:21:00','60.00','124','1650543629','2022-04-21 14:21:00','40.00']);
reject(fn()=>P::sourceBinding([array_replace($a,['amount'=>'60.001'])]));
reject(fn()=>P::sourceBinding([array_replace($a,['ds_order'=>'1 OR 1=1'])]));
reject(fn()=>P::sourceBinding([array_replace($a,['movement_date'=>'2026-10-28 00:00:00'])]));
echo "PASS bound legacy reader rows and exact source identities\n";


[$query,$bound]=P::sifCandidateQuery([$a,$b]);
$ids=P::sifIdsSql();
ensure($bound===$params && substr_count($query,'?')===8);
ensure(!str_contains($query,'gestio_dev.') && !str_contains($ids,'gestio_dev.'));
ensure(str_contains($query,'CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci'));
foreach (['f.UUID_FACTURA=CONVERT(fr.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci',
          'a.UUID_FACTURA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci'] as $comparison)
    ensure(str_contains($query,$comparison)&&str_contains($ids,$comparison));
foreach (['fr2.UUID_FACTURA<>','fr2.UUID_FACTURA=','x.UUID_FACTURA_RECTIFICADA=','x.UUID_FACTURA_RECTIFICATIVA=','x.UUID_FACTURA='] as $comparison)
    ensure(str_contains($query,$comparison.'CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci'));
ensure(str_contains($query,"p.IDEMPOTENCY_KEY=CONVERT(CONCAT('MIGRATION|GESTIO|TPV|',g.id,'|',CAST(g.num_comanda AS UNSIGNED)) USING utf8mb4) COLLATE utf8mb4_unicode_ci"));
ensure(str_contains($query,"CAST(TRIM(LEADING '0' FROM p.DS_ORDER) AS BINARY)=CAST(g.num_comanda AS BINARY)"));
ensure(!str_contains($query,'f.UUID_FACTURA=fr.UUID_FACTURA'));
echo "PASS explicit comparable SIF identities and derived row collation; bound data preserved\n";

$r=$a+['rectification_uuid'=>'12345678-aaaa-bbbb-cccc-123456789099','rectification_legacy_id'=>'999',
    'rectification_amount'=>'-60.00','rectification_source_date'=>'2022-04-29 13:56:39','rectification_payment_date'=>null];
$rect=P::manifest([$r],true);
ensure($rect['count']===1&&$rect['amount_cents']===6000&&$rect['sha256']!==P::manifest([$a])['sha256']);
ensure($rect['items'][123]['payload']===$p&&$rect['items'][123]['rectification']['rectification_amount']==='-60.00');
reject(fn()=>P::manifest([$a],true));
reject(fn()=>P::manifest([array_replace($r,['rectification_amount'=>'-60.01'])],true));
reject(fn()=>P::manifest([array_replace($r,['rectification_source_date'=>'2022-04-20 13:00:00'])],true));
reject(fn()=>P::manifest([array_replace($r,['amount'=>'28562.01'])],true));
[$rectSql,$rectParams]=P::sifCandidateQuery([$a],true);
ensure($rectParams===array_slice($params,0,4));
ensure(str_contains($rectSql,'JOIN sif_dev.factura_rectificacio x')&&str_contains($rectSql,'r.TOTAL<0 AND -r.TOTAL<=f.TOTAL'));
ensure(!str_contains($rectSql,'WHERE x.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci OR'));
ensure(str_contains($query,'WHERE x.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci OR'));
ensure(str_contains(P::sifIdsSql(true),'AND EXISTS (SELECT 1 FROM sif_dev.factura_rectificacio'));
echo "PASS isolated rectified scope, historical charge only, bound correction context and separate ceiling\n";
