<?php
declare(strict_types=1);
// No DB, no production calls: exercise the exact cutover policy used by the engine.
define('PRISMA_BATCH_PRIVATE',true);
require __DIR__.'/../engine.php';
function requireBlocked(callable $f,string $code):void{
    try{$f();}catch(DomainException $e){guard($e->getMessage()===$code,'UNEXPECTED_REJECTION');return;}
    throw new Exception('Expected rejection');
}
$pin=['server'=>'11111111-2222-3333-4444-555555555555','account'=>'test@fixture'];
$c=['migration_scope'=>'INITIAL_DOCUMENTS','pins'=>array_fill_keys(['gestio','web','factures'],$pin),
    'release'=>str_repeat('a',40),'snapshot'=>str_repeat('b',64),'backup'=>'','request'=>['kind'=>'INITIAL_DOCUMENTS']];
$cut=['backup_waived'=>true,'frozen'=>true,'writers_stopped'=>true,'expires'=>time()+600];
$dir=sys_get_temp_dir().'/cutover-'.bin2hex(random_bytes(6));
mkdir($dir,0700);
try{
    requireBlocked(fn()=>prodCutoverPolicy($c,$dir),'BACKUP_OR_WAIVER');
    $cfg=['cutover'=>$cut]+$c;
    $w=prodCutoverPolicy($cfg,$dir);
    guard($w['policy']==='BACKUP_WAIVED'&&$w['waiver']===$cut&&strlen($w['binding'])===64&&!isset($w['receipt']),'WAIVER');
    prodCheckCutover($w,$cfg);
    $web=['migration_scope'=>'INITIAL_WEB','request'=>['kind'=>'INITIAL_WEB','table'=>'inscripcions','catalogue_mode'=>'PREIMPORTED_READ_ONLY']]+$cfg;
    prodCheckCutover(prodCutoverPolicy($web,$dir),$web);
    requireBlocked(fn()=>prodCutoverPolicy(['request'=>['kind'=>'INITIAL_WEB','table'=>'cursos','catalogue_mode'=>'PREIMPORTED_READ_ONLY']]+$web,$dir),'BACKUP_OR_WAIVER');
    requireBlocked(fn()=>prodCutoverPolicy(['request'=>['kind'=>'INITIAL_WEB','table'=>'inscripcions']]+$web,$dir),'BACKUP_OR_WAIVER');
    guard(prodCutoverPolicy($web,$dir)['binding']!==$w['binding'],'SCOPE_BINDING');
    requireBlocked(fn()=>prodCheckCutover($w,$web),'CUTOVER_CHANGED');
    foreach(['DEV','DOCUMENTS','WEB','CHECK',null] as $scope)
        requireBlocked(fn()=>prodCutoverPolicy(['migration_scope'=>$scope]+$cfg,$dir),'BACKUP_OR_WAIVER');
    requireBlocked(fn()=>prodCutoverPolicy(['cutover'=>['backup_waived'=>false]+$cut]+$cfg,$dir),'BACKUP_OR_WAIVER');
    foreach(['frozen'=>false,'writers_stopped'=>false,'expires'=>time()-1,'expires'=>time()+86401,'expires'=>(string)(time()+600)] as $key=>$v)
        requireBlocked(fn()=>prodCutoverPolicy(['cutover'=>[$key=>$v]+$cut]+$cfg,$dir),'CUTOVER_NOT_FROZEN');
    foreach(['release'=>str_repeat('c',40),'snapshot'=>str_repeat('d',64),'pins'=>['web'=>['server'=>'changed']],
        'cutover'=>['expires'=>$cut['expires']+1]+$cut] as $key=>$v){
        $changed=[$key=>$v]+$cfg;
        guard(prodCutoverPolicy($changed,$dir)['binding']!==$w['binding'],'WAIVER_PLAN_BINDING');
        requireBlocked(fn()=>prodCheckCutover($w,$changed),'CUTOVER_CHANGED');
    }
    requireBlocked(fn()=>prodCheckCutover($w,['cutover'=>['expires'=>time()-1]+$cut]+$cfg),'CUTOVER_NOT_FROZEN');
    requireBlocked(fn()=>prodCutoverPolicy(['backup'=>'not-a-hash']+$cfg,$dir),'PROOF_FORMAT');
    requireBlocked(fn()=>prodCutoverPolicy(['backup'=>str_repeat('e',64)]+$cfg,$dir),'PROOF_MISSING');
    // The verified backup branch remains the existing strict policy and identity.
    $b=['environment'=>'production','phase'=>'OFFLINE_BEFORE_OPEN','pins'=>$c['pins'],'release'=>$c['release'],
        'snapshot'=>$c['snapshot'],'restore_tested'=>true,'frozen'=>true,'writers_stopped'=>true,'expires'=>time()+600,
        'copies'=>array_fill_keys(['gestio','web','factures','files','config'],str_repeat('e',64)),
        'old_intranet'=>['database'=>'gestio','files_and_config_included'=>true]];
    $writeProof=static function(array $proof)use($dir):string{
        $data=json_encode($proof,JSON_THROW_ON_ERROR);$hash=hash('sha256',$data);file_put_contents($dir.'/'.$hash,$data);return $hash;
    };
    $hash=$writeProof($b);$verified=['backup'=>$hash]+$cfg;
    $v=prodCutoverPolicy($verified,$dir);guard($v['policy']==='BACKUP_VERIFIED'&&$v['binding']===$hash&&$v['receipt']===$b,'ORIGINAL_BACKUP');
    prodCheckCutover($v,$verified);
    requireBlocked(fn()=>prodCutoverPolicy(['backup'=>$writeProof(['restore_tested'=>false]+$b)]+$cfg,$dir),'BACKUP_OR_FREEZE');
    requireBlocked(fn()=>prodCutoverPolicy(['backup'=>$writeProof(['copies'=>[]]+$b)]+$cfg,$dir),'BACKUP_HASH');
    // Canonical plan and approval cannot be interchanged between policies.
    $plan=static fn(array $p):string=>prodHash(['production-batch-v5',$p['binding'],['kind'=>'INITIAL_DOCUMENTS'],$c['pins'],$c['release'],$c['snapshot'],prodRoles($c)]);
    $preview=['mode'=>'preview','plan'=>$plan($w),'time'=>time(),'results'=>[1]];
    prodApproval($preview,$plan($w));requireBlocked(fn()=>prodApproval($preview,$plan($v)),'STALE_PREVIEW');
    echo "Explicit initial cutover waiver, scope, freeze, expiry, binding and verified backup regression OK\n";
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);restore_error_handler();}
