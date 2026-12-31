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
foreach(['web/app/inc/TransitionalDedicatedWebWriter.php','sif/private/checkout-release/inc/TransitionalDedicatedWebWriter.php'] as $path)
    check($hash===hash_file('sha256',$root.'/'.$path),'Mirrors diverged');
$schemaMethod=static function(string $path): string {
    $source=file_get_contents($path);
    preg_match('/public static function schema\(\): string.*?(?=    public static function settings)/s',$source,$match);
    return $match[0]??'';
};
check($schemaMethod($root.'/sif/config/TransitionalDedicatedWebWriter.php')!=='' &&
    $schemaMethod($root.'/sif/config/TransitionalDedicatedWebWriter.php')===$schemaMethod($root.'/intranet/app/TransitionalDedicatedWebWriter.php'),'INTRA schema policy diverged');
$lines=file($root.'/sif/database/permissions/transitional-dedicated-web-writers.sql.example',FILE_IGNORE_NEW_LINES);
foreach([['DEV','web_dev'],['PRE','web_pre'],['PROD','gestio'],['PROD','web']] as [$env,$schema]){
    foreach(TransitionalDedicatedWebWriter::profiles($env) as $profile){
        $needle="'<".$env.'_'.$profile.">'@'<host>'";
        $grants=['GRANT USAGE ON *.* TO '.$needle];
        foreach($lines as $line)if(str_starts_with($line,'-- GRANT ')&&str_contains($line,$needle))$grants[]=substr($line,3,-1);
        if($env==='PROD'&&$schema==='web') $grants=array_map(static fn($v)=>str_replace('`gestio`','`web`',$v),$grants);
        TransitionalDedicatedWebWriter::assertGrants($grants,$schema,$profile);
        if($env==='PROD') denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants($grants,$schema==='web'?'gestio':'web',$profile),'other commercial schema');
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
        if(str_starts_with($profile,'COURSE_CHANGE_')||$profile==='COURSE_TERMS'){
            $table=$profile==='COURSE_TERMS'?'intra_course_terms':'intra_course_change_notice_2007';
            $old=array_map(static fn($v)=>str_replace('`intra_dev`.`'.$table.'`','`web_dev`.`'.$table.'`',$v),$grants);
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants($old,$schema,$profile),'old WEB owner not valid');
            $withoutRead=array_values(array_filter($grants,static fn($v)=>!str_contains($v,'GRANT SELECT ON `intra_dev`.`'.$table.'`')));
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants($withoutRead,$schema,$profile),'missing INTRA table read');
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT SELECT ON `intra_dev`.* TO '.$needle]),$schema,$profile),'broad INTRA read');
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT UPDATE (mail_state) ON `intra_dev`.`other_table` TO '.$needle]),$schema,$profile),'other INTRA write');
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants($grants,'web_pre',$profile),'DEV-only INTRA owner');
        }
        if(str_starts_with($profile,'COURSE_CHANGE_')){
            foreach(['PAGAMENT','A_PAGAR','IDPAG','FACTURA_RELACIONADA'] as $column)
                denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants(array_merge($grants,['GRANT UPDATE ('.$column.') ON `'.$schema.'`.`inscripcions` TO '.$needle]),$schema,$profile),'UC071 money/identity UPDATE');
            denied(static fn()=>TransitionalDedicatedWebWriter::assertGrants($grants,'web_pre',$profile),'UC071 PRE');
        }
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
denied(static fn()=>TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$base),'UC071 PRE gate');
putenv('SIF_ENV=development');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
$dev=['name'=>'web_dev','host'=>'localhost','user'=>'legacy-dev','password'=>'fake-old-dev'];
denied(static fn()=>TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$dev),'UC071 no fallback without fence');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1');
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1');
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER=uc071-intra');
putenv('SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD=fake-uc071-intra');
check(TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$dev)['user']==='uc071-intra','UC071 isolated academic writer');
putenv('SIF_UC071_WEB_WRITE_USER=uc071-intra');
denied(static fn()=>TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$dev),'UC071 reused SIF credentials');
putenv('SIF_UC071_WEB_WRITE_USER');
putenv('SIF_COURSE_TERMS_DEV=1');
TransitionalDedicatedWebWriter::assertPrepared("UPDATE intra_dev.intra_course_terms SET mail_state='REVIEW' WHERE request_key=?", 'COURSE_TERMS');
denied(static fn()=>TransitionalDedicatedWebWriter::assertPrepared("UPDATE intra_course_terms SET mail_state='REVIEW' WHERE request_key=?", 'COURSE_TERMS'),'unqualified terms');
denied(static fn()=>TransitionalDedicatedWebWriter::assertPrepared("UPDATE intra_dev.intra_course_change_notice_2007 SET progress=? WHERE event_id=?", 'COURSE_TERMS'),'terms cannot write notice');
TransitionalDedicatedWebWriter::assertPrepared("UPDATE intra_dev.intra_course_change_notice_2007 SET progress=? WHERE event_id=?", 'COURSE_CHANGE_SIF');
denied(static fn()=>TransitionalDedicatedWebWriter::assertPrepared("UPDATE intra_course_change_notice_2007 SET progress=? WHERE event_id=?", 'COURSE_CHANGE_SIF'),'unqualified notice');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
denied(static fn()=>TransitionalDedicatedWebWriter::assertIndependent('new-terms-account','new-terms-secret','COURSE_TERMS'),'terms dedicated credentials retired');
putenv('SIF_COURSE_TERMS_DEV=0');
denied(static fn()=>TransitionalDedicatedWebWriter::assertIndependent('new-terms-account','new-terms-secret','COURSE_TERMS'),'terms own gate kept');
echo "PASS: environment-scoped profiles, negative grants, mirrors, gate and credentials\n";
