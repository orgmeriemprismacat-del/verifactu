<?php

declare(strict_types=1);

/**
 * UC-117/UC-018 regression: a released GIFT may be staged for a different
 * enrollment of the SAME canonical holder, without minting a new CLAIM.
 * Runs the real repository + immutable evidence policy with synthetic PDO.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;

final class Uc117ClaimReplayPDO extends PDO
{
    public bool $active = true;
    public array $events = [];
    public array $queries = [];
    public int $writes = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!str_starts_with(ltrim($query), 'SELECT * FROM commercial_entitlement_event')
            || !str_contains($query, "ACTION = 'CLAIM'")
            || !str_contains($query, 'LIMIT 2 FOR UPDATE')) {
            if (str_starts_with(ltrim($query),'INSERT') || str_starts_with(ltrim($query),'UPDATE')) {
                $this->writes++;
            }
            throw new LogicException('GIFT claimed-holder replay must be a single locking read');
        }
        return new Uc117ClaimReplayStmt($this);
    }
}
final class Uc117ClaimReplayStmt extends PDOStatement
{
    private array $params = [];
    public function __construct(private Uc117ClaimReplayPDO $db) {}
    public function execute(?array $params=null): bool
    {
        $this->params=$params??[];
        if (count($this->params)!==1) throw new LogicException('CLAIM proof must bind only entitlement UUID');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return array_values(array_filter($this->db->events, fn(array $row):bool =>
            ($row['UUID_ENTITLEMENT']??'')===$this->params[0]
            && ($row['ACTION']??'')==='CLAIM'
        ));
    }
}
$repo = new CommercialEntitlementRepository(new UuidGenerator());
$codeHash=hash('sha256','UC117-SYNTHETIC-GIFT');
$uuid='00000000-0000-4000-8000-000000000001';
$holder='student:claimed-holder';
$entitlement=[
 'UUID_ENTITLEMENT'=>$uuid,
 'ENTITLEMENT_TYPE'=>'GIFT',
 'CODE_HASH'=>$codeHash,
 'HOLDER_PARTY_KEY'=>$holder,
 'STATUS'=>'ACTIVE',
 'RESERVED_AT'=>null,
];
$claim=[
 'UUID_ENTITLEMENT'=>$uuid,'ACTION'=>'CLAIM','RESULT'=>'SUCCESS',
 'FROM_STATUS'=>'ACTIVE','TO_STATUS'=>'ACTIVE','CAUSATION_ID'=>'FIRST-ENROLLMENT-KEY',
 'REASON_CODE'=>'UC018_CLAIM_HOLDER','UUID_OPERATION'=>null,
 'CHANGESET_JSON'=>json_encode([
    'previous_holder_state'=>'UNCLAIMED',
    'holder_key_hash'=>hash('sha256',$holder),
 ], JSON_THROW_ON_ERROR),
];
$db=new Uc117ClaimReplayPDO();$db->events=[$claim];
$passed=0;
$assert=static function(bool $ok,string $label)use(&$passed):void{
    if(!$ok)throw new RuntimeException('FAIL '.$label);
    $passed++;echo "PASS $label\n";
};
$deny=static function(callable $call,string $label)use($assert):void{
    try {$call();} catch(SifException $e){$assert($e->getCode()===409,$label);return;}
    throw new RuntimeException('Forbidden GIFT holder replay accepted: '.$label);
};
$result=$repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','SECOND-ENROLLMENT-KEY');
$assert($result===['holder_party_key'=>$holder,'reused'=>true],
    'same claimed holder may present a DIFFERENT future enrollment key');
$assert($db->writes===0 && count($db->queries)===1,
    'GIFT reuse has only one locking read and no new event');

$consumed=array_replace($entitlement,['STATUS'=>'CONSUMED']);
$assert($repo->claimGiftHolder($db,$consumed,$codeHash,$holder,'corr','actor','FOLLOWUP-REPLAY')['reused']===true,
    'already consumed GIFT preserves original holder evidence on a follow-up read');

$db->events=[];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT'),
    'holder identity alone cannot replace a missing CLAIM event');
$db->events=[$claim,$claim];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT'),
    'two historical CLAIM events are ambiguous');
$db->events=[array_replace($claim,['RESULT'=>'FAILED'])];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT'),
    'a failed original CLAIM is not proof');
$db->events=[array_replace($claim,['CAUSATION_ID'=>''])];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT'),
    'original claim without causation is forbidden');
$db->events=[array_replace($claim,['CHANGESET_JSON'=>'{bad-json'])];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT'),
    'corrupt original holder fingerprint is forbidden');
$db->events=[array_replace($claim,['CHANGESET_JSON'=>json_encode([
  'previous_holder_state'=>'UNCLAIMED',
  'holder_key_hash'=>hash('sha256','other-holder')
])])];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT'),
    'original CLAIM for a different canonical holder is rejected');
$db->events=[$claim];
$deny(static fn()=> $repo->claimGiftHolder($db,$entitlement,hash('sha256','DIFFERENT'),$holder,
    'corr','actor','NEXT'),
    'a different GIFT code hash is rejected');
$deny(static fn()=> $repo->claimGiftHolder($db,array_replace($entitlement,['STATUS'=>'EXPIRED']),
    $codeHash,$holder,'corr','actor','NEXT'),
    'expired GIFT cannot be implicitly reclaimed');
$deny(static fn()=> $repo->claimGiftHolder($db,array_replace($entitlement,['ENTITLEMENT_TYPE'=>'PROMO']),
    $codeHash,$holder,'corr','actor','NEXT'),
    'holder proof is restricted to GIFT');
$db->active=false;
try {$repo->claimGiftHolder($db,$entitlement,$codeHash,$holder,'corr','actor','NEXT');
    throw new RuntimeException('Untransactional proof accepted');}
catch (LogicException $e) {
    $assert($e->getMessage()==='GIFT_ENTITLEMENT_TRANSACTION_REQUIRED',
        'holder proof requires an active locking transaction');
}
$assert($db->writes===0,'no previously claimed-holder replay writes or sends anything');
echo "UC117 reused holder across reservation keys: $passed PASS (actual PHP repo, PDO double).\n";
