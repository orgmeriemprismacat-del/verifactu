<?php

declare(strict_types=1);

/**
 * UC035 v2 actual service + repository + projector + HMAC, SQLite :memory:.
 * All schema/data are synthetic test fixtures, never application migrations.
 * Reuses fault injection from the original service boundary regression suite.
 */
define('UC035_FIXTURES_ONLY', true);
require __DIR__ . '/run-uc035-read-service-sqlite.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\FiscalAuditQueryHandler;
use Prisma\Sif\Service\FiscalAuditWorkspaceService;

function uwCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function uwJson(mixed $value): string
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
}

function uwBusinessDigest(PDO $db): string
{
    return hash('sha256', uwJson(uc035BusinessSnapshot($db)));
}

function uwFixture(): Uc035TestPdo
{
    $db = uc035Fixture();
    $db->exec('ALTER TABLE factura_registres ADD COLUMN XML_PAYLOAD TEXT');
    $previous = null;
    foreach ($db->query('SELECT * FROM factura_registres ORDER BY FISCAL_ORDER')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $payload = json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $payload['billing'] = ['name' => 'PRIVATE_PERSON', 'nif' => 'PRIVATE_NIF', 'email' => 'PRIVATE_EMAIL'];
        $payload['lines'] = [['description' => 'PRIVATE_PARTICIPANT'], ['description' => 'PRIVATE_GROUP']];
        $payload['totals'] = ['import_base' => '100.00', 'discount' => '0.00',
            'taxable_base' => '100.00', 'iva_import' => '0.00', 'total' => '100.00'];
        $payload['secret'] = 'PRIVATE_SECRET';
        $payload['medical_evidence'] = '/PRIVATE_MEDICAL_PATH';
        $payload['type'] = 'F1';
        $payload['fiscal_snapshot'] = ['invoice' => ['issued_at' => '2026-10-28T10:00:00+01:00']];
        $json = uwJson($payload);
        $hash = (new HashCalculator())->calculate($payload, $previous);
        $response = $row['ID'] === 1
            ? uwJson(['EstadoRegistro' => 'Correcto', 'CSV' => 'CSV_SYNTHETIC',
                'DescripcionErrorRegistro' => 'PRIVATE_AEAT_RESPONSE']) : null;
        $db->prepare('UPDATE factura_registres SET PAYLOAD_JSON=?, HASH_FACT=?, HASH_FACT_ANT=?,
            AEAT_RESPONSE_JSON=?, XML_PAYLOAD=? WHERE ID=?')
            ->execute([$json, $hash, $previous, $response,
                $row['ID'] === 1 ? '<PRIVATE_XML><Identity>PRIVATE_NIF</Identity></PRIVATE_XML>' : null, $row['ID']]);
        $db->prepare('UPDATE fiscal_queue SET PAYLOAD_JSON=? WHERE ID=?')->execute([$json, $row['ID']]);
        $previous = $hash;
    }
    $db->prepare('UPDATE fiscal_chain_state SET LAST_HASH=? WHERE ID=1')->execute([$previous]);
    $db->prepared = [];
    return $db;
}

function uwSingleFixture(): Uc035TestPdo
{
    $db = uwFixture();
    $db->exec('DELETE FROM factura_registres WHERE ID<>1');
    $db->exec('DELETE FROM fiscal_queue WHERE ID<>1');
    $db->prepare('DELETE FROM factura WHERE UUID_FACTURA<>?')->execute([UC035_INVOICE]);
    $db->exec('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=1,
        LAST_HASH=(SELECT HASH_FACT FROM factura_registres WHERE ID=1) WHERE ID=1');
    $db->prepared = [];
    return $db;
}

function uwNonpositiveFixture(): Uc035TestPdo
{
    $db = uwFixture();
    // Signed BIGINT permits these corrupt values; do not silently discard them.
    $db->exec('UPDATE factura_registres SET FISCAL_ORDER=-2 WHERE ID=1');
    $db->exec('UPDATE factura_registres SET FISCAL_ORDER=0 WHERE ID=3');
    return $db;
}

function uwIncompleteChainFixture(): Uc035TestPdo
{
    $db = uwFixture();
    uwAppendRecords($db, 196);
    // Deliberately damaged synthetic schema: duplicate compound key at the
    // batch boundary. This is neither canonical DDL nor an application migration.
    $db->exec('CREATE TABLE damaged_fixture_records AS SELECT * FROM factura_registres');
    $db->exec('DROP TABLE factura_registres');
    $db->exec('ALTER TABLE damaged_fixture_records RENAME TO factura_registres');
    $db->exec('INSERT INTO factura_registres SELECT * FROM factura_registres WHERE ID=200');
    return $db;
}

function uwAppendRecords(PDO $db, int $count, ?string $firstId = null): array
{
    $last = $db->query('SELECT FISCAL_ORDER, HASH_FACT FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $order = $last === false ? 0 : (int) $last['FISCAL_ORDER'];
    $previous = $last === false ? null : $last['HASH_FACT'];
    $nextId = $firstId === null ? (int) $db->query('SELECT COALESCE(MAX(ID),0)+1 FROM factura_registres')->fetchColumn() : (int) $firstId;
    $insert = $db->prepare('INSERT INTO factura_registres
        (ID,UUID_FACTURA,FISCAL_ORDER,TIPUS_REGISTRE,HASH_FACT,HASH_FACT_ANT,
         PAYLOAD_JSON,AEAT_RESPONSE_JSON,ESTAT_AEAT,DATE_CREATED,DATE_SENT,XML_PAYLOAD)
        VALUES (?,?,?,?,?,?,?,NULL,?,?,NULL,NULL)');
    $ids = [];
    for ($i = 0; $i < $count; ++$i) {
        ++$order;
        $id = (string) $nextId++;
        $payload = ['uuid_factura' => UC035_INVOICE, 'num_visible' => 'A-2026-001',
            'fiscal_order' => (string) $order, 'record_type' => 'SUBSANACIO',
            'private_fixture_marker' => 'PRIVATE_BULK_FISCAL'];
        $hash = (new HashCalculator())->calculate($payload, $previous);
        $insert->execute([$id, UC035_INVOICE, (string) $order, 'SUBSANACIO', $hash, $previous,
            uwJson($payload), 'PENDING', '2026-10-28 12:00:00.000001']);
        $previous = $hash;
        $ids[] = $id;
    }
    $db->prepare('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER=?, LAST_HASH=? WHERE ID=1')
        ->execute([(string) $order, $previous]);
    return $ids;
}

function uwAddTransport(PDO $db, int $queueCount, int $attemptCount): void
{
    $json = $db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=1')->fetchColumn();
    $queue = $db->prepare('INSERT INTO fiscal_queue VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL)');
    for ($i = 2; $i <= $queueCount; ++$i) {
        $queue->execute([$i, UC035_INVOICE, $json, 'PENDING', 0]);
    }
    $attempt = $db->prepare('INSERT INTO aeat_submission_attempt
        VALUES (?, ?, 1, 1, ?, ?, ?, ?, NULL, NULL, ?, ?, ?)');
    for ($i = 2; $i <= $attemptCount; ++$i) {
        $attempt->execute([$i, uc035Uuid(), $i, 'preproduction', 'AEAT_PRE', 'FAILED', 'NETWORK',
            '2026-10-28 10:00:00', '2026-10-28 10:00:01']);
    }
    $db->prepare('UPDATE fiscal_queue SET ATTEMPTS=? WHERE ID=1')->execute([$attemptCount]);
}

function uwRedacted(mixed $data): void
{
    $encoded = uwJson($data);
    foreach (['PRIVATE_', 'PAYLOAD_JSON', 'XML_PAYLOAD', 'BILLING_NIF',
        'medical_evidence', 'Descri', 'internal_api', 'synthetic-test-secret'] as $private) {
        uwCheck(!str_contains($encoded, $private), 'Redacted DTO leaked ' . $private);
    }
}

/** Every successful action/page proves durable audit before return and fiscal immutability. */
function uwQuery(Uc035TestPdo $db, array $input, ?array $actor = null, ?array $config = null): array
{
    $actor ??= uc035Actor();
    $before = uwBusinessDigest($db);
    $audits = uc035Count($db, 'sif_audit_event');
    $commits = $db->commits;
    $data = (new FiscalAuditWorkspaceService())->query($db, $actor, $input, $config ?? uc035Config());
    uc035Same($before, uwBusinessDigest($db), 'Fiscal rows changed');
    uc035Same($audits + 1, uc035Count($db, 'sif_audit_event'), 'Each result needs its own trace');
    uc035Same($commits + 1, $db->commits, 'No result before durable audit commit');
    uc035Same(false, $db->inTransaction());
    uc035Same('uc035.v2', $data['contract_version']);
    $event = $db->prepare('SELECT * FROM sif_audit_event WHERE UUID_EVENT=?');
    $event->execute([$data['audit_event_uuid']]);
    $row = $event->fetch(PDO::FETCH_ASSOC);
    uc035Same($actor['request_id'], $row['REQUEST_ID']);
    uc035Same($actor['actor_id'], $row['ACTOR_ID']);
    uc035Same('READ', $row['RESULT']);
    uc035Same(match ($input['action']) {
        'search' => 'SEARCH_FISCAL_RECORDS', 'history' => 'VIEW_FISCAL_HISTORY',
        'record' => 'VIEW_FISCAL_RECORD', 'chain' => 'VERIFY_FISCAL_CHAIN',
        'export' => 'EXPORT_FISCAL_QUERY',
    }, $row['ACTION']);
    uwRedacted($data);
    return $data;
}

function uwFailure(Uc035TestPdo $db, int $status, array $input, ?array $actor = null,
    ?array $config = null, ?int $expectedAuditIncrease = null): void
{
    $fault = $db->fault;
    $db->fault = '';
    $before = uwBusinessDigest($db);
    $audits = uc035Count($db, 'sif_audit_event');
    $db->fault = $fault;
    try {
        uc035Error($status, fn () => (new FiscalAuditWorkspaceService())->query(
            $db, $actor ?? uc035Actor(), $input, $config ?? uc035Config()));
    } finally {
        $db->fault = '';
    }
    uc035Same($before, uwBusinessDigest($db), 'Failure changed fiscal rows');
    uc035Same(false, $db->inTransaction());
    $increase = $expectedAuditIncrease ?? (in_array($status, [403,404,409,422], true) ? 1 : 0);
    uc035Same($audits + $increase, uc035Count($db, 'sif_audit_event'), 'Failure audit durability');
}

function uwIds(array $records): array
{
    return array_column($records, 'ID');
}

function uwNoCursorKeys(mixed $data): void
{
    if (!is_array($data)) return;
    foreach ($data as $key => $value) {
        uwCheck(!in_array($key, ['cursor','next_cursor','queue_cursor','attempt_cursor'], true),
            'Export contains a cursor authenticator');
        uwNoCursorKeys($value);
    }
}

if (defined('UC035_WORKSPACE_FIXTURES_ONLY') && UC035_WORKSPACE_FIXTURES_ONLY === true) return;

uc035Test('Search exposes a bounded redacted page and explicit live AEAT consistency', function (): void {
    $db = uwFixture();
    $data = uwQuery($db, ['action' => 'search', 'limit' => 2]);
    uc035Same(['1','2'], uwIds($data['records']));
    uc035Same(true, $data['page']['has_more']);
    uwCheck(is_string($data['page']['next_cursor']), 'Missing continuation');
    uc035Same('4', $data['page']['anchor']['fiscal_order']);
    uc035Same('FISCAL_HIGH_WATERMARK_LIVE_AEAT', $data['page']['consistency']);
    uc035Same('factura_registres.DATE_CREATED', $data['page']['date_field']);
    // DATE_CREATED is a stored DATETIME without an offset; no connection time zone is asserted.
    uc035Same('STORED_DATETIME_NO_OFFSET', $data['page']['timezone']);
    uc035Same('UC035_REDACTED', $data['scope']['projection']);
    uc035Same(UC035_INVOICE, $data['records'][0]['UUID_FACTURA']);
    uc035Same(UC035_OTHER, $data['records'][1]['UUID_FACTURA']);
    uc035Same('OPEN_RECORD_FOR_TRANSPORT', $data['supplemental']);
});

foreach ([
    'invoice UUID' => [['uuid_factura' => UC035_INVOICE], ['1','3','4']],
    'record ID' => [['record_id' => '3'], ['3']],
    'invoice number exact' => [['number' => 'A-2026-002'], ['2']],
    'literal wildcard number' => [['number' => '%'], []],
    'SQL-looking number stays data' => [['number' => "' OR 1=1 --"], []],
] as $name => [$filters, $expected]) {
    uc035Test('Search filter ' . $name, function () use ($filters, $expected): void {
        $data = uwQuery(uwFixture(), ['action' => 'search', 'filters' => $filters]);
        uc035Same($expected, uwIds($data['records']));
        uc035Same(false, $data['page']['has_more']);
    });
}

uc035Test('AEAT filter uses each record state, not current invoice state', function (): void {
    $db = uwFixture();
    $db->exec("UPDATE factura SET ESTAT_AEAT='ACCEPTED'");
    $db->exec("UPDATE factura_registres SET ESTAT_AEAT='REJECTED' WHERE ID=3");
    $data = uwQuery($db, ['action'=>'search', 'filters'=>['uuid_factura'=>UC035_INVOICE, 'aeat_state'=>'REJECTED']]);
    uc035Same(['3'], uwIds($data['records']));
    uc035Same('REJECTED', $data['records'][0]['ESTAT_AEAT']);
});

uc035Test('Inclusive date range covers midnight and fractional final second only', function (): void {
    $db = uwFixture();
    foreach ([1=>'2026-10-28 00:00:00.000000',2=>'2026-10-28 23:59:59.999999',
        3=>'2026-10-29 00:00:00.000000',4=>'2026-10-27 23:59:59.999999'] as $id=>$date) {
        $db->prepare('UPDATE factura_registres SET DATE_CREATED=? WHERE ID=?')->execute([$date,$id]);
    }
    $data = uwQuery($db, ['action'=>'search','filters'=>['from'=>'2026-10-28','to'=>'2026-10-28']]);
    uc035Same(['1','2'], uwIds($data['records']));
});

uc035Test('Last supported calendar day remains searchable inclusively', function (): void {
    $db = uwFixture();
    $db->exec("UPDATE factura_registres SET DATE_CREATED='9999-12-31 23:59:59.999999' WHERE ID=1");
    $data = uwQuery($db, ['action'=>'search','filters'=>['from'=>'9999-12-31','to'=>'9999-12-31']]);
    uc035Same(['1'], uwIds($data['records']));
});

uc035Test('History uses global predecessors and declares page-only integrity', function (): void {
    $data = uwQuery(uwFixture(), ['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>2]);
    uc035Same(['1','3'], uwIds($data['records']));
    uc035Same('PASS', $data['records'][1]['integrity']['previous_link']);
    uc035Same(false, $data['chain']['full_chain_verified']);
    uc035Same('PAGE_AND_GLOBAL_NEIGHBOURS', $data['chain']['scope']);
    uc035Same(false, $data['page']['complete_history']);
});

uc035Test('1203-record history traverses every page beyond the old 1000-row cap', function (): void {
    $db = uwFixture();
    $added = uwAppendRecords($db, 1200);
    $expected = array_merge(['1','3','4'], $added);
    $seen = []; $cursor = null; $pages = 0;
    do {
        $input = ['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>100];
        if ($cursor !== null) $input['cursor'] = $cursor;
        $data = uwQuery($db, $input);
        $seen = array_merge($seen, uwIds($data['records']));
        ++$pages;
        uc035Same($pages === 1, $data['page']['starts_at_beginning']);
        uc035Same(false, $data['page']['complete_history']);
        uc035Same(false, $data['chain']['full_chain_verified']);
        $cursor = $data['page']['next_cursor'];
        uwCheck($pages < 20, 'Pagination did not terminate');
    } while ($data['page']['has_more']);
    uc035Same(13, $pages);
    uc035Same($expected, $seen);
    uc035Same(count($seen), count(array_unique($seen)), 'History repeated a record');
    uc035Same(null, $cursor);
    $chain = uwQuery($db, ['action'=>'chain'])['chain'];
    uc035Same('1204', $chain['record_count']);
    uc035Same('GLOBAL_SNAPSHOT', $chain['scope']);
    uc035Same(true, $chain['complete']);
    uc035Same(true, $chain['full_chain_verified']);
    uc035Same('PASS', $chain['status']);
});

foreach (['history','search'] as $action) {
    uc035Test('Nonpositive fiscal orders remain visible across ' . $action . ' pages', function () use ($action): void {
        $db=uwNonpositiveFixture();
        $input=['action'=>$action,'limit'=>1];
        if($action==='history') $input['uuid_factura']=UC035_INVOICE;
        $ids=[];$orders=[];$states=[];$pages=0;
        do {
            $data=uwQuery($db,$input);
            uc035Same(1,count($data['records']));
            $ids[]=$data['records'][0]['ID'];
            $orders[]=$data['records'][0]['FISCAL_ORDER'];
            $states[]=$data['records'][0]['integrity']['status'];
            if($action==='history') {
                uc035Same(false,$data['page']['complete_history']);
                if($pages<2) uc035Same('FAIL',$data['chain']['status']);
            }
            if($data['page']['has_more']) {
                uwCheck(is_string($data['page']['next_cursor']),'Corrupt order prevented continuation');
                $input['cursor']=$data['page']['next_cursor'];
            }
            uwCheck(++$pages<6,'Corrupt-order pagination did not terminate');
        } while($data['page']['has_more']);
        uc035Same($action==='history'?['1','3','4']:['1','3','2','4'],$ids);
        uc035Same([null,null],array_slice($orders,0,2));
        uc035Same(['FAIL','FAIL'],array_slice($states,0,2));
        uc035Same(null,$data['page']['next_cursor']);
    });
}

uc035Test('A complete history includes invalid orders and cannot falsely report PASS', function (): void {
    $data=uwQuery(uwNonpositiveFixture(),['action'=>'history','uuid_factura'=>UC035_INVOICE]);
    $ids=uwIds($data['records']);sort($ids,SORT_STRING);
    uc035Same(['1','3','4'],$ids);
    uc035Same(true,$data['page']['complete_history']);
    uc035Same('FAIL',$data['chain']['status']);
    uc035Same(false,$data['chain']['full_chain_verified']);
});

uc035Test('Exact positive record filter finds a record whose fiscal order is zero', function (): void {
    $data=uwQuery(uwNonpositiveFixture(),['action'=>'search','filters'=>['record_id'=>'3']]);
    uc035Same(['3'],uwIds($data['records']));
    uc035Same(null,$data['records'][0]['FISCAL_ORDER']);
    uc035Same('FAIL',$data['records'][0]['integrity']['status']);
});

foreach (['1','3'] as $recordId) {
    uc035Test('Record detail with nonpositive order ' . $recordId . ' is diagnostic, not unavailable', function () use ($recordId): void {
        $data=uwQuery(uwNonpositiveFixture(),['action'=>'record','record_id'=>$recordId]);
        uc035Same($recordId,$data['record']['ID']);
        uc035Same(null,$data['record']['FISCAL_ORDER']);
        uc035Same('FAIL',$data['record']['integrity']['status']);
        uc035Same('FAIL',$data['chain']['status']);
        $queues=array_column($data['queues']['items'],null,'ID');
        uc035Same('INVALID',$queues[$recordId]['binding']);
    });
}

uc035Test('Signed INT64 minimum order can continue to valid positive rows', function (): void {
    $db=uwFixture();
    $db->prepare('UPDATE factura_registres SET FISCAL_ORDER=? WHERE ID=1')->execute(['-9223372036854775808']);
    $first=uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>1]);
    uc035Same(['1'],uwIds($first['records']));
    uc035Same(null,$first['records'][0]['FISCAL_ORDER']);
    $next=uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>1,'cursor'=>$first['page']['next_cursor']]);
    uc035Same(['3'],uwIds($next['records']));
    uc035Same('-9223372036854775808',$next['page']['after_order']);
});

uc035Test('Nonpositive record primary IDs are visible as null with FAIL in paginated search', function (): void {
    $db=uwFixture();
    $db->exec('UPDATE factura_registres SET ID=-2 WHERE ID=1');
    $db->exec('UPDATE factura_registres SET ID=0 WHERE ID=3');
    $db->exec('UPDATE aeat_submission_attempt SET FACTURA_REGISTRE_ID=-2 WHERE ID=1');
    $input=['action'=>'search','limit'=>1];$ids=[];$states=[];
    do {
        $data=uwQuery($db,$input);
        $ids[]=$data['records'][0]['ID'];$states[]=$data['records'][0]['integrity']['status'];
        if($data['page']['has_more']) $input['cursor']=$data['page']['next_cursor'];
        uwCheck(count($ids)<6,'Invalid-ID pagination did not terminate');
    } while($data['page']['has_more']);
    uc035Same([null,'2',null,'4'],$ids);
    uc035Same('FAIL',$states[0]);uc035Same('FAIL',$states[2]);
});

foreach (['0','-2','-9223372036854775808'] as $badOrder) {
    uc035Test('Latest malformed order ' . $badOrder . ' and hash stay readable without raw hash disclosure', function () use ($badOrder): void {
        $db=uwSingleFixture();
        $db->prepare('UPDATE factura_registres SET FISCAL_ORDER=?,HASH_FACT=? WHERE ID=1')
            ->execute([$badOrder,'PRIVATE_CORRUPT_HASH_TEXT']);
        $data=uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE]);
        uc035Same(['1'],uwIds($data['records']));
        uc035Same('FAIL',$data['chain']['status']);
        uc035Same($badOrder,$data['page']['anchor']['fiscal_order']);
        uc035Same(false,$data['page']['anchor']['valid']);
        uc035Same(null,$data['page']['anchor']['hash']);
        uc035Same(null,$data['records'][0]['HASH_FACT']);
        uwCheck(preg_match('/^[a-f0-9]{64}$/D',$data['page']['anchor']['hash_fingerprint'])===1,
            'Opaque anchor fingerprint missing');
    });
}

uc035Test('Immutable high-water mark excludes appends between pages; restart sees them', function (): void {
    $db = uwFixture();
    $first = uwQuery($db, ['action'=>'search','limit'=>2]);
    uwAppendRecords($db, 1);
    $next = uwQuery($db, ['action'=>'search','limit'=>2,'cursor'=>$first['page']['next_cursor']]);
    uc035Same(['3','4'], uwIds($next['records']));
    uc035Same('4', $next['page']['anchor']['fiscal_order']);
    uc035Same(false, $next['page']['has_more']);
    $fresh = uwQuery($db, ['action'=>'search']);
    uc035Same(['1','2','3','4','5'], uwIds($fresh['records']));
});

uc035Test('Mutable AEAT state is refreshed between bounded fiscal pages', function (): void {
    $db = uwFixture();
    $first = uwQuery($db, ['action'=>'search','limit'=>2]);
    $db->exec("UPDATE factura_registres SET ESTAT_AEAT='UNCERTAIN' WHERE ID=3");
    $next = uwQuery($db, ['action'=>'search','limit'=>2,'cursor'=>$first['page']['next_cursor']]);
    uc035Same('UNCERTAIN', $next['records'][0]['ESTAT_AEAT']);
    uc035Same('FISCAL_HIGH_WATERMARK_LIVE_AEAT', $next['page']['consistency']);
});

foreach (['actor','roles','filter','limit','operation','tamper'] as $change) {
    uc035Test('Continuation rejects changed ' . $change, function () use ($change): void {
        $db = uwFixture();
        $first = uwQuery($db, ['action'=>'search','limit'=>1]);
        $request = ['action'=>'search','limit'=>1,'cursor'=>$first['page']['next_cursor']];
        $actor = uc035Actor();
        if ($change === 'actor') $actor['actor_id'] = 'Other auditor';
        if ($change === 'roles') $actor['roles'][] = 'EXTRA_ROLE';
        if ($change === 'filter') $request['filters'] = ['record_id'=>'1'];
        if ($change === 'limit') $request['limit'] = 2;
        if ($change === 'operation') $request = ['action'=>'history','uuid_factura'=>UC035_INVOICE,
            'limit'=>1,'cursor'=>$first['page']['next_cursor']];
        if ($change === 'tamper') $request['cursor'][0] = $request['cursor'][0] === 'A' ? 'B' : 'A';
        uwFailure($db, 422, $request, $actor);
        uc035Same('INVALID_REQUEST', $db->query('SELECT RESULT FROM sif_audit_event ORDER BY rowid DESC LIMIT 1')->fetchColumn());
    });
}

uc035Test('Changed persisted anchor requires a fresh query and audited 409', function (): void {
    $db = uwFixture();
    $first = uwQuery($db, ['action'=>'search','limit'=>1]);
    $db->exec("UPDATE factura_registres SET HASH_FACT='" . str_repeat('0',64) . "' WHERE ID=4");
    uwFailure($db, 409, ['action'=>'search','limit'=>1,'cursor'=>$first['page']['next_cursor']]);
    uc035Same('STALE_QUERY', $db->query('SELECT RESULT FROM sif_audit_event ORDER BY rowid DESC LIMIT 1')->fetchColumn());
});

uc035Test('Record detail shows byte digests and exact selected ID without raw technical bytes', function (): void {
    $db = uwFixture();
    $data = uwQuery($db, ['action'=>'record','record_id'=>'1']);
    $row = $db->query('SELECT PAYLOAD_JSON,XML_PAYLOAD FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    uc035Same('1', $data['record']['ID']);
    uc035Same(hash('sha256',$row['PAYLOAD_JSON']), $data['technical']['payload']['sha256']);
    uc035Same(hash('sha256',$row['XML_PAYLOAD']), $data['technical']['xml']['sha256']);
    uc035Same(false, $data['technical']['xml']['verified']);
    uc035Same('RECORDED', $data['technical']['xml']['status']);
    uc035Same('100.00', $data['technical']['payload']['totals']['total']);
    uc035Same('2', $data['technical']['payload']['line_count']);
    uc035Same('INVOICE_TRANSPORT', $data['queues']['scope']);
    uc035Same(['BOUND','OTHER_RECORD','OTHER_RECORD'], array_column($data['queues']['items'],'binding'));
});

uc035Test('Record IDs above JavaScript exact integer range remain decimal strings', function (): void {
    $db = uwFixture();
    uwAppendRecords($db, 1, '9007199254740993');
    $data = uwQuery($db, ['action'=>'record','record_id'=>'9007199254740993']);
    uc035Same('9007199254740993', $data['record']['ID']);
    uc035Same('9007199254740993', $data['technical']['record']['ID']);
    $search = uwQuery($db, ['action'=>'search','filters'=>['record_id'=>'9007199254740993']]);
    uc035Same(['9007199254740993'], uwIds($search['records']));
});

uc035Test('Adjacent BIGINT record IDs and signed maximum never alias in filters or detail', function (): void {
    $db=uwFixture();
    $map=[1=>'9007199254740993',3=>'9007199254740994',4=>'9223372036854775807'];
    foreach($map as $old=>$new) {
        $db->prepare('UPDATE factura_registres SET ID=? WHERE ID=?')->execute([$new,$old]);
    }
    $db->prepare('UPDATE aeat_submission_attempt SET FACTURA_REGISTRE_ID=? WHERE ID=1')->execute([$map[1]]);
    foreach($map as $id) {
        $search=uwQuery($db,['action'=>'search','filters'=>['record_id'=>$id]]);
        uc035Same([$id],uwIds($search['records']));
        $detail=uwQuery($db,['action'=>'record','record_id'=>$id]);
        uc035Same($id,$detail['record']['ID']);
        uc035Same($id,$detail['technical']['record']['ID']);
    }
    $first=uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>1]);
    $second=uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>1,'cursor'=>$first['page']['next_cursor']]);
    $last=uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>1,'cursor'=>$second['page']['next_cursor']]);
    uc035Same(array_values($map),array_merge(uwIds($first['records']),uwIds($second['records']),uwIds($last['records'])));
});

