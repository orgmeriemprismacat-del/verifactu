<?php
declare(strict_types=1);

/**
 * UC-088: real preview adapter over a bounded fake PDO (no MySQL or writes).
 * The reference guard must reject missing/foreign commercial PAYER parties
 * before a fiscal recipient link could ever be prepared for mutation.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackRecipientCommercialPartyLockedPreviewRepository;

const UC088_OP = '11111111-1111-4111-8111-111111111111';

final class Uc088PreviewDb extends PDO
{
    public bool $active=true;
    public array $queries=[];
    public array $operation=[];
    public array $lines=[];
    public array $parties=[];
    public array $targetParties=[];
    public array $bankIntents=[];
    public array $notifications=[];
    public array $oldCharges=[];
    public array $history=[];

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT') || !str_contains($query,'FOR UPDATE')
            || preg_match('/;\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b/i',$query)) {
            throw new RuntimeException('Unsafe or unlocked UC088 query');
        }
        $this->queries[]=$query;
        return new Uc088PreviewStatement($this,$query);
    }
}

final class Uc088PreviewStatement extends PDOStatement
{
    private array $result=[];
    public function __construct(private Uc088PreviewDb $db,private string $sql) {}
    public function execute(?array $params=null): bool
    {
        $sql=$this->sql;
        $this->result=match(true) {
            str_contains($sql,'FROM commercial_operation WHERE')
                => $this->db->operation===[] ? [] : [$this->db->operation],
            str_contains($sql,'FROM redsys_payment_intent') => $this->db->bankIntents,
            str_contains($sql,'FROM redsys_notifications') => $this->db->notifications,
            str_contains($sql,'FROM payment_transaction') => $this->db->oldCharges,
            str_contains($sql,"SOURCE_TYPE = 'PACK'") && str_contains($sql,'FROM fact_rels')
                => $this->db->history['PACK'] ?? [],
            str_contains($sql,'FROM operation_line_invoice_link')
                => $this->db->history['LINKS'] ?? [],
            str_contains($sql,'FROM commercial_operation_line WHERE')
                => $this->db->lines,
            str_contains($sql,'FROM commercial_operation_party')
                && str_contains($sql,'PARTY_KEY = ?')
                => $this->db->targetParties,
            str_contains($sql,'FROM commercial_operation_party')
                => $this->db->parties,
            str_contains($sql,'FROM factura_linia')
                => $this->db->history['FACTURA:' . (string) ($params[0]??'')] ?? [],
            str_contains($sql,'FROM fact_rels')
                => $this->db->history['RELS:' . (string) ($params[0]??'')] ?? [],
            default => throw new RuntimeException('Unexpected fake PDO query: '.$sql),
        };
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array
    {
        return $this->result;
    }
}

function previewFixture(): array
{
    $db=new Uc088PreviewDb();
    $legacyKey='legacy-nif-sha256:'.hash('sha256','12345678Z');
    $selectedKey='fiscal-inscription-nif:'.substr(hash('sha256','NIF:B12345678'),0,32);
    $otherKey='fiscal-inscription-nif:'.substr(hash('sha256','NIF:C12345678'),0,32);
    $uuid=['22222222-2222-4222-8222-222222222222',
        '33333333-3333-4333-8333-333333333333',
        '44444444-4444-4444-8444-444444444444'];
    $db->operation=[
        'UUID_OPERATION'=>UC088_OP,'SOURCE_TYPE'=>'PACK_PAYMENT',
        'SOURCE_ID'=>'IDPAG:940|PACK:21','STATUS'=>'READY_FOR_PAYMENT',
        'CURRENCY'=>'EUR','CLASSIFICATION'=>'BILLABLE',
        'UUID_INTENT'=>null,'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null,
    ];
    $db->lines=[
        ['UUID_LINE'=>$uuid[0],'PARTICIPANT_PARTY_KEY'=>$legacyKey,
         'NET_AMOUNT'=>'0.30','SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>701])],
        ['UUID_LINE'=>$uuid[1],'PARTICIPANT_PARTY_KEY'=>$legacyKey,
         'NET_AMOUNT'=>'0.20','SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>702])],
        ['UUID_LINE'=>$uuid[2],'PARTICIPANT_PARTY_KEY'=>$otherKey,
         'NET_AMOUNT'=>'0.45','SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>703])],
    ];
    $db->parties=[
        ['UUID_OPERATION'=>UC088_OP,'PARTY_KEY'=>$legacyKey,'PARTY_ROLE'=>'PAYER',
            'NIF_CIF'=>'12345678Z','NOM_RAO'=>'Pagador original'],
        ['UUID_OPERATION'=>UC088_OP,'PARTY_KEY'=>$otherKey,
            'PARTY_ROLE'=>'BILLING_RECIPIENT','NIF_CIF'=>'C12345678',
            'NOM_RAO'=>'Entitat receptora'],
    ];
    $prepared=[
        'uuid_operation'=>UC088_OP,'idpag'=>940,
        'recipient_key'=>'NIF:B12345678','party_key'=>$selectedKey,
        'recipient'=>['nif'=>'B12345678','name'=>'Receptor Confirmat','email'=>'fiscal@example.test'],
        'confirmed_scope_hash'=>str_repeat('a',64),
        'receipt_amount'=>'0.30',
        'commands'=>[['uuid_line'=>$uuid[0],'id_insc'=>701,'party_key'=>$selectedKey,
            'commercial_net_amount'=>'0.30','receipt_allocation'=>'0.30']],
        'unselected_inscriptions'=>[702,703],
    ];
    return [$db,$prepared];
}
$repo=new PackRecipientCommercialPartyLockedPreviewRepository();
$pass=0;
$ok=static function(bool $value,string $label) use (&$pass): void {
    if (!$value) throw new RuntimeException('UC088 locked preview FAIL: '.$label);
    ++$pass;
};
$reject=static function(callable $run,string $name) use($ok): void {
    try {$run();}
    catch(SifException $e) {
        $ok($e->getCode()===409,$name);
        return;
    }
    throw new RuntimeException('Accepted unsafe UC088 preview: '.$name);
};
[$db,$prepared]=previewFixture();
$out=$repo->inspectLocked($db,$prepared);
$ok($out['action']==='INSERT_PARTY_AND_LINK','new fiscal party candidate only');
$ok($out['selected_ids']===[701],'only selected enrollment linked');
$ok($out['untouched_ids']===[702,703],'unselected payer/fiscal rows unchanged');
$ok(count($db->queries)===15,'locks operation, bank exposure, links, party family and invoice history');
foreach($db->queries as $query) {
    $ok(str_contains($query,'FOR UPDATE'),'every history and reference query locked');
}

[$db,$prepared]=previewFixture();$db->parties=array_slice($db->parties,1);
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'orphan legacy PAYER');
[$db,$prepared]=previewFixture();$db->parties[1]['UUID_OPERATION']='99999999-9999-4999-8999-999999999999';
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'foreign frozen fiscal party');
[$db,$prepared]=previewFixture();$db->parties[1]['PARTY_ROLE']='PAYER';
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'wrong fiscal role');
[$db,$prepared]=previewFixture();$db->parties[1]['NIF_CIF']='X12345678';
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'wrong frozen fiscal NIF hash');
[$db,$prepared]=previewFixture();$db->lines[1]['PARTICIPANT_PARTY_KEY']='unknown';
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'unselected line dangling fiscal party');
[$db,$prepared]=previewFixture();$db->bankIntents=[['UUID_INTENT'=>UC088_OP]];
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'in-flight bank intent before fiscal preview');
[$db,$prepared]=previewFixture();$db->notifications=[['DS_ORDER'=>'123456789012']];
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'orphan bank callback');
[$db,$prepared]=previewFixture();$db->history['RELS:703']=[['UUID_FACTURA'=>UC088_OP]];
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'legacy fiscal origin on unselected member');
[$db,$prepared]=previewFixture();$db->active=false;
$reject(static fn()=>$repo->inspectLocked($db,$prepared),'must hold transaction');

echo "UC088 locked complete commercial party reference preview: {$pass} PASS (fake PDO, no DB).\n";
