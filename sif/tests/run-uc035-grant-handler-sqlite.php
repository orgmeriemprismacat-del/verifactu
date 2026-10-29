<?php

declare(strict_types=1);

/** Actual signed management -> grant-scoped read -> revoke path, synthetic SQLite only. */
define('UC035_GRANT_FIXTURES_ONLY', true);
require __DIR__ . '/run-uc035-grant-consumer-sqlite.php';

use Prisma\Sif\Service\FiscalAuditGrantQueryHandler;
use Prisma\Sif\Service\FiscalAuditQueryHandler;

function ughFixture(): array
{
    [$db, $access, $config] = ugFixture();
    // The original read fixture omits the journal ID because it never pages
    // journal rows. Match the canonical audit table's exact integer key here.
    $sql = $db->query("SELECT sql FROM sqlite_master WHERE name='sif_audit_event'")->fetchColumn();
    $db->exec('DROP TABLE sif_audit_event');
    $db->exec(str_replace('UUID_EVENT TEXT PRIMARY KEY',
        'ID INTEGER PRIMARY KEY AUTOINCREMENT, UUID_EVENT TEXT NOT NULL UNIQUE', $sql));
    $config['uc035']['grant_manage_roles'] = ['AUDITOR_FISCAL'];
    $config['uc035']['grant_max_ttl_seconds'] = '7200';
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $input = ['action' => 'create', 'beneficiary_actor_id' => 'Temporary auditor',
        'invoice_uuids' => [UC035_OTHER], 'valid_from' => $now->modify('-1 minute')->format('Y-m-d\TH:i:s\Z'),
        'valid_until' => $now->modify('+1 hour')->format('Y-m-d\TH:i:s\Z'), 'can_export' => true,
        'reason' => 'Synthetic signed audit', 'beneficiary_identity' => [
            'source' => 'INTRANET_ACCOUNT', 'actor_id' => 'Temporary auditor', 'roles' => ['AUDITOR_TEMPORAL']]];
    return [$db, $access, $config, $input];
}

function ughCommand(PDO $db, array $config, array $input, array $headers = []): array
{
    $body = uwJson($input);
    return (new FiscalAuditGrantQueryHandler())->handle($db, $config,
        uc035Signed($body, $headers, FiscalAuditGrantQueryHandler::SIGNED_PATH), $body)['data'];
}

function ughRead(PDO $db, array $config, array $input, array $access): array
{
    $body = uwJson($input + ['access' => $access]);
    $server = uc035Signed($body, ['HTTP_X_SIF_ACTOR_ID' => 'Temporary auditor',
        'HTTP_X_SIF_ACTOR_ROLES' => 'AUDITOR_TEMPORAL']);
    return (new FiscalAuditQueryHandler())->handle($db, $config, $server, $body)['data'];
}

uc035Test('Signed lifecycle creates an independently approved token, reads/exports, reports activity and revokes', function (): void {
    [$db,,$config,$input] = ughFixture();
    $before = uwBusinessDigest($db);
    $created = ughCommand($db,$config,$input);
    uc035Same('uc035.grant.v1',$created['contract_version']);
    uc035Same('create',$created['operation']);
    uc035Same('Synthetic auditor',$created['grant']['granted_by']);
    uc035Same(43,strlen($created['token']));
    $access = ['grant_id'=>$created['grant']['grant_id'],'token'=>$created['token']];
    $data = ughRead($db,$config,['action'=>'search','limit'=>1],$access);
    uc035Same(['2'],uwIds($data['records']));
    $export = ughRead($db,$config,['action'=>'export',
        'query'=>['action'=>'record','record_id'=>'2'],'reason'=>'Synthetic authorized export'],$access);
    $file = json_decode($export['export']['content'],true,64,JSON_THROW_ON_ERROR);
    uc035Same('Synthetic auditor',$file['metadata']['authorized_by']);
    $listed = ughCommand($db,$config,['action'=>'list','beneficiary_actor_id'=>'Temporary auditor']);
    uwCheck(!str_contains(uwJson($listed),$access['token']),'List must not replay a credential');
    $activity = ughCommand($db,$config,['action'=>'activity','grant_id'=>$access['grant_id'],'limit'=>100]);
    uc035Same(['CREATE_FISCAL_AUDIT_GRANT','SEARCH_FISCAL_RECORDS','EXPORT_FISCAL_QUERY'],
        array_column($activity['events'],'action'));
    $revoked = ughCommand($db,$config,['action'=>'revoke','grant_id'=>$access['grant_id'],
        'expected_version'=>'1','reason'=>'Synthetic audit concluded']);
    uc035Same('2',$revoked['grant']['version']);
    uc035Error(403,fn()=>ughRead($db,$config,['action'=>'history','uuid_factura'=>UC035_OTHER],$access));
    $after = ughCommand($db,$config,['action'=>'activity','grant_id'=>$access['grant_id'],'limit'=>100]);
    uc035Same('DENIED',$after['events'][array_key_last($after['events'])]['result']);
    ugNoCredentialLeak($db,[$data,$export,$listed,$activity,$revoked,$after],$access);
    uc035Same($before,uwBusinessDigest($db));
});

