<?php
declare(strict_types=1);
require __DIR__.'/../web-manifest-refresh-cron.php';
require __DIR__.'/../../produccio/core.php';
function refreshYes(bool $ok):void{if(!$ok)throw new RuntimeException('contract');}
function refreshReject(callable $f,string $code):void{
    try{$f();}catch(DomainException $e){refreshYes($e->getMessage()===$code);return;}throw new RuntimeException('missing rejection');
}
$map=prodMap();$server='11111111-2222-3333-4444-555555555555';$spec=$map['inscripcions'];
$rows=[];for($i=1;$i<=501;$i++){$r=array_fill_keys($spec['cols'],'');$r['ID']=(string)$i;foreach($r as $k=>$v)if(strtolower($k)==='import')$r[$k]='0.00';$rows[]=$r;}
$schema=fn($t,$m)=>refreshYes(isset($map[$t])&&$m===$map[$t]);
$count=static function($t)use(&$rows){return $t==='inscripcions'?count($rows):0;};
$read=static function($t,$spec,$after)use(&$rows){return $t==='inscripcions'?array_slice(array_values(array_filter($rows,fn($r)=>(int)$r['ID']>(int)($after[0]??0))),0,500):[];};
$run=static function()use($map,$schema,$count,$read,$server){$s=MigrationWebManifestRefresh::initialize('binding');$steps=0;
    while($s['phase']!=='finished'){MigrationWebManifestRefresh::advance($s,$map,$schema,$count,$read);$s=json_decode(json_encode($s,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);refreshYes(++$steps<200);}
    refreshYes($s['captured_pages']===2&&$s['verified_pages']===2);return MigrationWebManifestRefresh::meta($map,$server,$s['tables']);};
$old=$run();refreshYes(count(MigrationInitialSource::groups($old,$map,$server))===2&&$old['tables']['inscripcions']['count']===501);
$field=array_values(array_diff($spec['cols'],['ID','import','IMPORT']))[0];$rows[500][$field]='changed';$new=$run();
$diff=MigrationWebManifestRefresh::differences($old,$new,500);refreshYes($diff['changed_enrollment_pages']===1&&$diff['changed_committed_prefix_pages']===0&&$diff['pending_if_exact']===1&&$diff['continuation']==='PROD_RECONCILIATION_REQUIRED');
$rows[0][$field]='changed already migrated';$new=$run();$diff=MigrationWebManifestRefresh::differences($old,$new,500);
refreshYes($diff['changed_committed_prefix_pages']===1&&$diff['continuation']==='REVIEW_REQUIRED');
$s=MigrationWebManifestRefresh::initialize('binding');while($s['phase']==='capture')MigrationWebManifestRefresh::advance($s,$map,$schema,$count,$read);
$rows[0][$field]='changed during verification';refreshReject(function()use(&$s,$map,$schema,$count,$read){while($s['phase']!=='finished')MigrationWebManifestRefresh::advance($s,$map,$schema,$count,$read);},'REFRESH_SOURCE_DRIFT');
refreshYes($s['phase']==='verify');
refreshReject(fn()=>MigrationWebManifestRefresh::differences($old,$new,499),'REFRESH_CONFIRMED_COUNT');
// Original and refreshed outputs retain the standard manifest shape accepted by PROD.
refreshYes(MigrationInitialSource::groups($old,$map,$server)[0]['n']===500&&MigrationInitialSource::groups($new,$map,$server)[1]['n']===1);
echo "WEB manifest independent two-pass refresh, prefix review, resume, standard PROD format PASS\n";
