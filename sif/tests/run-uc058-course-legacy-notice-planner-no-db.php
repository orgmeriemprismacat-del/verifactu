<?php

declare(strict_types=1);

/** Read-only planner on fake PDO: no network, MySQL or SMTP. */
if (PHP_SAPI!=='cli' || count($argv)!==1) exit(2);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\CourseLegacyNoticeOutboxPlanner;
use Prisma\Sif\Service\CoursePaymentBillingRecipient;
use Prisma\Sif\Exception\SifException;

final class LegacyMailPlannerDb extends PDO
{
    public array $accepted=[];
    public array $denied=[];
    public array $intent=[];
    public int $reads=0;
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function getAttribute(int $attribute): mixed {
        return $attribute===PDO::ATTR_ERRMODE?PDO::ERRMODE_EXCEPTION:null;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$rest): PDOStatement|false {
        if(trim($query)!=='SELECT DATABASE()') throw new RuntimeException('Unsafe query');
        ++$this->reads;
        return new LegacyMailPlannerStmt($this,'schema');
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if(!str_starts_with(ltrim($query),'SELECT ')
            || str_contains($query,'FOR UPDATE') || str_contains($query,'INSERT INTO')
            || str_contains($query,'DELETE FROM')) {
            throw new RuntimeException('Planner may not mutate SIF on inspect');
        }
        ++$this->reads;
        $scope=str_contains($query,'FROM notification_outbox n')?'accepted':(
            str_contains($query,'FROM redsys_notifications n')?'denied':(
            str_contains($query,'FROM redsys_payment_intent WHERE DS_ORDER = ?')?'intent':'unexpected'));
        if($scope==='unexpected') throw new RuntimeException('Unknown source lookup');
        if($scope==='accepted' && (!str_contains($query,'payment_allocation') || !str_contains($query,'i.CREATED_AT >= ?'))) {
            throw new RuntimeException('Missing fiscal ownership in planner');
        }
        if($scope==='denied' && !str_contains($query,'NOT EXISTS')) {
            throw new RuntimeException('Denied message must exclude paid receipt');
        }
        // A crash/recovery must not strand another role after the first one
        // was inserted manually, and completed sets must not starve new work.
        if($scope==='accepted') {
            foreach (['COURSE_TPV_MOROSITAT'] as $role) {
                if(!str_contains($query,'|'.$role.'|ORDER:')) {
                    throw new RuntimeException('Missing accepted-role reconciliation: '.$role);
                }
            }
            if(!str_contains($query,"'$.inscription.\"INSC CURS\"'")
                || !str_contains($query,"'$.remaining_after'")
                || !str_contains($query,'BINARY staged.IDEMPOTENCY_KEY')) {
                throw new RuntimeException('Inexact or incomplete morosity/outbox selector');
            }
        }
        if($scope==='denied') {
            foreach (['COURSE_TPV_DENEGAT_RESGUARD',
                      'COURSE_TPV_DENEGAT_COMPRADOR'] as $role) {
                if(!str_contains($query,'|'.$role.'|ORDER:')) {
                    throw new RuntimeException('Missing denied-role reconciliation: '.$role);
                }
            }
            if(!str_contains($query,'BINARY staged.IDEMPOTENCY_KEY')) {
                throw new RuntimeException('Inexact denied-role selector');
            }
        }
        return new LegacyMailPlannerStmt($this,$scope);
    }
}
final class LegacyMailPlannerStmt extends PDOStatement
{
    public function __construct(private LegacyMailPlannerDb $db,private string $scope){}
    public function fetchColumn(int $column=0): mixed { return 'sif_dev'; }
    public function execute(?array $params=null): bool {
        if($this->scope==='accepted'||$this->scope==='denied') {
            $expected=$this->scope==='accepted'
                ? ['2026-11-11 00:00:00','2026-11-11 00:00:00']
                : ['2026-11-11 00:00:00'];
            if($params!==$expected)throw new RuntimeException('Rollout cutoff not bound');
        }elseif($this->scope==='intent' && $params!==['123456789012']) {
            throw new RuntimeException('Signed order not bound');
        }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        if($mode!==PDO::FETCH_ASSOC)throw new RuntimeException('Expected associative source');
        return match($this->scope) {
            'accepted'=>$this->db->accepted,
            'denied'=>$this->db->denied,
            'intent'=>$this->db->intent,
            default=>[],
        };
    }
    public function errorCode(): ?string { return '00000'; }
}
putenv('SIF_ENV=development');
putenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=0');