uc035Test('2002 queues and 5002 attempts on one record all remain reachable', function (): void {
    $db = uwSingleFixture();
    uwAddTransport($db, 2002, 5002);
    $queues = []; $attempts = []; $queueDone = false; $attemptDone = false;
    $queueCursor = null; $attemptCursor = null; $pages = 0;
    do {
        $input = ['action'=>'record','record_id'=>'1','limit'=>100];
        if ($queueCursor !== null) $input['queue_cursor'] = $queueCursor;
        if ($attemptCursor !== null) $input['attempt_cursor'] = $attemptCursor;
        $data = uwQuery($db, $input);
        if (!$queueDone) {
            $queues = array_merge($queues, array_column($data['queues']['items'],'ID'));
            $queueDone = !$data['queues']['has_more'];
            if (!$queueDone) $queueCursor = $data['queues']['next_cursor'];
        }
        if (!$attemptDone) {
            $attempts = array_merge($attempts, array_column($data['attempts']['items'],'ID'));
            $attemptDone = !$data['attempts']['has_more'];
            if (!$attemptDone) $attemptCursor = $data['attempts']['next_cursor'];
        }
        uc035Same('2002', $data['queues']['upper_id']);
        uc035Same('5002', $data['attempts']['upper_id']);
        uc035Same('ID_HIGH_WATERMARK_LIVE_TRANSPORT', $data['attempts']['consistency']);
        foreach (array_merge($data['queues']['items'], $data['attempts']['items']) as $item) {
            uc035Same('BOUND', $item['binding']);
        }
        uwCheck(++$pages <= 52, 'Transport pagination did not terminate');
    } while (!$queueDone || !$attemptDone);
    uc035Same(array_map('strval',range(1,2002)), $queues);
    uc035Same(array_map('strval',range(1,5002)), $attempts);
    uc035Same(51, $pages);
});

