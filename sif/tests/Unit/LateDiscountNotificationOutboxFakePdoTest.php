<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountNotificationOutbox.php';

use Prisma\Sif\Service\LateDiscountNotificationOutbox;

final class Uc090NotifyFakePdo extends PDO
{
    public array $choice = [];
    public ?array $terminal = null;
    public array $outbox = [];
    public bool $active = true;
    public bool $failInsert = false;
    public bool $duplicateChoice = false;
    public int $writes = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc090NotifyFakeStmt($this, $query);
    }
}
final class Uc090NotifyFakeStmt extends PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    public function __construct(private Uc090NotifyFakePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->rows = []; $this->affected = 0;
        if (str_contains($this->sql, 'FROM uc090_late_discount_choice')) {
            if (($params[0] ?? null) === ($this->db->choice['CASE_ID'] ?? null)) {
                $this->rows = [$this->db->choice];
                if ($this->db->duplicateChoice) $this->rows[] = $this->db->choice;
            }
        } elseif (str_contains($this->sql, 'FROM uc090_canonical_outcome')) {
            if ($this->db->terminal !== null && ($params[0] ?? null) === $this->db->terminal['CASE_ID']) {
                $this->rows = [$this->db->terminal];
            }
        } elseif (str_contains($this->sql, 'FROM uc090_notification_outbox')) {
            if (isset($this->db->outbox[$params[0]])) $this->rows = [$this->db->outbox[$params[0]]];
        } elseif (str_contains($this->sql, 'INSERT INTO uc090_notification_outbox')) {
            if ($this->db->failInsert) return false;
            [$key, $case, $kind, $hash] = $params;
            if (isset($this->db->outbox[$key])) return false;
            $this->db->outbox[$key] = [
                'EVENT_KEY'=>$key, 'CASE_ID'=>$case, 'EVENT_TYPE'=>$kind,
                'EVIDENCE_HASH'=>$hash, 'STATUS'=>'PENDING',
            ];
            $this->affected = 1;
            ++$this->db->writes;
        } else {
            throw new RuntimeException('Unexpected UC090 outbox SQL: ' . $this->sql);
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function rowCount(): int { return $this->affected; }
}

$passes = 0;
$ok = static function (bool $condition, string $label) use (&$passes): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passes;
};
$reject = static function (callable $callback, string $label) use ($ok): void {
    try { $callback(); } catch (DomainException|InvalidArgumentException|LogicException|RuntimeException $e) {
        $ok(true, $label); return;
    }
    throw new RuntimeException('Expected UC090 fail-closed rejection: ' . $label);
};
$hash = str_repeat('a', 64);
$other = str_repeat('b', 64);
$case = 'UC090-CUSTOMER-TEST-1';
$db = new Uc090NotifyFakePdo();
$db->choice = [
    'CASE_ID'=>$case, 'SOURCE_FINGERPRINT'=>$hash, 'STATUS'=>'AWAITING_CHOICE',
    'AVAILABLE_SURPLUS_CENTS'=>'2000', 'CHOICE_OPTION'=>null, 'CHOICE_REQUEST_ID'=>null,
    'CHOICE_PAYLOAD_HASH'=>null, 'CHOICE_EVIDENCE_HASH'=>null,
];
$queue = new LateDiscountNotificationOutbox();
$first = $queue->enqueue($db, $case, 'CHOICE_REQUESTED');
$ok($first['status']==='PENDING' && $first['reused']===false, 'first invitation enqueued');
$ok($db->writes===1, 'first durable row');
$ok(strlen($first['event_key'])===64, 'deterministic key sha256');
$ok($queue->enqueue($db, $case, 'CHOICE_REQUESTED')['reused']===true, 'idempotent invitation retry');
$ok($db->writes===1, 'no duplicate send intention');
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_RECORDED'), 'no choice no acknowledgement');
$reject(fn()=>$queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED'), 'no choice no settlement');
$reject(fn()=>$queue->enqueue($db, $case, 'OTHER'), 'unknown event');
$reject(fn()=>$queue->enqueue($db, 'a', 'CHOICE_REQUESTED'), 'invalid case');
$db->duplicateChoice=true;
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_REQUESTED'), 'duplicate choice source denied');
$db->duplicateChoice=false;
$db->choice['SOURCE_FINGERPRINT']=$other;
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_REQUESTED'), 'source fingerprint drift');
$db->choice['SOURCE_FINGERPRINT']=$hash;
$db->choice['STATUS']='CHOICE_RECORDED_PENDING_SETTLEMENT';
$db->choice['CHOICE_OPTION']='CREDIT_BALANCE';
$db->choice['CHOICE_REQUEST_ID']='REQUEST-CHOICE-1';
$db->choice['CHOICE_PAYLOAD_HASH']=$other;
$db->choice['CHOICE_EVIDENCE_HASH']=$hash;
$pendingOutbox=$db->outbox;
$db->outbox=[];
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_REQUESTED'), 'stale invitation cannot start after decision');
$db->outbox=$pendingOutbox;
$chosen=$queue->enqueue($db, $case, 'CHOICE_RECORDED');
$ok($chosen['reused']===false && $chosen['status']==='PENDING', 'choice event safely recorded');
$ok($queue->enqueue($db, $case, 'CHOICE_RECORDED')['reused']===true, 'choice replay idempotent');
$ok($db->writes===2, 'only one event per phase');
$reject(fn()=>$queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED'), 'bank/credit unknown cannot notify completion');
$certificate = json_encode(['case_id'=>$case,'choice'=>'CREDIT_BALANCE','amount_cents'=>2000], JSON_THROW_ON_ERROR);
$db->terminal = [
    'CASE_ID'=>$case, 'STATUS'=>'CANONICAL_EFFECTS_RECORDED',
    'CHOICE_PAYLOAD_HASH'=>$other, 'SOURCE_FINGERPRINT'=>$hash,
    'CHOICE_OPTION'=>'CREDIT_BALANCE', 'AMOUNT_CENTS'=>'2000',
    'CERTIFICATE_HASH'=>hash('sha256', $certificate), 'CERTIFICATE_JSON'=>$certificate,
];
$db->terminal['CERTIFICATE_HASH']=str_repeat('0',64);
$reject(fn()=>$queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED'), 'tampered settlement certificate denied');
$db->terminal['CERTIFICATE_HASH']=hash('sha256', $certificate);
$db->terminal['CERTIFICATE_JSON']='{}';
$db->terminal['CERTIFICATE_HASH']=hash('sha256','{}');
$reject(fn()=>$queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED'), 'certificate must bind case and amount');
$db->terminal['CERTIFICATE_JSON']=$certificate;
$db->terminal['CERTIFICATE_HASH']=hash('sha256',$certificate);
$terminal=$queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED');
$ok($terminal['reused']===false, 'only canonical ACK creates completed event');
$ok($queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED')['reused']===true, 'canonical ACK retry');
$ok($db->writes===3, 'no duplicated event on retries');
$db->terminal['AMOUNT_CENTS']='3000';
$reject(fn()=>$queue->enqueue($db, $case, 'SETTLEMENT_VERIFIED'), 'terminal differs from chosen surplus');
$db->terminal['AMOUNT_CENTS']='2000';
$db->outbox[$chosen['event_key']]['EVIDENCE_HASH']=$hash;
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_RECORDED'), 'tampered outbox evidence denied');
$db->outbox[$chosen['event_key']]['EVIDENCE_HASH']=$other;
$db->active=false;
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_RECORDED'), 'no transaction');
$db->active=true;
$db->failInsert=true;
$db->outbox=[];
$reject(fn()=>$queue->enqueue($db, $case, 'CHOICE_RECORDED'), 'failed insert propagates exception');
$ok($db->writes===3, 'failed SQL did not issue a phantom delivery');
$ok(count($db->outbox)===0, 'all notifications remain non-delivered in failure test');
echo "$passes PASS / 0 FAIL\n";
