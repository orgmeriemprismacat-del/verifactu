<?php
declare(strict_types=1);
require dirname(__DIR__).'/LegacyInvoiceReadAuthorization.php';
require dirname(__DIR__).'/LegacyInvoiceMutationAuthorization.php';
require dirname(__DIR__).'/SifAuthenticatedActor.php';
require dirname(__DIR__).'/SifInternalIncidentClient.php';
require dirname(__DIR__).'/SifFactRelationAccess.php';

// Only the academic ACL query is doubled. Real UC-044 boundary and transport constructor run.
final class ConnexioIntranet {
    public function connectarBD():void {}
    public function prepare(string $sql): Uc044AclStatement {return new Uc044AclStatement();}
    public function closeStmt():void {}
}
final class Uc044AclStatement {
    public int $num_rows=1; private mixed $bound;
    public function bind_param(string $type,string &$page):void {}
    public function execute():void {} public function store_result():void {}
    public function bind_result(mixed &$value):void {$this->bound=&$value;}
    public function fetch():void {$this->bound='READ';}
}
final class Uc044User {
    public array $roles=['MAINTAINER'];public bool $edit=true;public bool $read=true;
    public function replaceRols(string $roles):void {$this->roles=$roles===''?[]:explode(',',$roles);}
    public function getUsuari():string {return 'staff-1';} public function getRols():array {return $this->roles;}
    public function tePermisVisualitzacio(string $role):bool {return $role==='READ'?$this->read:$this->edit;}
}
final class Uc044Intra {
    public string $freshRoles='MAINTAINER';
    public function consultaRolsUsuari():string {return $this->freshRoles;}
    public function consultaRolsEdiicio(string $page):string {return 'EDIT';}
}
function check44(bool $ok):void {if(!$ok)throw new RuntimeException('assertion');}
function deny44(callable $call,int $status):void {
    try{$call();}catch(Throwable $e){check44($e->getCode()===$status);return;}throw new RuntimeException('expected denial');
}
putenv('SIF_UC044_READ_ROLES=AUDITOR');putenv('SIF_UC044_WRITE_ROLES=MAINTAINER');
$_SESSION=[];$u=new Uc044User();$i=new Uc044Intra();$passed=0;$failed=0;
$tests=[
 'maintenance_role_and_page_acl'=>function()use($u,$i):void{check44(SifFactRelationAccess::resolve($u,$i,true)['can_write']);},
 'read_does_not_imply_edit'=>function():void{$u=new Uc044User();$i=new Uc044Intra();$i->freshRoles='AUDITOR';check44(!SifFactRelationAccess::resolve($u,$i)['can_write']);deny44(fn()=>SifFactRelationAccess::resolve($u,$i,true),403);},
 'edit_acl_independent_of_maintenance_role'=>function():void{$u=new Uc044User();$u->edit=false;$i=new Uc044Intra();check44(!SifFactRelationAccess::resolve($u,$i)['can_write']);deny44(fn()=>SifFactRelationAccess::resolve($u,$i,true),403);},
 'revoked_roles_refreshed_before_signing'=>function():void{$u=new Uc044User();$i=new Uc044Intra();$i->freshRoles='';deny44(fn()=>SifFactRelationAccess::resolve($u,$i,true),401);},
 'read_acl_is_required'=>function():void{$u=new Uc044User();$u->read=false;deny44(fn()=>SifFactRelationAccess::resolve($u,new Uc044Intra()),403);},
 'csrf_valid_and_expired'=>function():void{$_SESSION=[];$t=SifFactRelationAccess::token();SifFactRelationAccess::assertCsrf(['HTTP_X_CSRF_TOKEN'=>$t]);$_SESSION['uc044_csrf_at']=time()-7201;deny44(fn()=>SifFactRelationAccess::assertCsrf(['HTTP_X_CSRF_TOKEN'=>$t]),403);},
 'csrf_missing_denied'=>function():void{$_SESSION=[];deny44(fn()=>SifFactRelationAccess::assertCsrf([]),403);},
 'same_origin_required'=>function():void{putenv('INTRANET_ALLOWED_ORIGINS=https://intranet.prisma.cat');$_SERVER=[];deny44(fn()=>LegacyInvoiceMutationAuthorization::assertSameOrigin(),403);$_SERVER=['HTTP_ORIGIN'=>'https://alien.invalid','HTTP_X_REQUESTED_WITH'=>'XMLHttpRequest'];deny44(fn()=>LegacyInvoiceMutationAuthorization::assertSameOrigin(),403);$_SERVER['HTTP_ORIGIN']='https://intranet.prisma.cat';LegacyInvoiceMutationAuthorization::assertSameOrigin();},
 'signed_transport_same_environment'=>function():void{putenv('SIF_ENV=development');putenv('SIF_INTERNAL_API_KEY_ID=fixture');putenv('SIF_INTERNAL_API_SECRET='.str_repeat('x',32));putenv('SIF_UC044_API_URL=https://pay-dev.prisma.cat/api/fact-relations/manage.php');check44(SifFactRelationAccess::client() instanceof SifInternalIncidentClient);},
 'signed_transport_rejects_cross_environment'=>function():void{putenv('SIF_ENV=development');putenv('SIF_UC044_API_URL=https://pay.prisma.cat/api/fact-relations/manage.php');try{SifFactRelationAccess::client();}catch(RuntimeException $e){return;}throw new RuntimeException('cross environment accepted');},
 'pending_storage_isolated_by_actor_environment_and_api_url'=>function():void{
    putenv('SIF_ENV=development');
    putenv('SIF_UC044_API_URL=https://pay-dev.prisma.cat/api/fact-relations/manage.php');
    $dev=SifFactRelationAccess::storageScopeHash('staff-1');
    check44(preg_match('/^[a-f0-9]{64}$/D',$dev)===1);
    check44($dev!==SifFactRelationAccess::storageScopeHash('staff-2'));
    putenv('SIF_UC044_API_URL=https://pay-pre.prisma.cat/api/fact-relations/manage.php');
    check44($dev!==SifFactRelationAccess::storageScopeHash('staff-1'));
    putenv('SIF_UC044_API_URL=https://pay-dev.prisma.cat/api/fact-relations/manage.php');
    putenv('SIF_ENV=preproduction');
    check44($dev!==SifFactRelationAccess::storageScopeHash('staff-1'));
    putenv('SIF_ENV=development');
    check44($dev===SifFactRelationAccess::storageScopeHash('staff-1'));
 },
 'ui_disabled_by_default'=>function():void{putenv('SIF_UC044_UI_ENABLED');check44(!SifFactRelationAccess::enabled());},
];
foreach($tests as $name=>$f){try{$f();$passed++;echo '[PASS] '.$name.PHP_EOL;}catch(Throwable $e){$failed++;echo '[FAIL] '.$name.': '.$e->getMessage().PHP_EOL;}}
echo json_encode(['suite'=>'UC044_INTRANET_ACCESS_NO_DB','passed'=>$passed,'failed'=>$failed,'http_executed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===0?0:1);