uc035Test('Queue and attempt cursors cannot be swapped or reused on another record', function (): void {
    $db = uwSingleFixture(); uwAddTransport($db, 3, 3);
    $first = uwQuery($db, ['action'=>'record','record_id'=>'1','limit'=>1]);
    uwFailure($db,422,['action'=>'record','record_id'=>'1','limit'=>1,
        'queue_cursor'=>$first['attempts']['next_cursor']]);
    uwAppendRecords($db, 1);
    uwFailure($db,422,['action'=>'record','record_id'=>'2','limit'=>1,
        'queue_cursor'=>$first['queues']['next_cursor']]);
});

uc035Test('Negative and zero queue IDs remain visible before the following positive queue', function (): void {
    $db=uwFixture();
    $db->exec('UPDATE fiscal_queue SET ID=-2 WHERE ID=1');
    $db->exec('UPDATE fiscal_queue SET ID=0 WHERE ID=3');
    $db->exec('UPDATE aeat_submission_attempt SET FISCAL_QUEUE_ID=-2 WHERE ID=1');
    $input=['action'=>'record','record_id'=>'1','limit'=>1];$ids=[];$bindings=[];$after=[];
    do {
        $data=uwQuery($db,$input);
        uc035Same(1,count($data['queues']['items']));
        $ids[]=$data['queues']['items'][0]['ID'];$bindings[]=$data['queues']['items'][0]['binding'];
        $after[]=$data['queues']['after_id'];
        uc035Same(false,$data['queues']['complete']);
        if($data['queues']['has_more']) $input['queue_cursor']=$data['queues']['next_cursor'];
        uwCheck(count($ids)<5,'Invalid queue pagination did not terminate');
    } while($data['queues']['has_more']);
    uc035Same([null,null,'4'],$ids);
    uc035Same(['INVALID','INVALID','OTHER_RECORD'],$bindings);
    uc035Same(['0','-2','0'],$after);
});