$snapshot=[
    'inscription'=>['ID'=>456,'IDPAG'=>123,'INSC CURS'=>'M','CORREU'=>'alumne@example.test'],
    'payment'=>['idpag'=>123,'amount'=>'100.00','contract_total'=>'100.00'],
    'course'=>['NOM_CURS'=>'Curs de prova'],
    'confirmed_billing'=>['email'=>'factura@example.test','name'=>'Client Fiscal'],
];
$payload=[
    'source_type'=>'CURS','ds_order'=>'123456789012','idpag'=>123,
    'inscription_id'=>456,'course_title'=>'Curs de prova',
    'payment_amount'=>'100.00','remaining_after'=>'0.00','payment_status'=>'PAID',
    'num_visible'=>'A2026/100','recipient_resolution'=>CoursePaymentBillingRecipient::RESOLUTION,
];
$db=new LegacyMailPlannerDb();
$db->accepted=[[
    'UUID_NOTIFICATION'=>'11111111-2222-4333-8444-555555555555',
    'PAYLOAD_JSON'=>json_encode($payload,JSON_THROW_ON_ERROR),
    'RECIPIENT_HASH'=>hash('sha256','factura@example.test'),
    'UUID_FACTURA'=>'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
    'UUID_PAYMENT'=>'ffffffff-ffff-4aaa-8bbb-cccccccccccc',
    'IDEMPOTENCY_KEY'=>'NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:123456789012',
    'CORRELATION_ID'=>'REDSYS|123456789012',
    'DS_ORDER'=>'123456789012','IDPAG'=>123,'SOURCE_ID'=>456,
    'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),
    'EXPECTED_AMOUNT'=>'100.00','NUM_VISIBLE'=>'A2026/100',
    'ESTAT_FACTURA'=>'ISSUED','LINK_PAYMENT'=>'ffffffff-ffff-4aaa-8bbb-cccccccccccc',
    'LINK_INVOICE'=>'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
    'CHARGE_STATUS'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE',
    'CHARGE_AMOUNT'=>'100.00','CHARGE_ORDER'=>'123456789012','CHARGE_IDPAG'=>123,'SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0000',
    'BANK_STATUS'=>'VALIDATED','BANK_AMOUNT'=>'100.00',
]];
$db->intent=[[
    'IDPAG'=>123,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>456,
    'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),
]];
$db->denied=[[
    'BANK_ID'=>44,'DS_ORDER'=>'123456789013','BANK_STATUS'=>'ERROR',
    'RESPONSE_CODE'=>'0190','SIGNATURE_VALID'=>1,'BANK_AMOUNT'=>'100.00',
    'SOURCE_ID'=>456,'IDPAG'=>123,
    'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),
    'EXPECTED_AMOUNT'=>'100.00',
]];
$passed=0;
$assert=static function(bool $c,string $label) use (&$passed): void {
    if(!$c)throw new RuntimeException('FAIL '.$label);
    ++$passed;echo "PASS {$label}\n";
};
$planner=new CourseLegacyNoticeOutboxPlanner();
$result=$planner->run($db,'2026-11-11 00:00:00',false,20);
$assert($result['ok'] && $result['read_only']
    && $result['scanned_confirmed']===1 && $result['scanned_denied']===1,
    'signed authorized and denied candidates independently inspected');
$assert($result['eligible_messages']===3
    && $result['enqueued']===0 && $result['reused']===0
    && $result['review']===0,
    'one debt plus two denied emails; no second paid-Resguard outbox');
$assert($db->reads===4,'read-only planner uses two bounded candidates plus origin and schema');
$originalUsoc = json_decode($db->accepted[0]['PAYLOAD_JSON'], true);
$originalUsoc['source_type'] = 'USOC_ALUMNE';
$db->accepted[0]['PAYLOAD_JSON'] = json_encode($originalUsoc, JSON_THROW_ON_ERROR);
$result = $planner->run($db,'2026-11-11 00:00:00',false,20);
$assert($result['review'] === 0 && $result['eligible_messages'] === 3,
    'USOC course payment only plans a debt notice in this legacy worker');
$originalUsoc['source_type'] = 'CURS';
$db->accepted[0]['PAYLOAD_JSON'] = json_encode($originalUsoc, JSON_THROW_ON_ERROR);

$db->accepted[0]['SIGNATURE_VALID']=0;
$result=$planner->run($db,'2026-11-11 00:00:00',false,20);
$assert($result['review']===1 && $result['eligible_messages']===2,
    'invalid successful bank signature never authorizes staff notices');
$db->accepted=[];
$db->denied[0]['SIGNATURE_VALID']=0;
$result=$planner->run($db,'2026-11-11 00:00:00',false,20);
$assert($result['review']===1 && $result['eligible_messages']===0,
    'denied attempt without valid bank signature blocked');
try{$planner->run($db,'2026-11-11 00:00:00',true,20);throw new RuntimeException('unsafe apply');}
catch(SifException) {$assert(true,'DB enqueue requires independent enabled flag');}
putenv('SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED=0');
try{$planner->run($db,'2026-02-30 00:00:00',false,20);throw new RuntimeException('bad calendar day');}
catch(SifException) {$assert(true,'nonexistent calendar cutoff is rejected before any SQL');}
echo "UC058 legacy notice planner: {$passed} assertions PASS, synthetic PDO\n";
