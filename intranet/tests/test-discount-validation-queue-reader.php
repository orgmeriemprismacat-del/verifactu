<?php
declare(strict_types=1);

/** Synthetic statements only. No MySQL, private data, SMTP or SIF transport. */
final class ConnexioWeb
{
    public array $rows = [];
    public array $calls = [];
    public string $failure = '';
    public ?int $reportedCount = null;
    public function prepare(string $sql): QueueFixtureStatement
    {
        if (!str_starts_with($sql, 'SELECT ') || preg_match('/\b(UPDATE|INSERT|DELETE|OUTFILE|GET_LOCK)\b/i', $sql)) {
            throw new RuntimeException('Fixture forbids writes');
        }
        $this->calls[] = ['sql' => $sql, 'types' => '', 'parameters' => []];
        return new QueueFixtureStatement($this);
    }
}
final class QueueFixtureStatement
{
    public int $num_rows;
    public int $errno = 0;
    private array $bindings = [];
    private int $position = 0;
    public function __construct(private ConnexioWeb $db)
    {
        $this->num_rows = $db->reportedCount ?? count($db->rows);
    }
    public function bind_param(string $types, mixed &...$values): bool
    {
        $index = count($this->db->calls) - 1;
        $this->db->calls[$index]['types'] = $types;
        $this->db->calls[$index]['parameters'] = array_map(static fn($value) => $value, $values);
        return $this->db->failure !== 'bind_param';
    }
    public function execute(): bool { return $this->db->failure !== 'execute'; }
    public function store_result(): bool { return $this->db->failure !== 'store'; }
    public function bind_result(mixed &...$values): bool
    {
        $this->bindings =& $values;
        return $this->db->failure !== 'bind_result';
    }
    public function fetch(): ?bool
    {
        if ($this->db->failure === 'fetch') return false;
        if ($this->db->failure === 'early_eof') return null;
        if ($this->position >= count($this->db->rows)) {
            if ($this->db->failure === 'errno') $this->errno = 123;
            return null;
        }
        foreach ($this->db->rows[$this->position++] as $index => $value) {
            $this->bindings[$index] = $value;
        }
        return true;
    }
}
require dirname(__DIR__) . '/app/DiscountValidationQueueReader.php';

$checks = 0;
$check = static function (bool $okay, string $label) use (&$checks): void {
    if (!$okay) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};
$denied = static function (callable $run, int $status, string $label) use ($check): void {
    try { $run(); } catch (RuntimeException $error) {
        $check($error->getCode() === $status, $label); return;
    }
    throw new RuntimeException('FAIL unexpectedly accepted ' . $label);
};
$row = static fn(int $id, int|null $type = 5, string $course = 'COURSE'): array =>
    [$id, 'Ada', 'O’Neil', 'DOC-FIXTURE', 'student@example.test', $type,
        2026, '11', $course, '1', 0, 0, 1, 1];
$all = ['NOVICE' => true, 'USOC' => true, 'DOCUMENTARY' => true];
$reader = new DiscountValidationQueueReader(str_repeat('a', 64));
$db = new ConnexioWeb();
$empty = $reader->pending($db, 'discounts');
$check($empty === ['kind'=>'discounts','entries'=>[],'has_more'=>false,'next_cursor'=>null], 'empty queue is explicit');
$sql = $db->calls[0]['sql'];
$check(str_contains($sql, "i.VALID_DESC=0 AND UPPER(i." . chr(96) . "INSC CURS" . chr(96) . ") IN ('0','1')")
    && str_contains($sql, 'ORDER BY i.COGNOMS,i.NOM,i.TIPUS_DESC,i.ID LIMIT 51'),
    'original active pending filter and deterministic surname order');
$check(!str_contains($sql, 'JOIN') && !str_contains($sql, 'i.TIPUS_DESC IN'),
    'all legacy categories remain visible without SIF joins');

$db = new ConnexioWeb();
foreach ([4,5,6,7,8,0,11] as $index => $type) $db->rows[] = $row($index + 1, $type);
$page = $reader->pending($db, 'discounts', '', $all);
$check(count($page['entries']) === 7, 'USOC and all documentary and unsupported types stay listed');
$entry = $page['entries'][1];
$check($entry['name'] === 'Ada' && $entry['surname'] === 'O’Neil'
    && $entry['dni'] === 'DOC-FIXTURE' && $entry['email'] === 'student@example.test'
    && $entry['course'] === 'COURSE' && $entry['edition'] === '2026-11',
    'original authorized columns are separate');
$check($page['entries'][0]['decision_channel'] === 'USOC'
    && $page['entries'][0]['can_start_decision'] === true, 'USOC candidate channel');
foreach (array_slice($page['entries'], 1, 4) as $entry) {
    $check($entry['decision_channel'] === 'DOCUMENTARY' && $entry['can_start_decision'] === true,
        'documentary candidate does not invent missing SIF case');
}
$check($page['entries'][5]['decision_channel'] === null
    && !$page['entries'][5]['can_start_decision'], 'unsupported type visible but no mutation candidate');
