<?php

declare(strict_types=1);
/**
 * UC-117 real GIFT repository read-only preview ISSUE proof.
 * Strict synthetic PDO: no MySQL, HTTP, payment, fiscal mutation or secrets.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

final class Uc117GiftPreviewPDO extends PDO
{
    public bool $active = false;
    public int $writes = 0;
    public array $eventRows = [];
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        $this->queries[]=$query;
        if (!str_starts_with(ltrim($query),
            'SELECT * FROM commercial_entitlement_event')
            || !str_contains($query, "ACTION = 'ISSUE'")
            || !str_contains($query, 'LIMIT 2')
            || str_contains($query, 'FOR UPDATE')) {
            if (preg_match('/\b(UPDATE|INSERT|DELETE|ALTER|DROP)\b/i',$query)) {
                $this->writes++;
            }
            throw new LogicException('Preview must use only a nonlocking ISSUE query');
        }
        return new Uc117GiftPreviewStatement($this);
    }
}
final class Uc117GiftPreviewStatement extends PDOStatement
{
    private array $params = [];
    public function __construct(private Uc117GiftPreviewPDO $db) {}
    public function execute(?array $params=null): bool
    {
        $this->params=$params??[];
        if (count($this->params)!==1 || !is_string($this->params[0])) {
            throw new LogicException('ISSUE preview binds exactly one entitlement UUID');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return array_values(array_filter($this->db->eventRows, fn(array $row): bool =>
            ($row['UUID_ENTITLEMENT']??null)===$this->params[0]
            && ($row['ACTION']??null)==='ISSUE'));
    }
}
$uuid='00000000-0000-4000-8000-000000000001';
$origin='00000000-0000-4000-8000-000000000002';
$hash=hash('sha256','UC117-SYNTHETIC-GIFT');
$cause='GIFT|ENTITLEMENT|REGAL:500';
$issued='2026-10-17 10:00:00';
$right=[
    'UUID_ENTITLEMENT'=>$uuid,'ENTITLEMENT_TYPE'=>'GIFT',
    'CODE_HASH'=>$hash,'ORIGIN_UUID_OPERATION'=>$origin,
    'IDEMPOTENCY_KEY'=>$cause,'ISSUED_AT'=>$issued,'STATUS'=>'ACTIVE',
];
$event=[
    'UUID_ENTITLEMENT'=>$uuid,'ACTION'=>'ISSUE','RESULT'=>'SUCCESS',
    'FROM_STATUS'=>null,'TO_STATUS'=>'ACTIVE','UUID_OPERATION'=>$origin,
    'ACTOR_TYPE'=>'SYSTEM','CAUSATION_ID'=>$cause,
    'REASON_CODE'=>'UC017_GIFT_PURCHASE','OCCURRED_AT'=>$issued,
    'CHANGESET_JSON'=>json_encode([
        'holder_state'=>'UNCLAIMED','code_hash'=>$hash,
    ], JSON_THROW_ON_ERROR),
];
$db=new Uc117GiftPreviewPDO();
$db->eventRows=[$event];
$repository=new CommercialEntitlementRepository(new UuidGenerator());
$passed=0;
$check=static function(bool $ok,string $label)use(&$passed):void{
    if(!$ok)throw new RuntimeException('FAIL '.$label);
    $passed++;echo "PASS $label\n";
};
$deny=static function(callable $action,string $label)use($check):void{
    try{$action();}catch(SifException $error){
        $check($error->getCode()===409,$label);return;
    }
    throw new RuntimeException('Accepted invalid GIFT ISSUE preview: '.$label);
};
$repository->assertIssuedGiftEventReadOnly($db,$right,$origin,$cause);
$check(true,'valid original ISSUE allows read-only GIFT preview');
$check(count($db->queries)===1 && $db->writes===0 && !$db->active,
    'preview reads one ISSUE without opening transaction or writing');
$repository->assertIssuedGiftEventReadOnly($db,
    array_replace($right,['STATUS'=>'CONSUMED']),$origin,$cause);
$check($db->writes===0,'previously consumed gift still proves original issuance');
$db->eventRows=[];
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,$right,$origin,$cause),
    'orphan gift cannot be previewed');
$db->eventRows=[$event,$event];
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,$right,$origin,$cause),
    'ambiguous duplicate ISSUE event cannot be previewed');
$db->eventRows=[array_replace($event,['RESULT'=>'FAILED'])];
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,$right,$origin,$cause),
    'failed original ISSUE cannot be previewed');
$db->eventRows=[$event];
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,
    array_replace($right,['CODE_HASH'=>hash('sha256','different')]),$origin,$cause),
    'changed code hash cannot be previewed');
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,$right,'other',$cause),
    'different purchase operation cannot be previewed');
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,$right,$origin,'other'),
    'different original causation cannot be previewed');
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,
    array_replace($right,['ENTITLEMENT_TYPE'=>'PROMO']),$origin,$cause),
    'only GIFT can use this proof');
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,
    array_replace($right,['ISSUED_AT'=>'2026-10-17 10:00:01']),$origin,$cause),
    'mismatched original timestamp is rejected');
$db->eventRows=[array_replace($event,['CHANGESET_JSON'=>'{invalid'])];
$deny(static fn()=> $repository->assertIssuedGiftEventReadOnly($db,$right,$origin,$cause),
    'corrupted JSON evidence is rejected');
$check($db->writes===0,'all successful and denied previews have zero DML');
echo "UC117 original GIFT ISSUE read-only preview: $passed PASS (PDO double; no DB).\n";
