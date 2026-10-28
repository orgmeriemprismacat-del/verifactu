<?php

declare(strict_types=1);

/**
 * Minimal UC045/059 lifecycle consumed by UC035. Native PHP + disposable SQLite.
 * No application configuration, network, operational grants or migration runs.
 * MySQL lock SQL is checked separately below; live concurrency is not simulated.
 */
define('UC035_FIXTURES_ONLY', true);
require __DIR__ . '/run-uc035-read-service-sqlite.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalAuditGrantRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalAuditGrantService;

function ulConfig(): array
{
    $config = uc035Config();
    $config['uc035'] += ['grants_enabled' => true, 'grant_manage_roles' => ['AUDITOR_FISCAL'],
        'grant_max_ttl_seconds' => '7200'];
    return $config;
}

function ulNow(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-10-28T12:00:00Z');
}

function ulInput(array $changes = []): array
{
    return array_replace(['beneficiary_actor_id' => 'Authenticated auditor',
        'invoice_uuids' => [UC035_OTHER, UC035_INVOICE], 'valid_from' => '2026-10-28T11:00:00Z',
        'valid_until' => '2026-10-28T13:00:00Z', 'can_export' => true,
        'reason' => 'Synthetic review of the explicit invoice selection'], $changes);
}

function ulService(): FiscalAuditGrantService
{
    return new FiscalAuditGrantService(static function (string $beneficiary, array $actor, array $config): string {
        if ($beneficiary !== 'Authenticated auditor') throw SifException::notFound('Synthetic beneficiary unavailable');
        uc035Same('INTERNAL_API', $actor['source_channel']);
        return $beneficiary;
    });
}

function ulFixture(): Uc035TestPdo
{
    $db = uc035Fixture();
    // The canonical journal has a numeric ID. The old read-only fixture did not
    // need it, whereas bounded activity keyset pagination does.
    $db->exec('DROP TABLE sif_audit_event');
    $db->exec('CREATE TABLE sif_audit_event (ID INTEGER PRIMARY KEY AUTOINCREMENT,
        UUID_EVENT TEXT NOT NULL UNIQUE, REQUEST_ID TEXT, CORRELATION_ID TEXT, CAUSATION_ID TEXT,
        ACTION TEXT, RESULT TEXT, RESOURCE_TYPE TEXT, RESOURCE_ID TEXT, SOURCE_ENVIRONMENT TEXT,
        SOURCE_CHANNEL TEXT, ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT, REASON_CODE TEXT,
        BEFORE_HASH TEXT, AFTER_HASH TEXT, CHANGESET_JSON TEXT, ERROR_CODE TEXT, OCCURRED_AT TEXT)');
    $db->exec('CREATE TABLE fiscal_audit_grant (
        UUID_GRANT TEXT PRIMARY KEY, TOKEN_HASH TEXT NOT NULL UNIQUE,
        BENEFICIARY_ACTOR_ID TEXT NOT NULL, GRANTED_BY TEXT NOT NULL,
        VALID_FROM TEXT NOT NULL, VALID_UNTIL TEXT NOT NULL, CAN_EXPORT INTEGER NOT NULL,
        REASON TEXT NOT NULL, VERSION INTEGER NOT NULL,
        REVOKED_AT TEXT, REVOKED_BY TEXT, REVOKE_REASON TEXT,
        CREATED_AT TEXT NOT NULL, CREATE_REQUEST_ID TEXT NOT NULL UNIQUE,
        AUTHORIZATION_DIGEST TEXT NOT NULL UNIQUE)');
    $db->exec('CREATE TABLE fiscal_audit_grant_invoice (
        UUID_GRANT TEXT NOT NULL, UUID_FACTURA TEXT NOT NULL, PRIMARY KEY(UUID_GRANT,UUID_FACTURA))');
    $db->prepared = [];
    return $db;
}

function ulCreate(Uc035TestPdo $db, array $input = [], ?array $actor = null, ?array $config = null): array
{
    return ulService()->create($db, $actor ?? uc035Actor(), ulInput($input), $config ?? ulConfig(), ulNow());
}

function ulAccess(array $created): array
{
    return ['grant_id' => $created['grant']['grant_id'], 'token' => $created['token']];
}

function ulAuthorize(PDO $db, array $access, ?DateTimeImmutable $now = null, ?array $actor = null,
    ?array $config = null): array
{
    $db->beginTransaction();
    try {
        return (new FiscalAuditGrantService())->authorize($db,
            $actor ?? uc035Actor(['actor_id' => 'Authenticated auditor', 'roles' => ['AUDITOR_TEMPORAL']]),
            $access, $config ?? ulConfig(), $now ?? ulNow());
    } finally {
        if ($db->inTransaction()) $db->rollBack();
    }
}

function ulCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function ulJson(mixed $data): string
{
    return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function ulLast(PDO $db): array
{
    return $db->query('SELECT * FROM sif_audit_event ORDER BY ID DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
}

function ulNoSecret(PDO $db, mixed $data, string $token): void
{
    $encoded = ulJson($data) . ulJson($db->query('SELECT * FROM sif_audit_event')->fetchAll(PDO::FETCH_ASSOC));
    foreach ([$token, hash('sha256', $token), 'TOKEN_HASH', 'AUTHORIZATION_DIGEST'] as $secret) {
        ulCheck(!str_contains($encoded, $secret), 'Grant credential or internal row escaped into a DTO/journal');
    }
}

function ulReadEvent(PDO $db, string $grant, array $changes, array $fields = []): string
{
    return (new SifAuditEventRepository())->append($db, array_replace([
        'request_id' => uc035Uuid(), 'correlation_id' => uc035Uuid(),
        'action' => 'VIEW_FISCAL_HISTORY', 'result' => 'READ', 'resource_type' => 'FISCAL_HISTORY',
        'resource_id' => UC035_INVOICE, 'source_environment' => 'TEST', 'source_channel' => 'INTERNAL_API',
        'actor_type' => 'USER', 'actor_id' => 'Authenticated auditor', 'actor_role' => 'AUDITOR_TEMPORAL',
        'reason_code' => 'UC035_HISTORY', 'occurred_at' => '2026-10-28 12:30:00.000000',
        'changeset' => ['fiscal_audit_grant' => ['grant_id' => $grant]] + $changes,
    ], $fields));
}

if (defined('UC035_GRANT_LIFECYCLE_FIXTURES_ONLY') && UC035_GRANT_LIFECYCLE_FIXTURES_ONLY === true) return;

uc035Test('Creation atomically persists a hash-only credential, immutable sorted scope and attributed audit', function (): void {
    $db = ulFixture(); $business = uc035BusinessSnapshot($db); $actor = uc035Actor();
    $data = ulCreate($db, [], $actor);
    uc035Same('uc035.grant.v1', $data['contract_version']); uc035Same('create', $data['operation']);
    uc035Same('ACTIVE', $data['grant']['status']); uc035Same('1', $data['grant']['version']);
    uc035Same([UC035_INVOICE, UC035_OTHER], $data['grant']['invoice_uuids']);
    uc035Same('2026-10-28T13:00:00Z', $data['grant']['valid_until']);
    ulCheck(preg_match('/^[A-Za-z0-9_-]{43}$/D', $data['token']) === 1, 'Token is not canonical 32-byte base64url');
    $row = $db->query('SELECT * FROM fiscal_audit_grant')->fetch(PDO::FETCH_ASSOC);
    uc035Same(hash('sha256', $data['token']), $row['TOKEN_HASH']);
    ulCheck(!str_contains(ulJson($row), $data['token']), 'Plaintext secret persisted');
    uc035Same(1, $db->commits); uc035Same(false, $db->inTransaction());
    $event = ulLast($db); uc035Same('CREATED', $event['RESULT']); uc035Same($actor['actor_id'], $event['ACTOR_ID']);
    uc035Same($data['audit_event_uuid'], $event['UUID_EVENT']);
    uc035Same($data['grant']['grant_id'], json_decode($event['CHANGESET_JSON'], true)['fiscal_audit_grant']['grant_id']);
    ulNoSecret($db, $data['grant'], $data['token']); uc035Same($business, uc035BusinessSnapshot($db));
});

uc035Test('Authorize returns only authority metadata within the caller transaction', function (): void {
    $db = ulFixture(); $created = ulCreate($db); $before = uc035Count($db, 'sif_audit_event');
    $db->beginTransaction();
    $data = (new FiscalAuditGrantService())->authorize($db, uc035Actor(['actor_id'=>'Authenticated auditor']),
        ulAccess($created), ulConfig(), ulNow());
    uc035Same(['grant_id','version','beneficiary_actor_id','granted_by','invoice_uuids','can_export','valid_from','valid_until'], array_keys($data));
    uc035Same(true, $db->inTransaction()); uc035Same(1, $db->commits);
    $db->rollBack(); uc035Same($before, uc035Count($db, 'sif_audit_event'));
    ulNoSecret($db, $data, $created['token']);
});

uc035Test('Authorize requires a caller transaction and management refuses to commit someone else\'s transaction', function (): void {
    $db = ulFixture(); $created = ulCreate($db);
    uc035Error(503, fn() => (new FiscalAuditGrantService())->authorize($db,
        uc035Actor(['actor_id'=>'Authenticated auditor']), ulAccess($created), ulConfig(), ulNow()));
    $db->beginTransaction();
    uc035Error(503, fn() => ulService()->list($db, uc035Actor(), [], ulConfig(), ulNow()));
    uc035Same(true, $db->inTransaction()); $db->rollBack(); uc035Same(1, $db->commits);
});

foreach (['wrong_actor', 'wrong_token', 'missing_grant', 'expired_at_boundary', 'before_start'] as $kind) {
    uc035Test('Validly shaped unauthorized grant fails closed: ' . $kind, function () use ($kind): void {
        $db = ulFixture(); $created = ulCreate($db); $access = ulAccess($created); $now = ulNow();
        $actor = uc035Actor(['actor_id'=>'Authenticated auditor']);
        if ($kind === 'wrong_actor') $actor['actor_id'] = 'Other auditor';
        elseif ($kind === 'wrong_token') $access['token'] = str_repeat('A', 43);
        elseif ($kind === 'missing_grant') $access['grant_id'] = uc035Uuid();
        elseif ($kind === 'expired_at_boundary') $now = new DateTimeImmutable('2026-10-28T13:00:00Z');
        else $now = new DateTimeImmutable('2026-10-28T10:59:59.999999Z');
        uc035Error(403, fn() => ulAuthorize($db, $access, $now, $actor));
        uc035Same(1, uc035Count($db, 'fiscal_audit_grant'));
    });
}

uc035Test('Scheduled grants remain denied until inclusive UTC valid_from', function (): void {
    $db = ulFixture(); $created = ulCreate($db, ['valid_from'=>'2026-10-28T13:00:00Z','valid_until'=>'2026-10-28T14:00:00Z']);
    uc035Same('SCHEDULED', $created['grant']['status']);
    uc035Error(403, fn() => ulAuthorize($db, ulAccess($created)));
    $data = ulAuthorize($db, ulAccess($created), new DateTimeImmutable('2026-10-28T13:00:00Z'));
    uc035Same($created['grant']['grant_id'], $data['grant_id']);
    $list = ulService()->list($db, uc035Actor(), [], ulConfig(), new DateTimeImmutable('2026-10-28T14:00:00Z'));
    uc035Same('EXPIRED', $list['grants'][0]['status']);
});

foreach ([null, [], 'token', ['grant_id'=>'invalid','token'=>str_repeat('A',43)],
    ['grant_id'=>'aaaaaaaa-aaaa-1aaa-8aaa-aaaaaaaaaaaa','token'=>str_repeat('A',43)],
    ['grant_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','token'=>str_repeat('A',42).'B'],
    ['grant_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','token'=>str_repeat('A',43),'extra'=>true]] as $index => $bad) {
    uc035Test('Malformed access is distinguished from wrong credentials ' . $index, function () use ($bad): void {
        uc035Error(422, fn() => (new FiscalAuditGrantService())->normalizeAccess($bad));
    });
}

foreach (['grant_manage_roles','internal_read_roles','aeat_read_roles','actor_roles'] as $key) {
    uc035Test('Management requires the full role intersection: ' . $key, function () use ($key): void {
        $db=ulFixture(); $config=ulConfig(); $actor=uc035Actor();
        if ($key === 'aeat_read_roles') $config['aeat']['read_roles'] = ['OTHER'];
        elseif ($key === 'actor_roles') $actor['roles'] = ['OTHER'];
        else $config['uc035'][$key] = [];
        uc035Error(403, fn() => ulCreate($db, [], $actor, $config));
        uc035Same('DENIED', ulLast($db)['RESULT']); uc035Same(0, uc035Count($db,'fiscal_audit_grant'));
        foreach ($db->prepared as $sql) ulCheck(!str_contains($sql,'FROM factura'), 'Denied manager reached fiscal data');
    });
}

foreach ([false, '1', 1] as $flag) {
    uc035Test('Explicit malformed or disabled grant flag remains OFF: ' . ulJson($flag), function () use ($flag): void {
        $db=ulFixture(); $config=ulConfig(); $config['uc035']['grants_enabled']=$flag;
        uc035Error(503, fn() => ulCreate($db, [], null, $config));
        uc035Same([], $db->prepared); uc035Same(0, $db->commits);
    });
}

foreach (['production','preproduction','local','',null] as $environment) {
    uc035Test('Direct lifecycle and authorization also enforce the development boundary: ' . ulJson($environment), function () use ($environment): void {
        $db=ulFixture(); $created=ulCreate($db); $config=ulConfig(); $config['env']=$environment;
        $db->prepared=[]; $before=uc035Count($db,'sif_audit_event');
        $service=ulService();
        uc035Error(503,fn()=>$service->create($db,uc035Actor(),ulInput(),$config,ulNow()));
        uc035Error(503,fn()=>$service->list($db,uc035Actor(),[],$config,ulNow()));
        uc035Error(503,fn()=>$service->revoke($db,uc035Actor(),['grant_id'=>$created['grant']['grant_id'],
            'expected_version'=>'1','reason'=>'Synthetic blocked operation'],$config,ulNow()));
        uc035Error(503,fn()=>$service->activity($db,uc035Actor(),['grant_id'=>$created['grant']['grant_id']],$config,ulNow()));
        uc035Error(503,fn()=>ulAuthorize($db,ulAccess($created),null,null,$config));
        uc035Same([],$db->prepared); uc035Same($before,uc035Count($db,'sif_audit_event'));
        uc035Same(1,uc035Count($db,'fiscal_audit_grant')); uc035Same(1,$db->commits);
    });
}

uc035Test('An internal actor cannot self-grant and a direct service without verified identity cannot issue credentials', function (): void {
    $db=ulFixture(); $actor=uc035Actor();
    uc035Error(403,fn()=>ulCreate($db,['beneficiary_actor_id'=>$actor['actor_id']],$actor));
    uc035Same('DENIED',ulLast($db)['RESULT']);
    uc035Error(503,fn()=>(new FiscalAuditGrantService())->create($db,uc035Actor(),ulInput(),ulConfig(),ulNow()));
    uc035Same(0,uc035Count($db,'fiscal_audit_grant')); uc035Same(1,uc035Count($db,'sif_audit_event'));
});

uc035Test('Verified identity mismatch or missing Intranet account never creates a grant', function (): void {
    $db=ulFixture();
    uc035Error(403,fn()=>(new FiscalAuditGrantService(fn()=> 'Another identity'))->create($db,
        uc035Actor(),ulInput(),ulConfig(),ulNow()));
    uc035Error(404,fn()=>ulCreate($db,['beneficiary_actor_id'=>'Unknown account']));
    uc035Same(0,uc035Count($db,'fiscal_audit_grant'));
    uc035Same(['DENIED','NOT_FOUND'],$db->query('SELECT RESULT FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_COLUMN));
});

$invalidInputs = [
    'empty_scope'=>['invoice_uuids'=>[]], 'unknown_invoice'=>['invoice_uuids'=>[UC035_MISSING]],
    'duplicate_scope'=>['invoice_uuids'=>[UC035_INVOICE,UC035_INVOICE]],
    'uppercase_scope'=>['invoice_uuids'=>['AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA']],
    'associative_scope'=>['invoice_uuids'=>['uuid'=>UC035_INVOICE]],
    'boolean_scope'=>['invoice_uuids'=>[true]], 'too_many_resources'=>['invoice_uuids'=>array_fill(0,101,UC035_INVOICE)],
    'missing_reason'=>['reason'=>'  '], 'bad_utf8'=>['reason'=>"\xc3\x28"],
    'control_character'=>['reason'=>"Reason\nnot permitted"], 'long_reason'=>['reason'=>str_repeat('a',241)],
    'bad_actor_id'=>['beneficiary_actor_id'=>"account\x00suffix"], 'float_export'=>['can_export'=>1.0],
    'string_export'=>['can_export'=>'true'], 'unknown_field'=>['all_invoices'=>true],
    'offset_date'=>['valid_until'=>'2026-10-28T15:00:00+02:00'],
    'invalid_calendar'=>['valid_from'=>'2026-02-30T11:00:00Z'],
    'fraction_input'=>['valid_from'=>'2026-10-28T11:00:00.000000Z'],
    'backward_interval'=>['valid_until'=>'2026-10-28T10:00:00Z'],
    'already_expired'=>['valid_until'=>'2026-10-28T12:00:00Z'],
    'ttl_exceeded'=>['valid_until'=>'2026-10-28T13:00:01Z'],
];
foreach ($invalidInputs as $name=>$input) {
    uc035Test('Creation validates explicit immutable authority: ' . $name, function () use ($input,$name): void {
        $db=ulFixture(); uc035Error($name==='unknown_invoice'?404:422,fn()=>ulCreate($db,$input));
        uc035Same(0,uc035Count($db,'fiscal_audit_grant'));
        uc035Same($name==='unknown_invoice'?'NOT_FOUND':'INVALID_REQUEST',ulLast($db)['RESULT']);
    });
}

foreach ([null,0,'01','9223372036854775808',1.0,'not-an-integer'] as $maximum) {
    uc035Test('Duration ceiling has no invented or floating default: ' . ulJson($maximum), function () use ($maximum): void {
        $db=ulFixture(); $config=ulConfig(); $config['uc035']['grant_max_ttl_seconds']=$maximum;
        $old=getenv('SIF_UC035_GRANT_MAX_TTL_SECONDS'); putenv('SIF_UC035_GRANT_MAX_TTL_SECONDS');
        try { uc035Error(503,fn()=>ulCreate($db,[],null,$config)); }
        finally { $old===false?putenv('SIF_UC035_GRANT_MAX_TTL_SECONDS'):putenv('SIF_UC035_GRANT_MAX_TTL_SECONDS='.$old); }
        uc035Same(0,uc035Count($db,'fiscal_audit_grant')); uc035Same(0,uc035Count($db,'sif_audit_event'));
    });
}

uc035Test('Equivalent requests cannot duplicate a grant or replay its one-time secret', function (): void {
    $db=ulFixture(); $actor=uc035Actor(); $created=ulCreate($db,[],$actor);
    uc035Error(409,fn()=>ulCreate($db,[],$actor));
    uc035Error(409,fn()=>ulCreate($db,['invoice_uuids'=>[UC035_INVOICE,UC035_OTHER],'reason'=>'Different administrative text']));
    uc035Same(1,uc035Count($db,'fiscal_audit_grant')); uc035Same(2,uc035Count($db,'fiscal_audit_grant_invoice'));
    uc035Same(['CREATED','CONFLICT','CONFLICT'],$db->query('SELECT RESULT FROM sif_audit_event ORDER BY ID')->fetchAll(PDO::FETCH_COLUMN));
    ulNoSecret($db,[], $created['token']);
});

uc035Test('List paginates exact grants without tokens and distinct explicit scopes are permitted', function (): void {
    $db=ulFixture(); $a=ulCreate($db); $b=ulCreate($db,['invoice_uuids'=>[UC035_INVOICE],'can_export'=>false]);
    $first=ulService()->list($db,uc035Actor(),['limit'=>1,'beneficiary_actor_id'=>'Authenticated auditor'],ulConfig(),ulNow());
    uc035Same(true,$first['page']['has_more']); uc035Same(1,count($first['grants']));
    $second=ulService()->list($db,uc035Actor(),['limit'=>1,'after_grant_id'=>$first['page']['next_after_grant_id']],ulConfig(),ulNow());
    uc035Same(false,$second['page']['has_more']);
    $ids=[$first['grants'][0]['grant_id'],$second['grants'][0]['grant_id']]; $expected=[$a['grant']['grant_id'],$b['grant']['grant_id']];
    sort($expected,SORT_STRING); uc035Same($expected,$ids);
    $empty=ulService()->list($db,uc035Actor(),['beneficiary_actor_id'=>'Other auditor'],ulConfig(),ulNow());
    uc035Same([],$empty['grants']); ulNoSecret($db,[$first,$second],$a['token']); ulNoSecret($db,[$first,$second],$b['token']);
});

foreach ([null,0,101,'1',1.0] as $limit) {
    uc035Test('Management page limits reject ambiguous values: ' . ulJson($limit), function () use ($limit): void {
        $db=ulFixture(); uc035Error(422,fn()=>ulService()->list($db,uc035Actor(),['limit'=>$limit],ulConfig(),ulNow()));
        uc035Same('INVALID_REQUEST',ulLast($db)['RESULT']);
    });
}

uc035Test('Revocation locks the version, keeps history, is idempotent at the current version and takes effect immediately', function (): void {
    $db=ulFixture(); $created=ulCreate($db); $uuid=$created['grant']['grant_id']; $business=uc035BusinessSnapshot($db);
    $result=ulService()->revoke($db,uc035Actor(),['grant_id'=>$uuid,'expected_version'=>'1','reason'=>'Review complete'],ulConfig(),ulNow());
    uc035Same(true,$result['changed']); uc035Same('2',$result['grant']['version']); uc035Same('REVOKED',$result['grant']['status']);
    uc035Error(403,fn()=>ulAuthorize($db,ulAccess($created)));
    uc035Error(409,fn()=>ulService()->revoke($db,uc035Actor(),['grant_id'=>$uuid,'expected_version'=>'1','reason'=>'Stale attempt'],ulConfig(),ulNow()));
    $repeat=ulService()->revoke($db,uc035Actor(),['grant_id'=>$uuid,'expected_version'=>'2','reason'=>'Retry should not change history'],ulConfig(),ulNow());
    uc035Same(false,$repeat['changed']); uc035Same($result['grant'],$repeat['grant']);
    uc035Same('ALREADY_REVOKED',ulLast($db)['RESULT']); uc035Same(2,uc035Count($db,'fiscal_audit_grant_invoice'));
    ulNoSecret($db,$repeat,$created['token']); uc035Same($business,uc035BusinessSnapshot($db));
    uc035Error(409,fn()=>ulCreate($db));
});

uc035Test('Version arithmetic above 2^53 preserves the exact signed BIGINT value', function (): void {
    $db=ulFixture(); $created=ulCreate($db); $db->exec('UPDATE fiscal_audit_grant SET VERSION=9007199254740993');
    $authorized=ulAuthorize($db,ulAccess($created)); uc035Same('9007199254740993',$authorized['version']);
    $result=ulService()->revoke($db,uc035Actor(),['grant_id'=>$created['grant']['grant_id'],
        'expected_version'=>'9007199254740993','reason'=>'Exact large version'],ulConfig(),ulNow());
    uc035Same('9007199254740994',$result['grant']['version']);
});

foreach (['VERSION=0','VERSION=9223372036854775807',"BENEFICIARY_ACTOR_ID=' Authenticated auditor'",
    "VALID_UNTIL='2026-10-28 14:00:00.000000'",'CAN_EXPORT=2',"TOKEN_HASH='not-a-hash'",
    "REVOKED_AT='2026-10-28 12:00:00.000000'", "AUTHORIZATION_DIGEST='bad-digest'"] as $mutation) {
    uc035Test('Corrupt stored authority fails closed: ' . $mutation, function () use ($mutation): void {
        $db=ulFixture(); $created=ulCreate($db); $db->exec('UPDATE fiscal_audit_grant SET '.$mutation);
        if($mutation==='VERSION=9223372036854775807') {
            uc035Error(503,fn()=>ulService()->revoke($db,uc035Actor(),['grant_id'=>$created['grant']['grant_id'],
                'expected_version'=>'9223372036854775807','reason'=>'Overflow prevented'],ulConfig(),ulNow()));
            uc035Same(null,$db->query('SELECT REVOKED_AT FROM fiscal_audit_grant')->fetchColumn());
        } else uc035Error(503,fn()=>ulAuthorize($db,ulAccess($created)));
    });
}

uc035Test('Stored scope cannot be emptied, reassigned or silently widened', function (): void {
    foreach (['DELETE FROM fiscal_audit_grant_invoice',
        "UPDATE fiscal_audit_grant_invoice SET UUID_FACTURA='33333333-3333-4333-8333-333333333333' WHERE UUID_FACTURA='22222222-2222-4222-8222-222222222222'"] as $sql) {
        $db=ulFixture(); $created=ulCreate($db); $db->exec($sql);
        uc035Error(503,fn()=>ulAuthorize($db,ulAccess($created)));
    }
});

foreach (['begin_false','begin_throw','begin_false_after','begin_throw_after','commit_false','commit_throw','commit_unclosed',
    'commit_false_after','commit_throw_after'] as $fault) {
    uc035Test('Transaction uncertainty releases no grant secret: ' . $fault, function () use ($fault): void {
        $db=ulFixture(); $business=uc035BusinessSnapshot($db); $db->fault=$fault;
        uc035Error(503,fn()=>ulCreate($db)); $db->fault=''; uc035Same(false,$db->inTransaction());
        $committed=in_array($fault,['commit_false_after','commit_throw_after'],true);
        uc035Same($committed?1:0,uc035Count($db,'fiscal_audit_grant'));
        uc035Same($committed?1:0,uc035Count($db,'sif_audit_event'));
        uc035Same($business,uc035BusinessSnapshot($db));
        if($committed) uc035Error(409,fn()=>ulCreate($db));
    });
}

foreach ([['prepare_false','FROM factura'],['execute_false','INSERT INTO fiscal_audit_grant ('],
    ['execute_throw','INSERT INTO fiscal_audit_grant_invoice'],['fetch_error','WHERE UUID_GRANT = ?'],
    ['fetch_throw','WHERE AUTHORIZATION_DIGEST = ?'],['execute_false','INSERT INTO sif_audit_event'],
    ['fetch_error','SELECT UUID_EVENT'],['prepare_throw','SELECT UUID_EVENT']] as [$fault,$target]) {
    uc035Test('Persistence/readback failure rolls back credentials and journal: ' . $fault . ' ' . $target, function () use ($fault,$target): void {
        $db=ulFixture(); $db->fault=$fault; $db->target=$target;
        uc035Error(503,fn()=>ulCreate($db)); $db->fault='';
        uc035Same(0,uc035Count($db,'fiscal_audit_grant')); uc035Same(0,uc035Count($db,'fiscal_audit_grant_invoice'));
        uc035Same(0,uc035Count($db,'sif_audit_event')); uc035Same(false,$db->inTransaction());
    });
}

foreach (['grant_insert_ignored','scope_insert_ignored','grant_readback_changed','scope_readback_changed',
    'audit_ignored','audit_actor_changed','audit_changes_changed'] as $kind) {
    uc035Test('A successful PDO call is insufficient without matching durable rows: ' . $kind, function () use ($kind): void {
        $db=ulFixture();
        $sql=match($kind) {
            'grant_insert_ignored'=>'CREATE TRIGGER fault BEFORE INSERT ON fiscal_audit_grant BEGIN SELECT RAISE(IGNORE); END',
            'scope_insert_ignored'=>'CREATE TRIGGER fault BEFORE INSERT ON fiscal_audit_grant_invoice BEGIN SELECT RAISE(IGNORE); END',
            'grant_readback_changed'=>"CREATE TRIGGER fault AFTER INSERT ON fiscal_audit_grant BEGIN UPDATE fiscal_audit_grant SET REASON='Changed attribution' WHERE UUID_GRANT=NEW.UUID_GRANT; END",
            'scope_readback_changed'=>"CREATE TRIGGER fault AFTER INSERT ON fiscal_audit_grant_invoice BEGIN UPDATE fiscal_audit_grant_invoice SET UUID_FACTURA='33333333-3333-4333-8333-333333333333' WHERE UUID_GRANT=NEW.UUID_GRANT; END",
            'audit_ignored'=>'CREATE TRIGGER fault BEFORE INSERT ON sif_audit_event BEGIN SELECT RAISE(IGNORE); END',
            'audit_actor_changed'=>"CREATE TRIGGER fault AFTER INSERT ON sif_audit_event BEGIN UPDATE sif_audit_event SET ACTOR_ID='Wrong actor' WHERE UUID_EVENT=NEW.UUID_EVENT; END",
            default=>"CREATE TRIGGER fault AFTER INSERT ON sif_audit_event BEGIN UPDATE sif_audit_event SET CHANGESET_JSON='{}' WHERE UUID_EVENT=NEW.UUID_EVENT; END",
        };
        $db->exec($sql); uc035Error(503,fn()=>ulCreate($db));
        uc035Same(0,uc035Count($db,'fiscal_audit_grant')); uc035Same(0,uc035Count($db,'fiscal_audit_grant_invoice'));
        uc035Same(0,uc035Count($db,'sif_audit_event')); uc035Same(0,$db->commits);
    });
}

uc035Test('Missing schema with silent PDO fails cleanly without creating authority', function (): void {
    $db=ulFixture(); $db->exec('DROP TABLE fiscal_audit_grant_invoice'); $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_SILENT);
    uc035Error(503,fn()=>ulCreate($db)); uc035Same(0,uc035Count($db,'fiscal_audit_grant'));
    uc035Same(0,uc035Count($db,'sif_audit_event'));
});

uc035Test('Activity attributes actual read/export/denied resources and strips unrelated private fields', function (): void {
    $db=ulFixture(); $created=ulCreate($db); $uuid=$created['grant']['grant_id'];
    $private=['reason'=>'PRIVATE_ACCOUNT_CONTACT','token'=>$created['token'],'payload'=>['NIF'=>'PRIVATE_NIF'],
        'xml'=>'<PRIVATE_XML/>','private_path'=>'/PRIVATE_PATH'];
    ulReadEvent($db,$uuid,$private+['read_selection'=>['record_ids'=>['1','9007199254740993','01',null],
        'invoice_uuids'=>[UC035_INVOICE,'not-a-uuid']]]);
    ulReadEvent($db,$uuid,['export'=>['selection'=>['record_ids'=>['3'],'invoice_uuids'=>[UC035_INVOICE]],'reason'=>'PRIVATE_EXPORT_REASON']],
        ['action'=>'EXPORT_FISCAL_QUERY','resource_type'=>'FISCAL_QUERY_EXPORT','resource_id'=>null]);
    ulReadEvent($db,$uuid,[],['result'=>'DENIED','resource_id'=>UC035_MISSING]);
    ulReadEvent($db,uc035Uuid(),$private,['resource_id'=>UC035_OTHER]);
    $data=ulService()->activity($db,uc035Actor(),['grant_id'=>$uuid],ulConfig(),ulNow());
    uc035Same(4,count($data['events']));
    uc035Same(['1','9007199254740993'],$data['events'][1]['read_selection']['record_ids']);
    uc035Same([UC035_INVOICE],$data['events'][1]['read_selection']['invoice_uuids']);
    uc035Same('Authenticated auditor',$data['events'][1]['actor_id']);
    uc035Same('AUDITOR_TEMPORAL',$data['events'][1]['actor_role']);
    uc035Same(['3'],$data['events'][2]['read_selection']['record_ids']);
    uc035Same('DENIED',$data['events'][3]['result']); uc035Same(UC035_MISSING,$data['events'][3]['resource_id']);
    uc035Same('STORED_DATETIME_NO_OFFSET',$data['page']['timezone']);
    foreach (['PRIVATE_ACCOUNT','PRIVATE_NIF','PRIVATE_XML','PRIVATE_PATH','PRIVATE_EXPORT_REASON'] as $secret) {
        ulCheck(!str_contains(ulJson($data),$secret),'Private event detail leaked');
    }
    // This fixture deliberately seeded hostile fields in old journal rows.
    // The activity projection must redact them, without rewriting history.
    foreach ([$created['token'],hash('sha256',$created['token']),'TOKEN_HASH','AUTHORIZATION_DIGEST'] as $secret) {
        ulCheck(!str_contains(ulJson($data),$secret),'Credential escaped from the activity projection');
    }
});

uc035Test('Activity keyset pagination ends even at limit one and preserves event IDs above 2^53', function (): void {
    $db=ulFixture(); $created=ulCreate($db); $uuid=$created['grant']['grant_id'];
    $event=ulReadEvent($db,$uuid,['read_selection'=>['record_ids'=>['1']]]);
    $db->prepare('UPDATE sif_audit_event SET ID=9007199254740993 WHERE UUID_EVENT=?')->execute([$event]);
    $ids=[]; $input=['grant_id'=>$uuid,'limit'=>1];
    for($iteration=0;$iteration<5;++$iteration) {
        $data=ulService()->activity($db,uc035Actor(),$input,ulConfig(),ulNow());
        $ids=array_merge($ids,array_column($data['events'],'event_id'));
        if(!$data['page']['has_more']) break;
        $input['after_event_id']=$data['page']['next_after_event_id'];
    }
    uc035Same(['1','9007199254740993'],$ids); uc035Same(false,$data['page']['has_more']);
    uc035Same(4,uc035Count($db,'sif_audit_event'));
});

uc035Test('Activity retains the entire bounded v1 selection of one thousand record IDs', function (): void {
    $db=ulFixture(); $created=ulCreate($db); $uuid=$created['grant']['grant_id'];
    $ids=array_map('strval',range(1,1000)); ulReadEvent($db,$uuid,['read_selection'=>['record_ids'=>$ids]]);
    $data=ulService()->activity($db,uc035Actor(),['grant_id'=>$uuid],ulConfig(),ulNow());
    uc035Same($ids,$data['events'][1]['read_selection']['record_ids']);
});

uc035Test('Activity never grants access to a missing grant or malformed cursor and failures are audited', function (): void {
    $db=ulFixture(); $created=ulCreate($db);
    uc035Error(404,fn()=>ulService()->activity($db,uc035Actor(),['grant_id'=>uc035Uuid()],ulConfig(),ulNow()));
    uc035Error(422,fn()=>ulService()->activity($db,uc035Actor(),['grant_id'=>$created['grant']['grant_id'],
        'after_event_id'=>'9223372036854775808'],ulConfig(),ulNow()));
    uc035Same('INVALID_REQUEST',ulLast($db)['RESULT']);
});

uc035Test('Lifecycle has no reachable writer to fiscal, queue, payment or document tables', function (): void {
    $db=ulFixture(); $before=uc035BusinessSnapshot($db); $created=ulCreate($db); $uuid=$created['grant']['grant_id'];
    ulService()->list($db,uc035Actor(),[],ulConfig(),ulNow());
    ulAuthorize($db,ulAccess($created));
    ulService()->activity($db,uc035Actor(),['grant_id'=>$uuid],ulConfig(),ulNow());
    ulService()->revoke($db,uc035Actor(),['grant_id'=>$uuid,'expected_version'=>'1','reason'=>'End access'],ulConfig(),ulNow());
    foreach($db->prepared as $sql) {
        if(preg_match('/\b(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM)\s+([a-z_]+)/i',$sql,$match)) {
            ulCheck(in_array(strtolower($match[1]),['fiscal_audit_grant','fiscal_audit_grant_invoice','sif_audit_event'],true),
                'Writer escaped the grant/journal boundary');
        }
    }
    uc035Same($before,uc035BusinessSnapshot($db));
});

final class UlDialectStatement extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params=null): bool { return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return []; }
    public function errorCode(): ?string { return '00000'; }
    public function rowCount(): int { return 1; }
}

final class UlDialectPdo extends PDO
{
    public array $prepared=[];
    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function getAttribute(int $attribute): mixed { return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':null; }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        $this->prepared[]=$query; return new UlDialectStatement();
    }
}

uc035Test('Static MySQL dialect uses compatible shared/read and exclusive/revoke locks, never a fiscal update', function (): void {
    $db=new UlDialectPdo(); $repository=new FiscalAuditGrantRepository();
    $repository->find($db,uc035Uuid()); $repository->find($db,uc035Uuid(),'update');
    $repository->findEquivalent($db,str_repeat('a',64));
    $repository->revoke($db,uc035Uuid(),'9007199254740993','Manager','Review','2026-10-28 12:00:00.000000');
    $repository->activity($db,uc035Uuid(),'9007199254740993',25);
    ulCheck(str_ends_with($db->prepared[0],' LOCK IN SHARE MODE'),'Shared lock is not portable to the declared MySQL/MariaDB family');
    ulCheck(str_ends_with($db->prepared[1],' FOR UPDATE'),'Revocation read is not locked');
    ulCheck(str_ends_with($db->prepared[2],' FOR UPDATE'),'Equivalent authority check is not locked');
    ulCheck(str_contains($db->prepared[3],'VERSION = CAST(? AS SIGNED)'),'Version comparison loses integral semantics');
    ulCheck(str_contains($db->prepared[4],"JSON_EXTRACT(CHANGESET_JSON, '$.fiscal_audit_grant.grant_id')"), 'Activity scope is not exact');
});

echo "\nUC035 grant lifecycle SQLite: {$passed} PASS / {$failed} FAIL\n";
exit($failed===0?0:1);