$invalidAssertions = [
    'absent'=>null, 'scalar'=>true, 'source'=>['source'=>'BROWSER','actor_id'=>'Temporary auditor','roles'=>['AUDITOR_TEMPORAL']],
    'identity'=>['source'=>'INTRANET_ACCOUNT','actor_id'=>'Other account','roles'=>['AUDITOR_TEMPORAL']],
    'empty roles'=>['source'=>'INTRANET_ACCOUNT','actor_id'=>'Temporary auditor','roles'=>[]],
    'numeric role'=>['source'=>'INTRANET_ACCOUNT','actor_id'=>'Temporary auditor','roles'=>[1]],
    'extra field'=>['source'=>'INTRANET_ACCOUNT','actor_id'=>'Temporary auditor','roles'=>['AUDITOR_TEMPORAL'],'verified'=>true],
    'control character'=>['source'=>'INTRANET_ACCOUNT','actor_id'=>'Temporary auditor','roles'=>["AUDITOR_TEMPORAL\n"]],
];
foreach ($invalidAssertions as $name=>$assertion) {
    uc035Test('Authenticated management rejects and audits beneficiary assertion '.$name,function()use($assertion):void{
        [$db,,$config,$input]=ughFixture();
        $input['beneficiary_identity']=$assertion;
        uc035Error(422,fn()=>ughCommand($db,$config,$input));
        uc035Same(1,uc035Count($db,'fiscal_audit_grant'));
        uc035Same('INVALID_REQUEST',$db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
    });
}

uc035Test('A verified account without the configured auditor role cannot receive a grant',function():void{
    [$db,,$config,$input]=ughFixture();$input['beneficiary_identity']['roles']=['STUDENT'];
    uc035Error(403,fn()=>ughCommand($db,$config,$input));
    uc035Same(1,uc035Count($db,'fiscal_audit_grant'));
    uc035Same('DENIED',$db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
});
uc035Test('An empty auditor allowlist denies grant creation despite a valid account assertion',function():void{
    [$db,,$config,$input]=ughFixture();$config['uc035']['auditor_read_roles']=[];
    uc035Error(403,fn()=>ughCommand($db,$config,$input));
    uc035Same(1,uc035Count($db,'fiscal_audit_grant'));
});
uc035Test('The grant management signed path is not interchangeable with the read path',function():void{
    [$db,,$config,$input]=ughFixture();$body=uwJson($input);
    uc035Error(401,fn()=>(new FiscalAuditGrantQueryHandler())->handle($db,$config,uc035Signed($body),$body));
    uc035Same(0,uc035Count($db,'internal_api_request'));
});
uc035Test('Tampering with a server beneficiary assertion invalidates the complete HMAC',function():void{
    [$db,,$config,$input]=ughFixture();$body=uwJson($input);
    $server=uc035Signed($body,[],FiscalAuditGrantQueryHandler::SIGNED_PATH);
    $input['beneficiary_identity']['actor_id']='Tampered account';
    uc035Error(401,fn()=>(new FiscalAuditGrantQueryHandler())->handle($db,$config,$server,uwJson($input)));
    uc035Same(0,uc035Count($db,'internal_api_request'));
});
uc035Test('Management cannot run after an ignored replay-journal INSERT',function():void{
    [$db,,$config,$input]=ughFixture();
    $db->exec('CREATE TRIGGER ignored_claim BEFORE INSERT ON internal_api_request BEGIN SELECT RAISE(IGNORE); END');
    uc035Error(503,fn()=>ughCommand($db,$config,$input));
    uc035Same(1,uc035Count($db,'fiscal_audit_grant'));
});
uc035Test('Read credentials cannot be smuggled into management commands',function():void{
    [$db,$access,$config]=ughFixture();
    uc035Error(422,fn()=>ughCommand($db,$config,['action'=>'list','access'=>$access]));
    uc035Same('INVALID_REQUEST',$db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
});
uc035Test('Management method and body bounds reject before authentication',function():void{
    [$db,,$config]=ughFixture();$handler=new FiscalAuditGrantQueryHandler();
    uc035Error(405,fn()=>$handler->handle($db,$config,['REQUEST_METHOD'=>'GET'],'{}'));
    uc035Error(413,fn()=>$handler->handle($db,$config,['REQUEST_METHOD'=>'POST'],str_repeat('x',8193)));
    uc035Same(0,uc035Count($db,'internal_api_request'));
});

echo "UC035 signed grant lifecycle: {$passed} PASS, {$failed} FAIL; synthetic SQLite and trusted-channel assertions only.\n";
exit($failed === 0 ? 0 : 1);