uc035Test('Negative and zero attempt IDs remain visible before the following positive attempt', function (): void {
    $db=uwSingleFixture();uwAddTransport($db,1,3);
    $db->exec('UPDATE aeat_submission_attempt SET ID=-2 WHERE ID=1');
    $db->exec('UPDATE aeat_submission_attempt SET ID=0 WHERE ID=2');
    $input=['action'=>'record','record_id'=>'1','limit'=>1];$ids=[];$bindings=[];$after=[];
    do {
        $data=uwQuery($db,$input);
        uc035Same(1,count($data['attempts']['items']));
        $ids[]=$data['attempts']['items'][0]['ID'];$bindings[]=$data['attempts']['items'][0]['binding'];
        $after[]=$data['attempts']['after_id'];
        uc035Same(false,$data['attempts']['complete']);
        if($data['attempts']['has_more']) $input['attempt_cursor']=$data['attempts']['next_cursor'];
        uwCheck(count($ids)<5,'Invalid attempt pagination did not terminate');
    } while($data['attempts']['has_more']);
    uc035Same([null,null,'3'],$ids);
    uc035Same(['INVALID','INVALID','BOUND'],$bindings);
    uc035Same(['0','-2','0'],$after);
});

uc035Test('Signed transport key extremes keep all rows and exact positive identities', function (): void {
    $db=uwSingleFixture();uwAddTransport($db,4,4);
    $keys=['-9223372036854775808','9007199254740993','9007199254740994','9223372036854775807'];
    foreach($keys as $index=>$key) {
        $db->prepare('UPDATE fiscal_queue SET ID=? WHERE ID=?')->execute([$key,$index+1]);
        $db->prepare('UPDATE aeat_submission_attempt SET ID=? WHERE ID=?')->execute([$key,$index+1]);
    }
    // Use one valid queue for all attempts; only the primary-key anomaly invalidates the first attempt.
    $db->prepare('UPDATE aeat_submission_attempt SET FISCAL_QUEUE_ID=?')->execute([$keys[1]]);
    $input=['action'=>'record','record_id'=>'1','limit'=>1];$queues=[];$attempts=[];
    do {
        $data=uwQuery($db,$input);
        $queues[]=$data['queues']['items'][0]['ID'];$attempts[]=$data['attempts']['items'][0]['ID'];
        uc035Same('9223372036854775807',$data['queues']['upper_id']);
        uc035Same('9223372036854775807',$data['attempts']['upper_id']);
        if($data['queues']['has_more']) $input['queue_cursor']=$data['queues']['next_cursor'];
        if($data['attempts']['has_more']) $input['attempt_cursor']=$data['attempts']['next_cursor'];
        uwCheck(count($queues)<6,'Extreme key pagination did not terminate');
    } while($data['queues']['has_more'] || $data['attempts']['has_more']);
    uc035Same([null,...array_slice($keys,1)],$queues);
    uc035Same([null,...array_slice($keys,1)],$attempts);
});

