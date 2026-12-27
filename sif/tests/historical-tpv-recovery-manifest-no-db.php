<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/HistoricalTpvRecoveryPlan.php';
require __DIR__.'/../src/Service/HistoricalTpvRecoveryManifestStore.php';
use Prisma\Sif\Service\HistoricalTpvRecoveryPlan as P;
use Prisma\Sif\Service\HistoricalTpvRecoveryManifestStore as S;
function ensure(bool $b):void {if(!$b)throw new RuntimeException('check failed');}
function reject(callable $f):void {try{$f();}catch(RuntimeException){return;}throw new RuntimeException('expected rejection');}
$a=['legacy_id'=>'123','ds_order'=>'1650543628','movement_date'=>'2022-04-21 14:21:00','uuid_factura'=>'12345678-aaaa-bbbb-cccc-123456789012','amount'=>'60.00','invoice_payment_date'=>'2022-04-21 14:21:00'];
$b=array_replace($a,['legacy_id'=>'124','ds_order'=>'1650543629','uuid_factura'=>'12345678-aaaa-bbbb-cccc-123456789013','amount'=>'40.00','invoice_payment_date'=>null]);
$m=P::manifest([$a,$b]);$rest=array_slice($m['items'],1,null,true);$restHash=P::manifest([$b])['sha256'];
$dir=sys_get_temp_dir().'/tpv-manifest-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try {
  $s=new S($dir);
  ensure($s->load($m['sha256'])===null);
  ensure($s->save($m['items'])===$m['sha256']);
  ensure($s->load($m['sha256'])===$m);
  ensure($s->save($m['items'])===$m['sha256']); // no overwrite
  ensure($s->save($rest)===$restHash);
  ensure($s->load($restHash)===P::manifest([$b]));
  $path=$dir.'/manifest-'.$restHash.'.json';
  file_put_contents($path,'[]');
  reject(fn()=>$s->load($restHash)); // never fall back silently on corruption
  reject(fn()=>$s->save($rest));
  $bad=$m['items'];$bad[123]['payload']['notes']='changed source';
  $raw=json_encode($bad,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
  reject(fn()=>S::decode($raw,hash('sha256',$raw))); // hash alone is insufficient
  reject(fn()=>$s->load('../outside'));
} finally {foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
echo "PASS private canonical manifest cache, suffix hash, tamper rejection and no overwrite\n";