$safeKeys = ['id_insc','name','surname','dni','email','discount_type','course','edition',
    'legacy_status','state','record_unambiguous','record_count','can_start_decision',
    'decision_channel','decision_unavailable_reason'];
$check(array_keys($page['entries'][0]) === $safeKeys, 'no document paths, SIF identity, prices or payment tokens');
$readonly = $reader->pending($db, 'discounts')['entries'];
$check(count(array_filter($readonly, static fn(array $x): bool => $x['can_start_decision'])) === 0,
    'READ rows cannot advertise a decision');

$db = new ConnexioWeb();$db->rows = [$row(1)];
foreach (['READ_ONLY','DOCUMENTARY_LOOKUP_DISABLED','DOCUMENTARY_REVIEW_DISABLED',
    'DOCUMENTARY_PROJECTION_DISABLED','ENVIRONMENT_UNAVAILABLE','RUNTIME_UNAVAILABLE'] as $reason) {
    $entry=$reader->pending($db,'discounts','',[
        'CAN_WRITE'=>$reason!=='READ_ONLY','DOCUMENTARY'=>false,'REASONS'=>['DOCUMENTARY'=>$reason],
    ])['entries'][0];
    $check(!$entry['can_start_decision'] && $entry['decision_unavailable_reason']===$reason,
        'public current availability reason preserved: '.$reason);
}
$entry=$reader->pending($db,'discounts','',[
    'CAN_WRITE'=>true,'DOCUMENTARY'=>false,'REASONS'=>['DOCUMENTARY'=>'private exception or secret'],
])['entries'][0];
$check($entry['decision_unavailable_reason']==='DECISION_UNAVAILABLE',
    'arbitrary runtime error text cannot escape in public readiness reason');
$db->rows[0][9]='BAIXA';
$entry=$reader->detail($db,'discounts',1,['CAN_WRITE'=>false,'DOCUMENTARY'=>false]);
$check($entry['decision_unavailable_reason']==='ENROLLMENT_NOT_ACTIVE',
    'inactive enrollment is actionable data diagnosis ahead of general WRITE availability');
$db->rows[0][9]='1';$db->rows[0][10]=1;$db->rows[0][11]=1;$db->rows[0][13]=0;
$entry=$reader->detail($db,'discounts',1,['CAN_WRITE'=>false,'DOCUMENTARY'=>false]);
$check($entry['decision_unavailable_reason']==='NOT_PENDING' && $entry['state']==='VALIDATED',
    'a finalized retry detail stays distinguishable from configuration disabled');

$db = new ConnexioWeb();
$db->rows = [$row(1, 0, 'JASOM'), $row(2, 4, 'OTHER'), $row(3, 5, 'JASOM')];
$db->rows[2][10] = 0; $db->rows[2][11] = 1; $db->rows[2][12] = 2;
$novices = $reader->pending($db, 'novices', '', $all)['entries'];
$check(count($novices) === 3 && $novices[1]['course'] === 'OTHER', 'non-JASOM original pending row retained');
$check($novices[0]['can_start_decision'] === true && $novices[0]['decision_channel'] === 'NOVICE',
    'unambiguous pending JASOM candidate');
$check($novices[1]['can_start_decision'] === true
    && $novices[1]['decision_channel'] === 'NOVICE'
    && $novices[1]['decision_unavailable_reason'] === null,
    'non-JASOM administrative validation is available without promotional rights');
$check($novices[2]['record_count'] === 2 && $novices[2]['record_unambiguous'] === false
    && $novices[2]['state'] === 'REVIEW_REQUIRED' && !$novices[2]['can_start_decision'],
    'pending and finalized duplicate cannot look like one pending decision');
$sql = $db->calls[0]['sql'];
$check(str_contains($sql, 'INNER JOIN inscripcions') && str_contains($sql, 'HAVING SUM(CASE WHEN r.VALIDAT=0')
    && !str_contains($sql, "i.CURS = 'JASOM'") && !str_contains($sql, 'WHERE r.VALIDAT')
    && str_contains($sql, 'ORDER BY i.ID ASC LIMIT 51'), 'all-course original novice ordering and duplicate detection');
$db->rows = [$row(3, 5, 'JASOM')]; $db->rows[0][12] = 2; $db->rows[0][13] = 2;
$duplicate = $reader->pending($db, 'novices', '', $all)['entries'][0];
$check(!$duplicate['record_unambiguous'] && !$duplicate['can_start_decision'], 'identical duplicate states remain ambiguous');

$db = new ConnexioWeb();
for ($id=1; $id<=51; ++$id) $db->rows[] = $row($id);
$first = $reader->pending($db, 'discounts', '', $all);
$check(count($first['entries']) === 50 && $first['has_more'] && is_string($first['next_cursor']),
    'one look-ahead row yields a 50-row page');
$secondDb = new ConnexioWeb(); $secondDb->rows = [$row(51)];
$last = $reader->pending($secondDb, 'discounts', $first['next_cursor'], $all);
$check($secondDb->calls[0]['parameters'] === [1,'O’Neil',1,'Ada',1,5,50],
    'next cursor uses last visible row, not look-ahead');
