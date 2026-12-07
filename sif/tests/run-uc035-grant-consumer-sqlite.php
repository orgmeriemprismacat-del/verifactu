<?php

declare(strict_types=1);

/**
 * UC035 consumes the actual UC045/059 authority. All tables/data below are
 * disposable SQLite fixtures, not application migrations or real grants.
 * MySQL LOCK IN SHARE MODE/FOR UPDATE ordering remains an environment verification.
 */
if (!defined('UC035_WORKSPACE_FIXTURES_ONLY')) define('UC035_WORKSPACE_FIXTURES_ONLY', true);
require_once __DIR__ . '/run-uc035-workspace-sqlite.php';

use Prisma\Sif\Service\FiscalAuditReadService;
use Prisma\Sif\Service\FiscalAuditWorkspaceService;
use Prisma\Sif\Service\FiscalAuditQueryHandler;
use Prisma\Sif\Service\FiscalAuditGrantService;

function ugConfig(): array
{
    $config = uc035Config();
    $config['uc035']['grants_enabled'] = true;
    $config['uc035']['auditor_read_roles'] = ['AUDITOR_TEMPORAL'];
    $config['uc035']['grant_manage_roles'] = ['AUDITOR_FISCAL'];
    $config['uc035']['grant_max_ttl_seconds'] = 7200;
    return $config;
}

function ugFixture(array $invoices = [UC035_OTHER], bool $canExport = true, ?DateTimeImmutable $grantClock = null): array
{
    $db = uwFixture();
    $db->exec('CREATE TABLE fiscal_audit_grant (
        UUID_GRANT TEXT PRIMARY KEY, TOKEN_HASH TEXT NOT NULL,
        BENEFICIARY_ACTOR_ID TEXT NOT NULL, GRANTED_BY TEXT NOT NULL,
        VALID_FROM TEXT NOT NULL, VALID_UNTIL TEXT NOT NULL, CAN_EXPORT INTEGER NOT NULL,
        REASON TEXT NOT NULL, VERSION INTEGER NOT NULL,
        REVOKED_AT TEXT, REVOKED_BY TEXT, REVOKE_REASON TEXT,
        CREATED_AT TEXT NOT NULL, CREATE_REQUEST_ID TEXT NOT NULL UNIQUE,
        AUTHORIZATION_DIGEST TEXT NOT NULL UNIQUE)');
    $db->exec('CREATE TABLE fiscal_audit_grant_invoice (
        UUID_GRANT TEXT NOT NULL, UUID_FACTURA TEXT NOT NULL,
        PRIMARY KEY(UUID_GRANT,UUID_FACTURA))');
    $now = $grantClock ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $config=ugConfig();
    // This verifier substitutes only the external identity registry. The real
    // lifecycle service validates permissions, scope, dates, persistence and audit.
    $created=(new FiscalAuditGrantService(static fn(string $beneficiary):string=>$beneficiary))
        ->create($db,uc035Actor(['actor_id'=>'Security approver']),[
            'beneficiary_actor_id'=>'Temporary auditor','invoice_uuids'=>$invoices,
            'valid_from'=>$now->modify('-1 hour')->format('Y-m-d\TH:i:s\Z'),
            'valid_until'=>$now->modify('+1 hour')->format('Y-m-d\TH:i:s\Z'),
            'can_export'=>$canExport,'reason'=>'Synthetic scoped audit',
        ],$config,$now);
    $access=['grant_id'=>$created['grant']['grant_id'],'token'=>$created['token']];
    $db->prepared = [];
    return [$db, $access, $config];
}

function ugActor(array $access, array $overrides = []): array
{
    return uc035Actor(array_replace(['actor_id' => 'Temporary auditor', 'roles' => ['AUDITOR_TEMPORAL'],
        'fiscal_audit_access' => $access], $overrides));
}

function ugNoCredentialLeak(PDO $db, mixed $data, array $access): void
{
    $serialized = uwJson($data) . uwJson($db->query('SELECT * FROM sif_audit_event')->fetchAll(PDO::FETCH_ASSOC));
    foreach ([$access['token'], hash('sha256', $access['token']), 'TOKEN_HASH', 'fiscal_audit_access'] as $secret) {
        uwCheck(!str_contains($serialized, $secret), 'Credential leaked into DTO or access journal');
    }
    uwRedacted($data);
}

