<?php

declare(strict_types=1);

// Real channel policy, credential store, beneficiary lookup and client. Account
// statements, canonical session bootstrap and HMAC transport are isolated doubles.
$source = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/uc035-grants-channel-' . bin2hex(random_bytes(8));
if (!mkdir($temporary, 0700)) throw new RuntimeException('Cannot prepare channel fixture');
try {
    foreach (['SifFiscalAuditRuntimeGate.php', 'SifFiscalAuditAccess.php', 'SifAuthenticatedActor.php',
        'SifFiscalAuditGrantSession.php', 'SifFiscalAuditBeneficiaryLookup.php', 'SifFiscalAuditGrantClient.php'] as $file) {
        if (!copy($source . '/' . $file, $temporary . '/' . $file)) throw new RuntimeException('Cannot copy source');
    }
    file_put_contents($temporary . '/LegacyInvoiceReadContext.php', <<<'PHP'
<?php
final class GrantFixtureUser {
    public function getUsuari() { return 'canonical-reader'; }
    public function getRols() { return LegacyInvoiceReadContext::$roles; }
}
final class LegacyInvoiceReadContext {
    public static array $roles = ['INTERNAL'];
    public static array $paths = [];
    public static int $persisted = 0;
    public static int $denial = 0;
    public static function open(string $page): array {
        self::$paths[] = $page;
        if (self::$denial) throw new RuntimeException('synthetic denied',self::$denial);
        return [new GrantFixtureUser(),(object)['synthetic'=>true]];
    }
    public static function persist($user,$intranet): void { ++self::$persisted; }
}
PHP);
    file_put_contents($temporary . '/ConnexioIntranet.php', <<<'PHP'
<?php
final class ConnexioIntranet {
    public static array $trace = [];
    public static array $row = ['auditor-account','AUDITOR'];
    public static int $rows = 1;
    public static string $fail = '';
    public function connectarBD(): void { self::$trace[]='connect'; if(self::$fail==='connect')throw new RuntimeException('synthetic database',503); }
    public function prepare(string $sql): object {self::$trace[]=$sql; return new GrantFixtureStatement();}
    public function desconectarBD(): void {self::$trace[]='close';}
}
final class GrantFixtureStatement {
    public int $num_rows;
    private mixed $actor;
    private mixed $roles;
    public function __construct() {$this->num_rows=ConnexioIntranet::$rows;}
    public function bind_param(string $types,string &$actor): bool {ConnexioIntranet::$trace[]=[$types,$actor];return ConnexioIntranet::$fail!=='bind';}
    public function execute(): bool {return ConnexioIntranet::$fail!=='execute';}
    public function store_result(): bool {return ConnexioIntranet::$fail!=='store';}
    public function bind_result(&$actor,&$roles): bool {$this->actor=&$actor;$this->roles=&$roles;return ConnexioIntranet::$fail!=='result';}
    public function fetch(): ?bool {if(ConnexioIntranet::$fail==='fetch')return null;[$this->actor,$this->roles]=ConnexioIntranet::$row;return true;}
}
PHP);
    file_put_contents($temporary . '/SifInternalAeatClient.php', <<<'PHP'
<?php
final class SifInternalAeatClient {
    public static array $constructor=[],$calls=[],$response=[];
    public function __construct(...$args){self::$constructor=$args;}
    public function request(string $actor,array $roles,array $input):array {self::$calls[]=[$actor,$roles,$input];return self::$response;}
}
PHP);
    file_put_contents($temporary . '/invoke.php', <<<'PHP'
<?php
declare(strict_types=1);
ini_set('session.use_cookies','0');session_save_path(__DIR__);session_start();
require __DIR__.'/SifFiscalAuditAccess.php';require __DIR__.'/SifFiscalAuditGrantSession.php';
require __DIR__.'/SifFiscalAuditBeneficiaryLookup.php';require __DIR__.'/SifFiscalAuditGrantClient.php';
$passed=0;
$check=static function(bool $ok,string $message)use(&$passed):void{if(!$ok)throw new RuntimeException($message);++$passed;};
$throws=static function(callable $fn,int $code,string $message)use($check):void{
    try{$fn();throw new LogicException('Expected denial: '.$message);}catch(RuntimeException|InvalidArgumentException $e){$check($e->getCode()===$code,$message);}
};
putenv('SIF_ENV=test');putenv('SIF_UC035_READ_ENABLED=1');putenv('SIF_UC035_GRANTS_ENABLED=0');
putenv('SIF_AEAT_READ_ROLES=INTERNAL');putenv('SIF_UC035_INTERNAL_READ_ROLES=INTERNAL');
putenv('SIF_UC035_AUDITOR_READ_ROLES=AUDITOR');putenv('SIF_UC035_GRANT_MANAGE_ROLES=INTERNAL');
$internal=SifFiscalAuditAccess::open();
$check($internal['can_internal']&&!$internal['can_auditor']&&!$internal['can_manage'],'Internal read remains available with grants OFF');
$throws(fn()=>SifFiscalAuditAccess::open(true),503,'Grants OFF prevents manager bootstrap');
LegacyInvoiceReadContext::$roles=['AUDITOR'];$throws(fn()=>SifFiscalAuditAccess::open(),403,'Auditor denied with grants OFF');
putenv('SIF_UC035_GRANTS_ENABLED=1');$auditor=SifFiscalAuditAccess::open();
$check(!$auditor['can_internal']&&$auditor['can_auditor']&&!$auditor['can_manage'],'Auditor has no AEAT global role and still opens the scoped workspace');
$throws(fn()=>SifFiscalAuditAccess::open(true),403,'Auditor cannot administer grants');
putenv('SIF_AEAT_READ_ROLES=');$check(SifFiscalAuditAccess::open()['can_auditor'],'Auditor does not require any global AEAT role');
putenv('SIF_UC035_AUDITOR_READ_ROLES=');$throws(fn()=>SifFiscalAuditAccess::open(),403,'Empty auditor allowlist denies');
putenv('SIF_UC035_AUDITOR_READ_ROLES=AUDITOR');putenv('SIF_AEAT_READ_ROLES=INTERNAL');
LegacyInvoiceReadContext::$roles=['INTERNAL'];$manager=SifFiscalAuditAccess::open(true);
$check($manager['can_manage'],'Manager requires the same role in all three allowlists');
putenv('SIF_UC035_GRANT_MANAGE_ROLES=MANAGER');LegacyInvoiceReadContext::$roles=['INTERNAL','MANAGER'];
$throws(fn()=>SifFiscalAuditAccess::open(true),403,'Distinct roles cannot satisfy a fragmented triple intersection');
putenv('SIF_UC035_GRANT_MANAGE_ROLES=INTERNAL');putenv('SIF_UC035_INTERNAL_READ_ROLES=');
$throws(fn()=>SifFiscalAuditAccess::open(),403,'Internal list empty never broadens an AEAT reader');
putenv('SIF_UC035_INTERNAL_READ_ROLES=INTERNAL');LegacyInvoiceReadContext::$denial=401;
$throws(fn()=>SifFiscalAuditAccess::open(),401,'Canonical identity denial preserved');LegacyInvoiceReadContext::$denial=0;
$check(array_unique(LegacyInvoiceReadContext::$paths)===['/sif-registres-aeat.php'],'All access uses the canonical menu authorization route');
SifFiscalAuditAccess::persist($manager);$check(LegacyInvoiceReadContext::$persisted===1,'Canonical refreshed context persists');
foreach(['production','preproduction','unknown'] as $env){putenv('SIF_ENV='.$env);$throws(fn()=>SifFiscalAuditAccess::open(),503,'Environment gate: '.$env);}
putenv('SIF_ENV=test');putenv('SIF_UC035_READ_ENABLED=0');$throws(fn()=>SifFiscalAuditAccess::open(),503,'READ OFF closes both scopes');
putenv('SIF_UC035_READ_ENABLED=1');

$grant='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$invoice='bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$credential=['grant_id'=>$grant,'token'=>str_repeat('A',43)];
$check(SifFiscalAuditGrantSession::normalize($credential)===$credential,'Canonical 32-byte base64url credential accepted');
foreach([
    $credential+['actor_id'=>'forged'],['grant_id'=>$grant,'token'=>str_repeat('A',42).'B'],
    ['grant_id'=>$grant,'token'=>str_repeat('A',42)],['grant_id'=>str_replace('-4aaa-','-1aaa-',$grant),'token'=>str_repeat('A',43)],
    ['grant_id'=>$grant,'token'=>null],['grant_id'=>$grant,'token'=>str_repeat('A',43).'\n']
] as $bad)$throws(fn()=>SifFiscalAuditGrantSession::normalize($bad),422,'Malformed or noncanonical credential rejected');
$check(SifFiscalAuditGrantSession::read('canonical-reader')===null,'Empty session has no temporary credential');
SifFiscalAuditGrantSession::block('canonical-reader');
$check(SifFiscalAuditGrantSession::hasSelection('canonical-reader'),'Blocked bind remains visible as a temporary selection');
$check(!str_contains(json_encode($_SESSION),$credential['token']),'Failed/pending bind contains no raw token');
$throws(fn()=>SifFiscalAuditGrantSession::read('canonical-reader'),403,'Failed bind cannot fall back to global internal read');
$throws(fn()=>SifFiscalAuditGrantSession::bind('canonical-reader',$credential,['kind'=>'INTERNAL','grant_id'=>$grant]),502,'Unconfirmed internal response cannot bind a grant');
SifFiscalAuditGrantSession::bind('canonical-reader',$credential,['kind'=>'AUDITOR_GRANT','grant_id'=>$grant]);
$check(SifFiscalAuditGrantSession::read('canonical-reader')===$credential,'Validated credential stays private in session');
$check(SifFiscalAuditGrantSession::read('another-reader')===null&&!SifFiscalAuditGrantSession::hasSelection('canonical-reader'),'Changed canonical actor discards old credential');
SifFiscalAuditGrantSession::block('canonical-reader');SifFiscalAuditGrantSession::clear('canonical-reader');
$check(SifFiscalAuditGrantSession::read('canonical-reader')===null,'Explicit clear removes temporary selection');
$revision=SifFiscalAuditGrantSession::revision('canonical-reader');
$check(preg_match('/^[a-f0-9]{32}$/D',$revision)===1,'Selection revision is a random nonce unrelated to the credential');
SifFiscalAuditGrantSession::beginBind('canonical-reader',$revision);$admitted=SifFiscalAuditGrantSession::revision('canonical-reader');
$check($admitted!==$revision,'Admitting a bind rotates before remote validation');
$throws(fn()=>SifFiscalAuditGrantSession::beginBind('canonical-reader',$revision),409,'Second delayed bind with same revision is rejected');
$check(SifFiscalAuditGrantSession::revision('canonical-reader')===$admitted,'Stale bind does not rotate or overwrite current selection');
SifFiscalAuditGrantSession::bind('canonical-reader',$credential,['kind'=>'AUDITOR_GRANT','grant_id'=>$grant]);
SifFiscalAuditGrantSession::clear('canonical-reader');$cleared=SifFiscalAuditGrantSession::revision('canonical-reader');
$throws(fn()=>SifFiscalAuditGrantSession::beginBind('canonical-reader',$admitted),409,'Clear invalidates binds delayed before session lock');
$check(!SifFiscalAuditGrantSession::hasSelection('canonical-reader')&&$cleared!==$admitted,'Stale bind cannot resurrect a cleared credential');
$throws(fn()=>SifFiscalAuditGrantSession::assertRevisionShape('wrong'),422,'Malformed selection revision rejected');
$check(SifFiscalAuditGrantSession::revision('another-reader')!==$cleared,'A different canonical account gets an unrelated command revision');

$identity=SifFiscalAuditBeneficiaryLookup::find('auditor-account');
$check($identity===['source'=>'INTRANET_ACCOUNT','actor_id'=>'auditor-account','roles'=>['AUDITOR']],'Account identity and roles are read from authority');
$check(ConnexioIntranet::$trace===['connect','SELECT USUARI, ROLS FROM usuaris WHERE USUARI = ?',['s','auditor-account'],'close'],'Prepared SELECT reads only username/roles and closes connection');
foreach([0,2]as $rows){ConnexioIntranet::$rows=$rows;$throws(fn()=>SifFiscalAuditBeneficiaryLookup::find('auditor-account'),403,'Exactly one beneficiary is required');}ConnexioIntranet::$rows=1;
ConnexioIntranet::$row=['AUDITOR-ACCOUNT','AUDITOR'];$throws(fn()=>SifFiscalAuditBeneficiaryLookup::find('auditor-account'),403,'Case-insensitive collation cannot attest a different spelling');
ConnexioIntranet::$row=['auditor-account','INTERNAL'];$throws(fn()=>SifFiscalAuditBeneficiaryLookup::find('auditor-account'),403,'Beneficiary must have refreshed configured auditor role');
ConnexioIntranet::$row=['auditor-account',' auditor |AUDITOR| REVIEW '];$identity=SifFiscalAuditBeneficiaryLookup::find('auditor-account');
$check($identity['roles']===['AUDITOR','REVIEW'],'Canonical roles are trimmed, uppercase and unique');
foreach(['connect','bind','execute','store','result','fetch']as$failure){ConnexioIntranet::$fail=$failure;$throws(fn()=>SifFiscalAuditBeneficiaryLookup::find('auditor-account'),503,'Lookup failure closes without an attestation: '.$failure);}
ConnexioIntranet::$fail='';
$throws(fn()=>SifFiscalAuditBeneficiaryLookup::find("auditor\naccount"),422,'Control characters cannot reach account lookup');
$check(end(ConnexioIntranet::$trace)==='close','Account connection is closed on all statement failures');

$create=['action'=>'create','beneficiary_actor_id'=>'auditor-account','invoice_uuids'=>[$invoice],
    'valid_from'=>'2026-10-28T01:00:00Z','valid_until'=>'2026-10-28T02:00:00Z','can_export'=>false,'reason'=>'Audit'];
$check(SifFiscalAuditGrantClient::normalizeRequest($create)===$create,'Create has an independent closed input grammar');
$check(SifFiscalAuditGrantClient::normalizeRequest(['action'=>'list'])===['action'=>'list','limit'=>25],'List default limit bounded');
$check(SifFiscalAuditGrantClient::normalizeRequest(['action'=>'activity','grant_id'=>$grant,'after_event_id'=>'9007199254740993'])['after_event_id']==='9007199254740993','Activity exact BIGINT cursor retained');
$check(SifFiscalAuditGrantClient::normalizeRequest(['action'=>'revoke','grant_id'=>$grant,'expected_version'=>'9007199254740993','reason'=>'R'])['expected_version']==='9007199254740993','Revocation version remains exact');
$invalid=[$create+['beneficiary_identity'=>$identity],$create+['token'=>str_repeat('A',43)],$create+['actor_id'=>'browser'],
    array_replace($create,['can_export'=>1]),array_replace($create,['invoice_uuids'=>[$invoice,$invoice]]),
    array_replace($create,['invoice_uuids'=>[]]),array_replace($create,['valid_from'=>'2026-02-30T01:00:00Z']),
    array_replace($create,['valid_until'=>'2026-10-28T00:00:00Z']),array_replace($create,['valid_until'=>'2026-10-28T02:00:00+00:00']),
    array_replace($create,['reason'=>"raw\ncontrol"]),array_replace($create,['reason'=>str_repeat('x',241)]),
    ['action'=>'list','limit'=>null],['action'=>'list','limit'=>101],['action'=>'list','limit'=>'25'],
    ['action'=>'revoke','grant_id'=>$grant,'expected_version'=>1,'reason'=>'R'],
    ['action'=>'activity','grant_id'=>$grant,'after_event_id'=>'9223372036854775808'],['action'=>'activity','grant_id'=>$grant,'after_event_id'=>'0'],['action'=>'write']];
foreach($invalid as $bad)$throws(fn()=>SifFiscalAuditGrantClient::normalizeRequest($bad),422,'Untrusted grant field/value rejected');
putenv('SIF_INTERNAL_FISCAL_AUDIT_GRANTS_URL=https://pay.example/api/fiscal-audit-grants/command.php');
$client=new SifFiscalAuditGrantClient();
$check(SifInternalAeatClient::$constructor[0]===getenv('SIF_INTERNAL_FISCAL_AUDIT_GRANTS_URL')&&SifInternalAeatClient::$constructor[1]==='/api/fiscal-audit-grants/command.php','Dedicated fixed signed management route');
$throws(fn()=>$client->request('manager',['INTERNAL'],$create),503,'No HMAC create is sent without account attestation');
$check(SifInternalAeatClient::$calls===[],'Unverified beneficiary never reaches transport');
foreach([401=>502,403=>403,404=>404,409=>409,422=>422,500=>502,503=>503]as$status=>$expected){
    SifInternalAeatClient::$response=['_http_status'=>$status,'ok'=>false,'error'=>'PRIVATE_UPSTREAM'];
    $throws(fn()=>$client->request('manager',['INTERNAL'],['action'=>'list']),$expected,'Generic upstream failure: '.$status);
}
if(isset($argv[1])){
    $fixtures=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
    foreach($fixtures as$name=>$data){
        $input=match($data['operation']){
            'create'=>['action'=>'create']+array_intersect_key($data['grant'],array_flip(['beneficiary_actor_id','invoice_uuids','valid_from','valid_until','can_export','reason'])),
            'list'=>['action'=>'list','limit'=>$data['page']['limit']],
            'activity'=>['action'=>'activity','grant_id'=>$data['grant_id'],'limit'=>$data['page']['limit']],
            'revoke'=>['action'=>'revoke','grant_id'=>$data['grant']['grant_id'],'expected_version'=>'1','reason'=>$data['grant']['revoke_reason']],
        };
        $manager=$data['grant']['granted_by']??'Security approver';
        $attestation=$data['operation']==='create'?['source'=>'INTRANET_ACCOUNT','actor_id'=>$input['beneficiary_actor_id'],'roles'=>['AUDITOR']]:null;
        SifInternalAeatClient::$response=['_http_status'=>200,'ok'=>true,'data'=>$data];
        $reply=$client->request($manager,['INTERNAL'],$input,$attestation);
        $check($reply['data']===$data,'Real lifecycle DTO accepted: '.$name);
        if($name==='create')$check(SifInternalAeatClient::$calls[array_key_last(SifInternalAeatClient::$calls)][2]['beneficiary_identity']===$attestation,'Verified server account attestation is in the signed body');
        $bad=$data;$bad['token_hash']='forbidden';SifInternalAeatClient::$response=['_http_status'=>200,'ok'=>true,'data'=>$bad];
        $throws(fn()=>$client->request($manager,['INTERNAL'],$input,$attestation),502,'Unexpected secret field never escapes management client');
    }
}
session_write_close();$throws(fn()=>SifFiscalAuditGrantSession::clear('canonical-reader'),401,'Credential mutations require an active canonical session');
echo "UC-035 grants channel: {$passed} PASS / 0 FAIL; real policy/store/lookup/client, identity/SQL/transport doubled\n";
PHP);
    $command = [PHP_BINARY, $temporary . '/invoke.php'];
    if (isset($argv[1])) $command[] = $argv[1];
    $process = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot execute fixture');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);
    $code=proc_close($process);
    if($code!==0||$error!=='')throw new RuntimeException('Grant channel fixture failed: '.$output.$error);
    echo $output;
} finally {
    foreach (glob($temporary . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
    rmdir($temporary);
}