uc035Test('An entirely nonpositive transport collection is diagnosed instead of hidden', function (): void {
    $db=uwSingleFixture();
    $db->exec('UPDATE fiscal_queue SET ID=-1 WHERE ID=1');
    $db->exec('UPDATE aeat_submission_attempt SET ID=-1,FISCAL_QUEUE_ID=-1 WHERE ID=1');
    $data=uwQuery($db,['action'=>'record','record_id'=>'1']);
    foreach(['queues','attempts'] as $kind) {
        uc035Same(1,count($data[$kind]['items']));
        uc035Same(null,$data[$kind]['items'][0]['ID']);
        uc035Same('INVALID',$data[$kind]['items'][0]['binding']);
        uc035Same('-1',$data[$kind]['upper_id']);
        uc035Same(true,$data[$kind]['complete']);
    }
});

uc035Test('A new transport row after a first page is excluded until a new query', function (): void {
    $db = uwSingleFixture(); uwAddTransport($db, 2, 2);
    $first = uwQuery($db,['action'=>'record','record_id'=>'1','limit'=>1]);
    $json = $db->query('SELECT PAYLOAD_JSON FROM factura_registres WHERE ID=1')->fetchColumn();
    $db->prepare("INSERT INTO fiscal_queue VALUES (3,?,?, 'PENDING',0,NULL,NULL,NULL)")->execute([UC035_INVOICE,$json]);
    $next = uwQuery($db,['action'=>'record','record_id'=>'1','limit'=>1,
        'queue_cursor'=>$first['queues']['next_cursor']]);
    uc035Same(['2'],array_column($next['queues']['items'],'ID'));
    uc035Same(false,$next['queues']['has_more']);
    uc035Same('2',$next['queues']['upper_id']);
    uc035Same('3',uwQuery($db,['action'=>'record','record_id'=>'1'])['queues']['upper_id']);
});