function ugGrantReference(PDO $db, string $grantId, string $result, bool $authorized): void
{
    $event = $db->query('SELECT * FROM sif_audit_event ORDER BY rowid DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    uc035Same($result, $event['RESULT']);
    $changes = json_decode($event['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR);
    uc035Same($grantId, $changes['fiscal_audit_grant']['grant_id']);
    if ($authorized) {
        uc035Same('1', $changes['fiscal_audit_grant']['version']);
        uwCheck((bool) preg_match('/^[a-f0-9]{64}$/D', $changes['fiscal_audit_grant']['scope_digest']), 'Scope digest absent');
    }
    if ($result === 'READ' && $event['ACTION'] !== 'EXPORT_FISCAL_QUERY') {
        uwCheck(is_array($changes['read_selection']['record_ids'] ?? null), 'Actual record selection is not journaled');
        uwCheck(is_array($changes['read_selection']['invoice_uuids'] ?? null), 'Actual invoice selection is not journaled');
    }
}

function ugNoFiscalQuery(Uc035TestPdo $db): void
{
    foreach ($db->prepared as $sql) {
        uwCheck(!preg_match('/FROM\s+(factura(?:_registres)?|fiscal_queue|aeat_submission_attempt|fiscal_chain_state)\b/i', $sql),
            'Authorization denial reached fiscal records');
    }
}

if (defined('UC035_GRANT_FIXTURES_ONLY') && UC035_GRANT_FIXTURES_ONLY === true) return;

uc035Test('Grant search filters before LIMIT and exposes only the authorized anchor', function (): void {
    [$db,$access,$config] = ugFixture();
    $data = uwQuery($db, ['action'=>'search','limit'=>1], ugActor($access), $config);
    uc035Same(['2'], uwIds($data['records']));
    uc035Same(false, $data['page']['has_more']);
    uc035Same('2', $data['page']['anchor']['record_id']);
    uc035Same('2', $data['page']['anchor']['fiscal_order']);
    uc035Same('AUDITOR_GRANT', $data['scope']['kind']);
    uc035Same(false, $data['scope']['all_invoices']);
    uwCheck(!str_contains(uwJson($data), UC035_INVOICE), 'Unauthorized invoice identity leaked');
    ugGrantReference($db, $access['grant_id'], 'READ', true);
    ugNoCredentialLeak($db, $data, $access);
});

uc035Test('Grant history verifies global neighbours without revealing the global head', function (): void {
    [$db,$access,$config] = ugFixture();
    $data = uwQuery($db, ['action'=>'history','uuid_factura'=>UC035_OTHER], ugActor($access), $config);
    uc035Same(['2'], uwIds($data['records']));
    uc035Same('PASS', $data['records'][0]['integrity']['previous_link']);
    uc035Same(null, $data['chain']['head']);
    uc035Same('AUTHORIZED_INVOICE_AND_GLOBAL_LINKS', $data['chain']['scope']);
    uc035Same(false, $data['chain']['full_chain_verified']);
    uwCheck(!str_contains(uwJson($data), UC035_INVOICE), 'Neighbour identity leaked');
    ugNoCredentialLeak($db, $data, $access);
});

uc035Test('An unrelated damaged global head does not become a false scoped-chain failure', function (): void {
    [$db,$access,$config] = ugFixture();
    $db->exec("UPDATE fiscal_chain_state SET LAST_HASH='PRIVATE_UNRELATED_HEAD'");
    $data = uwQuery($db,['action'=>'history','uuid_factura'=>UC035_OTHER],ugActor($access),$config);
    uc035Same('PASS',$data['chain']['status']);
    uc035Same(null,$data['chain']['head']);
    uc035Same([],$data['chain']['issues']);
    uc035Same(false,$data['chain']['full_chain_verified']);
    ugNoCredentialLeak($db,$data,$access);
});

uc035Test('A damaged predecessor still fails the authorized record link without exposing its identity', function (): void {
    [$db,$access,$config] = ugFixture();
    $db->exec("UPDATE factura_registres SET HASH_FACT='PRIVATE_FOREIGN_PREDECESSOR' WHERE ID=1");
    $data = uwQuery($db,['action'=>'history','uuid_factura'=>UC035_OTHER],ugActor($access),$config);
    uc035Same('FAIL',$data['chain']['status']);
    uc035Same('FAIL',$data['records'][0]['integrity']['previous_link']);
    uwCheck(!str_contains(uwJson($data),UC035_INVOICE),'Foreign predecessor identity leaked');
    ugNoCredentialLeak($db,$data,$access);
});

uc035Test('Grant detail enforces SQL scope and retains redacted technical evidence', function (): void {
    [$db,$access,$config] = ugFixture();
    $data = uwQuery($db, ['action'=>'record','record_id'=>'2'], ugActor($access), $config);
    uc035Same('2', $data['record']['ID']);
    uc035Same(null, $data['chain']['head']);
    uc035Same('uc035.evidence.v1', $data['technical']['contract_version']);
    uc035Same(['2'], uwIds($data['queues']['items']));
    uwCheck(!str_contains(uwJson($data), UC035_INVOICE), 'Foreign identity in evidence');
    ugNoCredentialLeak($db, $data, $access);
});

uc035Test('Grant export cites the actual approving actor and contains no credential or cursor', function (): void {
    [$db,$access,$config] = ugFixture();
    $data = uwQuery($db, ['action'=>'export','query'=>['action'=>'history','uuid_factura'=>UC035_OTHER],
        'reason'=>'Review the authorized invoice'], ugActor($access), $config);
    $file = json_decode($data['export']['content'], true, 64, JSON_THROW_ON_ERROR);
    uc035Same('Security approver', $file['metadata']['authorized_by']);
    uc035Same('TEMPORARY_AUDITOR_GRANT', $file['metadata']['authorization_basis']);
    uc035Same('Temporary auditor', $file['metadata']['actor_id']);
    uc035Same(['2'], $file['metadata']['selection']['record_ids']);
    uc035Same(hash('sha256',$data['export']['content']),$data['export']['sha256']);
    uc035Same(strlen($data['export']['content']),$data['export']['bytes']);
    uc035Same(null, $file['data']['chain']['head']);
    uwNoCursorKeys($file);
    ugNoCredentialLeak($db,$data,$access);
    ugGrantReference($db,$access['grant_id'],'READ',true);
});

uc035Test('Read-only grant rejects export before any fiscal query and records the denial', function (): void {
    [$db,$access,$config] = ugFixture([UC035_OTHER], false);
    uwFailure($db, 403, ['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review'], ugActor($access), $config);
    ugNoFiscalQuery($db);
    ugGrantReference($db,$access['grant_id'],'DENIED',true);
    ugNoCredentialLeak($db,[],$access);
});

foreach (['search','history'] as $action) {
    uc035Test('Grant ' . $action . ' rejects an explicitly unauthorized invoice before a snapshot', function () use ($action): void {
        [$db,$access,$config] = ugFixture();
        $request = $action === 'history' ? ['action'=>$action,'uuid_factura'=>UC035_INVOICE]
            : ['action'=>$action,'filters'=>['uuid_factura'=>UC035_INVOICE]];
        uwFailure($db,403,$request,ugActor($access),$config);
        ugNoFiscalQuery($db);
        ugGrantReference($db,$access['grant_id'],'DENIED',true);
    });
}

uc035Test('Unauthorized and nonexistent exact record reads are indistinguishable', function (): void {
    [$db,$access,$config] = ugFixture();
    foreach (['1','9999'] as $id) uwFailure($db,404,['action'=>'record','record_id'=>$id],ugActor($access),$config);
    $data = uwQuery($db,['action'=>'search','filters'=>['record_id'=>'1']],ugActor($access),$config);
    uc035Same([],$data['records']);
});

uc035Test('Partial grant cannot verify the global chain through the direct service', function (): void {
    [$db,$access,$config] = ugFixture();
    uwFailure($db,403,['action'=>'chain'],ugActor($access),$config);
    ugNoFiscalQuery($db);
    ugGrantReference($db,$access['grant_id'],'DENIED',true);
});

uc035Test('Legacy v1 history consumes the same live scope and removes the global head', function (): void {
    [$db,$access,$config] = ugFixture();
    $before = uwBusinessDigest($db);
    $data = (new FiscalAuditReadService())->history($db,ugActor($access),['uuid_factura'=>UC035_OTHER],$config);
    uc035Same(['2'],uwIds($data['records']));
    uc035Same(null,$data['chain']['head']);
    uc035Same('AUDITOR_GRANT',$data['scope']['kind']);
    uc035Same($before,uwBusinessDigest($db));
    uc035Same(2,$db->commits);
    ugGrantReference($db,$access['grant_id'],'READ',true);
    ugNoCredentialLeak($db,$data,$access);
    $db->prepared=[];
    uc035Error(403,fn()=>(new FiscalAuditReadService())->history($db,ugActor($access),['uuid_factura'=>UC035_INVOICE],$config));
    ugNoFiscalQuery($db);
    uc035Same(3,uc035Count($db,'sif_audit_event'));
});

uc035Test('Every paginated read rechecks the authority and preserves a bounded grant scope', function (): void {
    [$db,$access,$config] = ugFixture([UC035_INVOICE]);
    $request = ['action'=>'search','limit'=>1];
    $ids=[];
    do {
        $data=uwQuery($db,$request,ugActor($access),$config);
        $ids=array_merge($ids,uwIds($data['records']));
        if ($data['page']['next_cursor']!==null) {
            $request['cursor']=$data['page']['next_cursor'];
            $encoded=explode('.',$request['cursor'])[0];
            $state=base64_decode(strtr($encoded,'-_','+/'),true);
            uwCheck(is_string($state) && !str_contains($state,$access['token']),'Cursor contains grant credential');
            uwCheck(!str_contains($state,UC035_OTHER),'Cursor contains unauthorized invoice');
        }
    } while ($data['page']['has_more']);
    uc035Same(['1','3','4'],$ids);
    $grantReads=array_filter($db->prepared,fn($sql)=>str_contains($sql,'FROM fiscal_audit_grant\n') || str_contains($sql,'FROM fiscal_audit_grant' . "\n"));
    uwCheck(count($grantReads)>=6,'Each page must revalidate before and after reading');
});

foreach (['actor','version','scope','export_permission','grant_id'] as $change) {
    uc035Test('Continuation cannot survive changed grant binding: ' . $change, function () use ($change): void {
        [$db,$access,$config]=ugFixture([UC035_INVOICE]);
        $first=uwQuery($db,['action'=>'search','limit'=>1],ugActor($access),$config);
        $actor=ugActor($access);
        if($change==='actor') $actor['actor_id']='Other auditor';
        elseif($change==='version') $db->exec('UPDATE fiscal_audit_grant SET VERSION=2');
        elseif($change==='scope') $db->prepare('INSERT INTO fiscal_audit_grant_invoice VALUES (?,?)')->execute([$access['grant_id'],UC035_OTHER]);
        elseif($change==='export_permission') $db->exec('UPDATE fiscal_audit_grant SET CAN_EXPORT=0');
        else {
            $replacement=uc035Uuid();
            $db->prepare('UPDATE fiscal_audit_grant SET UUID_GRANT=?')->execute([$replacement]);
            $db->prepare('UPDATE fiscal_audit_grant_invoice SET UUID_GRANT=?')->execute([$replacement]);
            $actor['fiscal_audit_access']['grant_id']=$replacement;
        }
        $status=$change==='actor'?403:(in_array($change,['scope','export_permission'],true)?503:422);
        uwFailure($db,$status,['action'=>'search','limit'=>1,'cursor'=>$first['page']['next_cursor']],$actor,$config);
    });
}

foreach (['revoked','expired','not_yet_valid','deleted','wrong_token','empty_scope','wrong_beneficiary'] as $change) {
    uc035Test('An issued cursor is blocked by current grant state or corrupted fields: ' . $change, function () use ($change): void {
        [$db,$access,$config]=ugFixture([UC035_INVOICE]);
        $first=uwQuery($db,['action'=>'search','limit'=>1],ugActor($access),$config);
        if($change==='revoked') $db->exec("UPDATE fiscal_audit_grant SET REVOKED_AT='2020-01-01 00:00:00',REVOKED_BY='Security approver',REVOKE_REASON='Closed',VERSION=2");
        elseif($change==='expired') $db->exec("UPDATE fiscal_audit_grant SET VALID_FROM='2019-01-01 00:00:00',VALID_UNTIL='2020-01-01 00:00:00'");
        elseif($change==='not_yet_valid') $db->exec("UPDATE fiscal_audit_grant SET VALID_FROM='2099-01-01 00:00:00',VALID_UNTIL='2099-01-02 00:00:00'");
        elseif($change==='deleted') $db->exec('DELETE FROM fiscal_audit_grant');
        elseif($change==='empty_scope') $db->exec('DELETE FROM fiscal_audit_grant_invoice');
        elseif($change==='wrong_beneficiary') $db->exec("UPDATE fiscal_audit_grant SET BENEFICIARY_ACTOR_ID='Other auditor'");
        else $access['token']=rtrim(strtr(base64_encode(str_repeat('X',32)),'+/','-_'),'=');
        $db->prepared=[];
        $corrupt=in_array($change,['expired','not_yet_valid','empty_scope','wrong_beneficiary'],true);
        uwFailure($db,$corrupt?503:403,['action'=>'search','limit'=>1,'cursor'=>$first['page']['next_cursor']],ugActor($access),$config);
        ugNoFiscalQuery($db);
        if(!$corrupt) ugGrantReference($db,$access['grant_id'],'DENIED',false);
        ugNoCredentialLeak($db,[],$access);
    });
}

uc035Test('Explicit invalid grant never falls back to the same actor internal global role', function (): void {
    [$db,$access,$config]=ugFixture();
    $access['token']=rtrim(strtr(base64_encode(str_repeat('X',32)),'+/','-_'),'=');
    uwFailure($db,403,['action'=>'search'],ugActor($access,['roles'=>['AUDITOR_TEMPORAL','AUDITOR_FISCAL']]),$config);
    ugNoFiscalQuery($db);
});

foreach (['expired'=>'-2 hours','not_yet_valid'=>'+2 hours'] as $state=>$offset) {
    uc035Test('A correctly persisted ' . $state . ' grant denies actual read and export without a worker', function () use($offset):void {
        $clock=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->modify($offset);
        [$db,$access,$config]=ugFixture([UC035_OTHER],true,$clock);
        uwFailure($db,403,['action'=>'search'],ugActor($access),$config);
        uwFailure($db,403,['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review'],ugActor($access),$config);
        ugNoFiscalQuery($db);
        ugGrantReference($db,$access['grant_id'],'DENIED',false);
        ugNoCredentialLeak($db,[],$access);
    });
}

foreach ([null,[],['grant_id'=>'invalid','token'=>'PRIVATE_INJECTED_TOKEN']] as $invalid) {
    uc035Test('Explicit malformed grant credential cannot enable internal-role fallback ' . get_debug_type($invalid), function () use ($invalid): void {
        [$db,$access,$config]=ugFixture();
        $actor=ugActor($access,['roles'=>['AUDITOR_TEMPORAL','AUDITOR_FISCAL'],'fiscal_audit_access'=>$invalid]);
        uwFailure($db,422,['action'=>'search'],$actor,$config);
        ugNoFiscalQuery($db);
        uwCheck(!str_contains(uwJson($db->query('SELECT * FROM sif_audit_event')->fetchAll(PDO::FETCH_ASSOC)),'PRIVATE_'),'Raw credential in denial');
    });
}

uc035Test('A temporal role without a credential never inherits global AEAT read access', function (): void {
    [$db,$access,$config]=ugFixture();
    $actor=ugActor($access);unset($actor['fiscal_audit_access']);
    $config['aeat']['read_roles'][]='AUDITOR_TEMPORAL';
    uwFailure($db,403,['action'=>'search'],$actor,$config);
    ugNoFiscalQuery($db);
});

uc035Test('Configured temporal role is independent of the global internal read allowlist', function (): void {
    [$db,$access,$config]=ugFixture();
    $config['aeat']['read_roles']=[];$config['uc035']['internal_read_roles']=[];
    $data=uwQuery($db,['action'=>'search'],ugActor($access),$config);
    uc035Same(['2'],uwIds($data['records']));
});

foreach ([[],['UNRELATED_ROLE']] as $roles) {
    uc035Test('Unconfigured temporal role denies the credential before fiscal reading ' . uwJson($roles), function () use ($roles): void {
        [$db,$access,$config]=ugFixture();$config['uc035']['auditor_read_roles']=$roles;
        uwFailure($db,403,['action'=>'search'],ugActor($access),$config);
        ugNoFiscalQuery($db);
        ugGrantReference($db,$access['grant_id'],'DENIED',false);
    });
}

foreach (['prepare_false','execute_false','fetch_error'] as $fault) {
    uc035Test('Unavailable grant authority fails closed: ' . $fault, function () use ($fault): void {
        [$db,$access,$config]=ugFixture();$db->fault=$fault;$db->target='FROM fiscal_audit_grant';
        uwFailure($db,503,['action'=>'search'],ugActor($access),$config);
        ugNoFiscalQuery($db);
    });
}

uc035Test('Missing grant schema cannot fall back to unrestricted reading', function (): void {
    [$db,$access,$config]=ugFixture();$db->exec('DROP TABLE fiscal_audit_grant');
    uwFailure($db,503,['action'=>'search'],ugActor($access),$config);
    ugNoFiscalQuery($db);
});

uc035Test('Disabled temporary-grant feature cannot fall back to an internal role', function (): void {
    [$db,$access,$config]=ugFixture();
    $config['uc035']['grants_enabled']=false;
    uwFailure($db,503,['action'=>'search'],ugActor($access,['roles'=>['AUDITOR_TEMPORAL','AUDITOR_FISCAL']]),$config);
    ugNoFiscalQuery($db);
});

foreach (['search','export'] as $operation) {
    uc035Test('Ignored access audit blocks temporary-grant ' . $operation, function () use ($operation): void {
        [$db,$access,$config]=ugFixture();
        $db->exec('CREATE TRIGGER ignored_audit BEFORE INSERT ON sif_audit_event BEGIN SELECT RAISE(IGNORE); END');
        $input=$operation==='export'?['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review']:['action'=>'search'];
        uwFailure($db,503,$input,ugActor($access),$config);
    });
}

foreach (['commit_false','commit_throw','commit_unclosed'] as $fault) {
    uc035Test('Grant-bound result waits for durable access audit commit: ' . $fault, function () use ($fault): void {
        [$db,$access,$config]=ugFixture();$db->fault=$fault;
        uwFailure($db,503,['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review'],ugActor($access),$config);
    });
}

uc035Test('The same transaction rechecks a grant before releasing data after a changed authority', function (): void {
    [$db,$access,$config]=ugFixture();
    $probe=(object)['entered'=>false];
    uc035Error(403,fn()=>(new FiscalAuditReadService())->read($db,ugActor($access),$config,'search',
        function(array $context) use($db,$probe):array {
            $probe->entered=true;
            // Synthetic fault within the transaction; operational revocation uses
            // the lifecycle service's conflicting lock on another connection.
            $db->exec("UPDATE fiscal_audit_grant SET REVOKED_AT='2020-01-01 00:00:00',REVOKED_BY='Security approver',REVOKE_REASON='Closed',VERSION=2");
            return ['data'=>['SHOULD_NOT_BE_RELEASED'=>true],'audit'=>[]];
        }));
    uc035Same(true,$probe->entered);
    ugGrantReference($db,$access['grant_id'],'DENIED',true);
    uc035Same(2,$db->commits);
});

foreach (['search','legacy_history'] as $operation) {
    uc035Test('Actual signed handler transports a live credential for ' . $operation, function () use($operation):void {
        [$db,$access,$config]=ugFixture();
        $request=$operation==='search'?['action'=>'search']:['uuid_factura'=>UC035_OTHER];
        $body=uwJson($request+['access'=>$access]);
        $server=uc035Signed($body,['HTTP_X_SIF_ACTOR_ID'=>'Temporary auditor','HTTP_X_SIF_ACTOR_ROLES'=>'AUDITOR_TEMPORAL']);
        $before=uwBusinessDigest($db);
        $reply=(new FiscalAuditQueryHandler())->handle($db,$config,$server,$body);
        uc035Same(['2'],uwIds($reply['data']['records']));
        uc035Same($before,uwBusinessDigest($db));
        uc035Same(1,uc035Count($db,'internal_api_request'));
        ugGrantReference($db,$access['grant_id'],'READ',true);
        ugNoCredentialLeak($db,$reply,$access);
    });
}

foreach ([null,[],['grant_id'=>'invalid','token'=>'PRIVATE_BAD_TOKEN']] as $access) {
    uc035Test('Actual signed handler audits malformed credential ' . get_debug_type($access), function () use($access):void {
        [$db,$valid,$config]=ugFixture();
        $body=uwJson(['action'=>'search','access'=>$access]);
        $server=uc035Signed($body,['HTTP_X_SIF_ACTOR_ID'=>'Temporary auditor','HTTP_X_SIF_ACTOR_ROLES'=>'AUDITOR_TEMPORAL,AUDITOR_FISCAL']);
        uc035Error(422,fn()=>(new FiscalAuditQueryHandler())->handle($db,$config,$server,$body));
        uc035Same(1,uc035Count($db,'internal_api_request'));
        uc035Same(2,uc035Count($db,'sif_audit_event'));
        uc035Same('INVALID_REQUEST',$db->query('SELECT RESULT FROM sif_audit_event ORDER BY rowid DESC LIMIT 1')->fetchColumn());
        ugNoFiscalQuery($db);
        ugNoCredentialLeak($db,[],$valid);
    });
}

echo "UC035 temporary-grant consumer SQLite: {$passed} PASS, {$failed} FAIL; synthetic fixtures only, MySQL locks not executed.\n";
exit($failed===0?0:1);
