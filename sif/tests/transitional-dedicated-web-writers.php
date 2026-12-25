<?php
declare(strict_types=1);
require dirname(__DIR__).'/config/TransitionalDedicatedWebWriter.php';

function check(bool $ok,string $label): void { if(!$ok)throw new RuntimeException($label); }
function denied(callable $fn,string $label): void {
    try {$fn();}catch(RuntimeException){return;}
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
$root=dirname(__DIR__,2);
$hash=hash_file('sha256',$root.'/sif/config/TransitionalDedicatedWebWriter.php');
foreach(['web/app/inc/TransitionalDedicatedWebWriter.php','intranet/app/TransitionalDedicatedWebWriter.php'] as $path)
    check($hash===hash_file('sha256',$root.'/'.$path),'Mirrors diverged');
$lines=file($root.'/sif/database/permissions/transitional-dedicated-web-writers.sql.example',FILE_IGNORE_NEW_LINES);
foreach(['DEV'=>'web_dev','PRE'=>'web_pre','PROD'=>'gestio'] as $env=>$schema){
    foreach(TransitionalDedicatedWebWriter::profiles() as $profile){
        $needle="'<".$env.'_'.$profile.">'@'<host>'";
        $grants=['GRANT USAGE ON *.* TO '.$needle];
        foreach($lines as $line)if(str_starts_with($line,'-- GRANT ')&&str_contains($line,$needle))$grants[]=substr($line,3,-1);
        TransitionalDedicatedWebWriter::assertGrants($grants,$schema,$profile);
        denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT UPDATE ON `'.$schema.'`.`inscripcions` TO '.$needle]),$schema,$profile),'wide UPDATE');
        denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT DELETE ON `'.$schema.'`.`inscripcions` TO '.$needle]),$schema,$profile),'DELETE');
        denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT SELECT ON `other`.* TO '.$needle]),$schema,$profile),'other schema');
        denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,["GRANT `admin`@'%' TO ".$needle]),$schema,$profile),'role');
        if($profile!=='LEGACY_SHARED')denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_slice($grants,0,-1),$schema,$profile),'missing grant');
        else {
            TransitionalDedicatedWebWriter::assertGrants(array_slice($grants,0,-1),$schema,$profile);
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT UPDATE (LAST_IDPAG) ON `'.$schema.'`.`idpag_sequence` TO '.$needle]),$schema,$profile),'legacy allocator');
        }
        if($profile==='ENROLLMENT')denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT UPDATE (PAGAMENT) ON `'.$schema.'`.`inscripcions` TO '.$needle]),$schema,$profile),'payment');
        if($env!=='PROD'){
            $literal=array_map(static fn($s)=>str_replace(str_replace('_','\\_',$schema),$schema,$s),$grants);
            TransitionalDedicatedWebWriter::assertGrants($literal,$schema,$profile,true);
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants($literal,$schema,$profile,false),'wildcard schema');
        }
    }
}
putenv('SIF_ENV=preproduction');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED=0');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=0');
$base=['name'=>'web_pre','host'=>'localhost','user'=>'legacy','password'=>'fake-old'];
check(TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base)===$base,'off changes configuration');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_PRE_ENABLED=1');
denied(static fn()=>TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base),'partial fence');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_PRE_ENABLED=1');
putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
putenv('SIF_TRANSITIONAL_ENROLLMENT_PRE_USER=isolated');
putenv('SIF_TRANSITIONAL_ENROLLMENT_PRE_PASSWORD=fake-new');
check(TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base)['user']==='isolated','dedicated config');
putenv('SIF_TRANSITIONAL_WEB_ALLOCATOR_PRE_USER=isolated');
denied(static fn()=>TransitionalDedicatedWebWriter::settings('ENROLLMENT',$base),'shared writer');
echo "PASS: 42 DEV/PRE/PROD profiles, negative grants, mirrors, gate and credentials\n";