uc035Test('Malformed queue JSON and orphan attempt remain visible as INVALID', function (): void {
    $db = uwFixture();
    $db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON='{broken' WHERE ID=1");
    $db->exec('UPDATE aeat_submission_attempt SET FACTURA_REGISTRE_ID=999 WHERE ID=1');
    $data = uwQuery($db,['action'=>'record','record_id'=>'1']);
    uc035Same('INVALID',$data['queues']['items'][0]['binding']);
    uc035Same(null,$data['queues']['items'][0]['STATUS']);
    uc035Same('INVALID',$data['attempts']['items'][0]['binding']);
    uc035Same(null,$data['attempts']['items'][0]['STATUS']);
    uwCheck(in_array('QUEUE_BINDING_INVALID',$data['warnings'],true),'Queue corruption not reported');
    uwCheck(in_array('ATTEMPT_BINDING_INVALID',$data['warnings'],true),'Orphan attempt not reported');
});

uc035Test('Queue with overflowing frozen order is visible as INVALID, not an outage', function (): void {
    $db = uwFixture();
    $payload = json_decode($db->query('SELECT PAYLOAD_JSON FROM fiscal_queue WHERE ID=1')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    $payload['fiscal_order'] = '9223372036854775808';
    $db->prepare('UPDATE fiscal_queue SET PAYLOAD_JSON=? WHERE ID=1')->execute([uwJson($payload)]);
    $data = uwQuery($db,['action'=>'record','record_id'=>'1']);
    uc035Same('INVALID',$data['queues']['items'][0]['binding']);
    uc035Same('INVALID',$data['attempts']['items'][0]['binding']);
});

uc035Test('Attempt with null record relation remains visible through its invoice queue', function (): void {
    $db = uwFixture();
    $db->exec('UPDATE aeat_submission_attempt SET FACTURA_REGISTRE_ID=NULL WHERE ID=1');
    $data = uwQuery($db,['action'=>'record','record_id'=>'1']);
    uc035Same(1,count($data['attempts']['items']));
    uc035Same('1',$data['attempts']['items'][0]['ID']);
    uc035Same('INVALID',$data['attempts']['items'][0]['binding']);
    uc035Same(null,$data['attempts']['items'][0]['STATUS']);
    uc035Same(null,$data['attempts']['items'][0]['FACTURA_REGISTRE_ID']);
    uwCheck(in_array('ATTEMPT_BINDING_INVALID',$data['warnings'],true),'Null relation was not reported');
});

uc035Test('A broken global chain is returned as audited FAIL rather than successful verification', function (): void {
    $db = uwFixture();
    $db->exec("UPDATE factura_registres SET PAYLOAD_JSON='{}' WHERE ID=2");
    $data = uwQuery($db,['action'=>'chain']);
    uc035Same('FAIL',$data['chain']['status']);
    uc035Same(false,$data['chain']['full_chain_verified']);
    uwCheck(count($data['chain']['issues'])>0,'Missing integrity findings');
    $changes = json_decode($db->query('SELECT CHANGESET_JSON FROM sif_audit_event')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    uc035Same('FAIL',$changes['integrity_status']);
    uc035Same(false,$changes['full_chain_verified']);
});

uc035Test('Global count mismatch returns an audited incomplete FAIL without partial PASS', function (): void {
    $db=uwIncompleteChainFixture();
    uc035Same(201,uc035Count($db,'factura_registres'));
    $data=uwQuery($db,['action'=>'chain']);
    uc035Same('FAIL',$data['chain']['status']);
    uc035Same(false,$data['chain']['complete']);
    uc035Same(false,$data['chain']['full_chain_verified']);
    uc035Same('200',$data['chain']['record_count']);
    uwCheck(in_array('GLOBAL_RECORD_COUNT_MISMATCH',array_column($data['chain']['issues'],'code'),true),
        'Missing incomplete-scan evidence');
    $audit=json_decode($db->query('SELECT CHANGESET_JSON FROM sif_audit_event')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    uc035Same('FAIL',$audit['integrity_status']);
    uc035Same(false,$audit['full_chain_verified']);
});

foreach (['search','history','record'] as $operation) {
    uc035Test('Actual ' . $operation . ' export bytes match hash and durable reason metadata', function () use ($operation): void {
        $db = uwFixture(); $actor = uc035Actor();
        $query = ['action'=>$operation,'limit'=>1];
        if ($operation==='history') $query['uuid_factura']=UC035_INVOICE;
        if ($operation==='record') $query['record_id']='1';
        $data = uwQuery($db,['action'=>'export','query'=>$query,'reason'=>'Revisió trimestral'],$actor);
        $export = $data['export'];
        uc035Same(hash('sha256',$export['content']),$export['sha256']);
        uc035Same(strlen($export['content']),$export['bytes']);
        uc035Same('uc035-'.$actor['request_id'].'.json',$export['filename']);
        uc035Same('SELECTED_QUERY_PAGE',$export['scope']);
        $file = json_decode($export['content'],true,512,JSON_THROW_ON_ERROR);
        uc035Same('uc035.export.v1',$file['contract_version']);
        uc035Same('Revisió trimestral',$file['metadata']['reason']);
        uc035Same($actor['actor_id'],$file['metadata']['authorized_by']);
        uc035Same($actor['request_id'],$file['metadata']['request_id']);
        uc035Same($operation,$file['data']['operation']);
        uwNoCursorKeys($file);
        $stored = json_decode($db->query('SELECT CHANGESET_JSON FROM sif_audit_event')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
        uc035Same('FISCAL_QUERY_EXPORT',$db->query('SELECT RESOURCE_TYPE FROM sif_audit_event')->fetchColumn());
        uc035Same($export['sha256'],$stored['export']['sha256']);
        uc035Same('Revisió trimestral',$stored['export']['reason']);
        uwCheck(!array_key_exists('content',$stored['export']),'Audit duplicated exported bytes');
        uwNoCursorKeys($stored);
    });
}

uc035Test('Export of a continuation is scoped to that page and strips its authenticators', function (): void {
    $db=uwFixture();$first=uwQuery($db,['action'=>'search','limit'=>1]);
    $data=uwQuery($db,['action'=>'export','query'=>['action'=>'search','limit'=>1,
        'cursor'=>$first['page']['next_cursor']],'reason'=>'Continuació motivada']);
    $file=json_decode($data['export']['content'],true,512,JSON_THROW_ON_ERROR);
    uc035Same(['2'],uwIds($file['data']['records']));
    uc035Same(false,$file['data']['page']['starts_at_beginning']);
    uwNoCursorKeys($file);
    uwCheck(!str_contains($data['export']['content'],$first['page']['next_cursor']),'File leaked incoming cursor');
});

uc035Test('Export audit identifies first and continued selection without retaining raw cursors', function (): void {
    $db=uwFixture();
    $first=uwQuery($db,['action'=>'search','limit'=>1]);
    $firstExport=uwQuery($db,['action'=>'export','query'=>['action'=>'search','limit'=>1],'reason'=>'Page one']);
    $nextExport=uwQuery($db,['action'=>'export','query'=>['action'=>'search','limit'=>1,
        'cursor'=>$first['page']['next_cursor']],'reason'=>'Page two']);
    uc035Same(['1'],$firstExport['export']['selection']['record_ids']);
    uc035Same(['2'],$nextExport['export']['selection']['record_ids']);
    uc035Same('0',$firstExport['export']['selection']['record_page']['after_order']);
    uc035Same('1',$nextExport['export']['selection']['record_page']['after_order']);
    uc035Same(true,$nextExport['export']['selection']['record_page']['has_more']);
    uwCheck($firstExport['export']['selection']['query_sha256']!==$nextExport['export']['selection']['query_sha256'],
        'Different selected pages lost their query evidence');
    $events=$db->query("SELECT CHANGESET_JSON FROM sif_audit_event WHERE ACTION='EXPORT_FISCAL_QUERY' ORDER BY rowid")
        ->fetchAll(PDO::FETCH_COLUMN);
    uc035Same(2,count($events));
    foreach($events as $index=>$json) {
        $changes=json_decode($json,true,512,JSON_THROW_ON_ERROR);
        uc035Same('1',$changes['record_count']);
        uc035Same([(string)($index+1)],$changes['export']['selection']['record_ids']);
        uc035Same((string)$index,$changes['export']['selection']['record_page']['after_order']);
        uwNoCursorKeys($changes);
        uwCheck(!str_contains($json,$first['page']['next_cursor']),'Audit leaked raw cursor');
    }
});

foreach ([
    ['action'=>'history','uuid_factura'=>UC035_MISSING],
    ['action'=>'record','record_id'=>'999'],
] as $input) {
    uc035Test('Unknown ' . $input['action'] . ' is an audited 404', function () use ($input): void {
        uwFailure(uwFixture(),404,$input);
    });
}
foreach (['search','history','record','chain','export'] as $operation) {
    uc035Test('Unconfigured internal scope denies ' . $operation . ' without a fiscal read', function () use ($operation): void {
        $db=uwFixture();$config=uc035Config();$config['uc035']['internal_read_roles']=[];
        $request=match($operation) {
            'history'=>['action'=>'history','uuid_factura'=>UC035_INVOICE],
            'record'=>['action'=>'record','record_id'=>'1'],
            'export'=>['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review'],
            default=>['action'=>$operation],
        };
        $db->prepared=[];
        uwFailure($db,403,$request,null,$config);
        foreach($db->prepared as $sql) {
            uwCheck(!str_contains($sql,'FROM factura') && !str_contains($sql,'FROM fiscal_queue')
                && !str_contains($sql,'FROM aeat_submission_attempt'),'Denied scope read fiscal rows');
        }
    });
}
uc035Test('PDF-only external scope and browser-provided grant do not become fiscal read permission', function (): void {
    $db=uwFixture();
    $actor=uc035Actor(['roles'=>['EXTERNAL_PDF'],'invoice_scope'=>['invoices'=>[UC035_INVOICE=>'FULL']],
        'invoice_scope_source'=>'UC080_DOCUMENT_GRANT']);
    $config=uc035Config();$config['aeat']['read_roles'][]='EXTERNAL_PDF';
    uwFailure($db,403,['action'=>'search'],$actor,$config);
    uwFailure($db,422,['action'=>'search','grant'=>'forged']);
});
uc035Test('Internal scope requires intersection with the shared read-role configuration', function (): void {
    $db=uwFixture();$config=uc035Config();$config['aeat']['read_roles']=[];
    uwFailure($db,403,['action'=>'search'],null,$config);
});

foreach (['prepare_false','prepare_throw','execute_false','execute_throw','fetch_error','fetch_throw'] as $fault) {
    uc035Test('Workspace SELECT ' . $fault . ' cannot masquerade as an empty page', function () use ($fault): void {
        $db=uwFixture();$db->fault=$fault;$db->target='f.NUM_VISIBLE AS INVOICE_NUMBER';
        uwFailure($db,503,['action'=>'search']);
    });
}
foreach (['search','record','chain','export'] as $operation) {
    uc035Test('Ignored audit INSERT blocks all ' . $operation . ' data or file bytes', function () use ($operation): void {
        $db=uwFixture();
        $db->exec('CREATE TRIGGER ignored_access BEFORE INSERT ON sif_audit_event BEGIN SELECT RAISE(IGNORE); END');
        $request=match($operation) {
            'record'=>['action'=>'record','record_id'=>'1'],
            'export'=>['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review'],
            default=>['action'=>$operation],
        };
        uwFailure($db,503,$request);
    });
}
uc035Test('Export reason or actor altered by persistence blocks release', function (): void {
    $db=uwFixture();
    $db->exec("CREATE TRIGGER altered_access AFTER INSERT ON sif_audit_event BEGIN
        UPDATE sif_audit_event SET ACTOR_ID='other',CHANGESET_JSON='{}' WHERE UUID_EVENT=NEW.UUID_EVENT; END");
    uwFailure($db,503,['action'=>'export','query'=>['action'=>'search'],'reason'=>'Review']);
});
foreach (['commit_false','commit_throw','commit_unclosed','commit_false_after','commit_throw_after'] as $fault) {
    uc035Test('Export with ' . $fault . ' releases no file bytes', function () use ($fault): void {
        $db=uwFixture();$db->fault=$fault;
        uwFailure($db,503,['action'=>'export','query'=>['action'=>'record','record_id'=>'1'],'reason'=>'Review'],
            null,null,str_ends_with($fault,'_after')?1:0);
    });
}

uc035Test('Real signed handler dispatches all five read operations with durable claims', function (): void {
    $db=uwFixture();$before=uwBusinessDigest($db);$handler=new FiscalAuditQueryHandler();
    $inputs=[
        ['action'=>'search'],
        ['action'=>'history','uuid_factura'=>UC035_INVOICE],
        ['action'=>'record','record_id'=>'1'],
        ['action'=>'chain'],
        ['action'=>'export','query'=>['action'=>'search'],'reason'=>'Signed audit'],
    ];
    foreach($inputs as $index=>$input) {
        $body=uwJson($input);$server=uc035Signed($body);
        $response=$handler->handle($db,uc035Config(),$server,$body);
        uc035Same(true,$response['ok']);uc035Same($input['action'],$response['data']['operation']);
        uc035Same($index+1,uc035Count($db,'sif_audit_event'));
        uc035Same($index+1,uc035Count($db,'internal_api_request'));
        uc035Same(false,$db->inTransaction());
        uwRedacted($response);
        uc035Error(409,fn()=>$handler->handle($db,uc035Config(),$server,$body));
        uc035Same($index+1,uc035Count($db,'sif_audit_event'));
    }
    uc035Same($before,uwBusinessDigest($db));
});
uc035Test('Signed v2 continuation and Unicode reason can exceed the legacy 1024-byte limit', function (): void {
    $db=uwSingleFixture();uwAddTransport($db,3,3);
    $first=uwQuery($db,['action'=>'record','record_id'=>'1','limit'=>1]);
    $input=['action'=>'export','query'=>['action'=>'record','record_id'=>'1','limit'=>1,
        'queue_cursor'=>$first['queues']['next_cursor'],'attempt_cursor'=>$first['attempts']['next_cursor']],
        'reason'=>str_repeat('è',240)];
    $body=uwJson($input);
    uwCheck(strlen($body)>1024 && strlen($body)<=FiscalAuditQueryHandler::MAX_BODY_BYTES,'Fixture must exercise v2 request bound');
    $result=(new FiscalAuditQueryHandler())->handle($db,uc035Config(),uc035Signed($body),$body);
    uc035Same('export',$result['data']['operation']);
    uc035Same(1,uc035Count($db,'internal_api_request'));
    uc035Same(2,uc035Count($db,'sif_audit_event'));
    uwNoCursorKeys(json_decode($result['data']['export']['content'],true,512,JSON_THROW_ON_ERROR));
});

echo "UC035 workspace native SQLite: {$passed} PASS, {$failed} FAIL; synthetic fixtures only, no environment migrations.\n";
exit($failed===0?0:1);