$check($secondDb->calls[0]['types'] === 'isisiii'
    && str_contains($secondDb->calls[0]['sql'], '> (?,?,?,?,?,?,?)')
    && !str_contains($secondDb->calls[0]['sql'], 'O’Neil'), 'cursor values remain bound, never SQL fragments');
$check(count($last['entries']) === 1 && !$last['has_more'] && $last['next_cursor'] === null,
    'last page ends exactly');
$novicePage = $reader->pending($db, 'novices');
$nextNovice = new ConnexioWeb();
$reader->pending($nextNovice, 'novices', $novicePage['next_cursor']);
$check($nextNovice->calls[0]['parameters'] === [50]
    && str_contains($nextNovice->calls[0]['sql'], 'WHERE i.ID>?'), 'novice keyset follows original ID_INSC order');

$nullDb = new ConnexioWeb();
for ($id=1;$id<=51;++$id) { $item=$row($id,null);$item[1]=null;$item[2]=null;$nullDb->rows[]=$item; }
$nullPage = $reader->pending($nullDb, 'discounts');
$nextNull = new ConnexioWeb();
$reader->pending($nextNull, 'discounts', $nullPage['next_cursor']);
$check($nextNull->calls[0]['parameters'] === [0,'',0,'',0,0,50], 'NULL ordering is preserved across pages');
$bad = new ConnexioWeb();
$denied(fn() => $reader->pending($bad, 'novices', $first['next_cursor']), 422, 'cursor cannot change list kind');
$denied(fn() => (new DiscountValidationQueueReader(str_repeat('b',64)))
    ->pending($bad,'discounts',$first['next_cursor']), 422, 'cursor cannot change session');
$denied(fn() => $reader->pending($bad,'discounts',$first['next_cursor'].'x'),422,'tampered cursor rejected');
$denied(fn() => $reader->pending($bad,'discounts',[]),422,'array cursor rejected');
$check($bad->calls === [], 'invalid cursors perform no query');

$db = new ConnexioWeb(); $db->rows = [$row(17,0,'JASOM')];
$db->rows[0][10] = 1; $db->rows[0][11] = 1; $db->rows[0][13] = 0;
$detail = $reader->detail($db,'novices',17,$all);
$check($detail['legacy_status'] === 1 && $detail['state'] === 'VALIDATED'
    && !$detail['can_start_decision'], 'finalized novice stays readable for recovery');
$check(!str_contains($db->calls[0]['sql'], 'HAVING') && $db->calls[0]['parameters'] === [17],
    'detail recovery is not filtered back to pending');
$db->rows[0][10] = 2; $db->rows[0][11] = 2;
$check($reader->detail($db,'discounts',17,$all)['state'] === 'REJECTED', 'denied discount detail is recoverable');
$db->rows = [];
$denied(fn() => $reader->detail($db,'novices',17,$all),409,'missing enrollment rejected');
$db->rows = [$row(17),$row(17)];
$denied(fn() => $reader->detail($db,'discounts',17,$all),409,'ambiguous identity rejected');
foreach (['execute','store','bind_result','fetch','early_eof','errno'] as $failure) {
    $db = new ConnexioWeb(); $db->rows = [$row(1)]; $db->failure = $failure;
    $denied(fn() => $reader->pending($db,'discounts'),503,'statement failure never returns partial success: '.$failure);
}
$db = new ConnexioWeb(); $db->reportedCount = 52;
$denied(fn() => $reader->pending($db,'discounts'),503,'result bound enforced');
foreach ([0,-1,'01','2147483648','1 OR 1=1',[]] as $badId) {
    $denied(fn() => DiscountValidationQueueReader::id($badId),422,'noncanonical ID rejected');
}
$denied(fn() => DiscountValidationQueueReader::kind('history'),422,'history is not a validation queue');
$sessionDirectory = sys_get_temp_dir() . '/discount-queue-reader-' . bin2hex(random_bytes(8));
if (!mkdir($sessionDirectory, 0700)) throw new RuntimeException('Cannot create synthetic session directory');
ini_set('session.save_path', $sessionDirectory);
session_start();
$csrf = DiscountValidationQueueReader::csrfToken();
$check(strlen($csrf) === 64 && $csrf === DiscountValidationQueueReader::csrfToken(), 'dedicated CSRF is stable within session');
DiscountValidationQueueReader::assertCsrf($csrf);
$check(!isset($_SESSION['csrf_validar_descomptes']), 'queue CSRF is independent of USOC');
$denied(fn() => DiscountValidationQueueReader::assertCsrf(str_repeat('0',64)),403,'different CSRF rejected');
$denied(fn() => DiscountValidationQueueReader::assertCsrf(null),403,'missing CSRF rejected');
session_destroy();
rmdir($sessionDirectory);
echo "Discount validation queue reader: {$checks} checks PASS; synthetic statements only\n";
