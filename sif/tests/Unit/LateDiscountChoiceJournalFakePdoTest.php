<?php

declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountCustomerChoicePolicy.php';
require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountPayerConsentProofPolicy.php';
require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountChoiceJournal.php';

use Prisma\Sif\Service\LateDiscountCustomerChoicePolicy;
use Prisma\Sif\Service\LateDiscountPayerConsentProofPolicy;
use Prisma\Sif\Service\LateDiscountChoiceJournal;

final class Uc090JournalPdo extends PDO {
    public function __construct() {}
    public bool $active = true;
    public ?array $row = null;
    public int $queries = 0;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        ++$this->queries;
        if ($this->failPrepare) return false;
        return new Uc090JournalStatement($this, $query);
    }
}
final class Uc090JournalStatement extends PDOStatement {
    private mixed $returned = false;
    private int $affected = 0;
    public function __construct(private Uc090JournalPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $params ??= [];
        if ($this->db->failExecute) return false;
        if (str_starts_with($this->sql, 'SELECT * FROM uc090_late_discount_choice')) {
            $this->returned = ($this->db->row['CASE_ID'] ?? null) === $params[0] ? $this->db->row : false;
        } elseif (str_starts_with($this->sql,'INSERT INTO uc090_late_discount_choice')) {
            if ($this->db->row!==null) throw new PDOException('Duplicate case');
            $this->db->row = [
                'CASE_ID'=>$params[0], 'SOURCE_REF'=>$params[1], 'PAYER_PARTY_KEY'=>$params[2],
                'SOURCE_FINGERPRINT'=>$params[3], 'AVAILABLE_SURPLUS_CENTS'=>$params[4],
                'STATUS'=>'AWAITING_CHOICE', 'CHOICE_OPTION'=>null,
                'CHOICE_REQUEST_ID'=>null, 'CHOICE_ACTOR_ID'=>null, 'CHOICE_PAYLOAD_HASH'=>null,
                'CHOICE_EVIDENCE_REF'=>null, 'CHOICE_EVIDENCE_HASH'=>null,
            ];
            $this->affected = 1;
        } elseif (str_starts_with($this->sql,'UPDATE uc090_late_discount_choice')) {
            $current=$this->db->row;
            if ($current!==null && $current['CASE_ID']===$params[6]
                && $current['STATUS']==='AWAITING_CHOICE'
                && $current['CHOICE_OPTION']===null && $current['SOURCE_FINGERPRINT']===$params[7]) {
                $this->db->row['STATUS']='CHOICE_RECORDED_PENDING_SETTLEMENT';
                $this->db->row['CHOICE_OPTION']=$params[0];
                $this->db->row['CHOICE_REQUEST_ID']=$params[1];
                $this->db->row['CHOICE_ACTOR_ID']=$params[2];
                $this->db->row['CHOICE_PAYLOAD_HASH']=$params[3];
                $this->db->row['CHOICE_EVIDENCE_REF']=$params[4];
                $this->db->row['CHOICE_EVIDENCE_HASH']=$params[5];
                $this->affected=1;
            }
        } else throw new RuntimeException('Unexpected SQL '.$this->sql);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return $this->returned; }
    public function rowCount(): int { return $this->affected; }
}

$n=0;
$check = static function (bool $good, string $label) use (&$n): void {
    if (!$good) throw new RuntimeException('FAIL '.$label);
    ++$n;
};
$reject = static function (callable $action, string $label) use ($check): void {
    try { $action(); } catch (DomainException|InvalidArgumentException|LogicException|RuntimeException $e) {
        $check(true,$label); return;
    }
    $check(false,$label);
};
$db = new Uc090JournalPdo();
$sourceHash=str_repeat('a',64);
$amount=2000;
$attest=static function (PDO $db,string $case,string $source,string $payer) use (&$sourceHash,&$amount): array {
    return ['case_id'=>$case,'source_ref'=>$source,'payer_party_key'=>$payer,
        'source_fingerprint'=>$sourceHash,'available_surplus_cents'=>$amount,
        'reconciliation_complete'=>true];
};
$allowed=false;
$selected='REFUND';
$consentHash=str_repeat('c',64);
$authorize=static function(PDO $db,string $case,string $actor,string $payer) use (&$allowed,&$selected,&$sourceHash,&$amount,&$consentHash): array {
    if (!$allowed || $actor!=='EMPLOYEE_001' || $payer!=='BUSINESS_001') return [];
    return [
        'verified'=>true,'case_id'=>$case,'request_id'=>'REQ-UC090-000001',
        'actor_id'=>$actor,'payer_party_key'=>$payer,'choice'=>$selected,
        'source_fingerprint'=>$sourceHash,'available_surplus_cents'=>$amount,
        'evidence_ref'=>'private/uc090/CONSENT-0001','evidence_hash'=>$consentHash,
    ];
};
$journal=new LateDiscountChoiceJournal($attest,$authorize,new LateDiscountCustomerChoicePolicy(),new LateDiscountPayerConsentProofPolicy());
$c='UC090-CASE-0001';$s='UC090-SOURCE-0001';$payer='BUSINESS_001';$request='REQ-UC090-000001';
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'missing case cannot record choice');
$db->active=false;
$reject(static fn()=> $journal->openCase($db,$c,$s,$payer),'requires transaction');
$db->active=true;
$db->failPrepare=true;
$reject(static fn()=> $journal->openCase($db,$c,$s,$payer),'prepare failure fails closed');
$db->failPrepare=false;
$db->failExecute=true;
$reject(static fn()=> $journal->openCase($db,$c,$s,$payer),'read failure fails closed');
$db->failExecute=false;
$opened=$journal->openCase($db,$c,$s,$payer);
$check($opened['status']==='AWAITING_CHOICE','first case starts waiting');
$check($opened['reused']===false,'first creation distinct');
$check($opened['available_surplus_cents']===2000,'frozen surplus cents');
$check($db->row['CHOICE_OPTION']===null,'no default choice');
$check($journal->openCase($db,$c,$s,$payer)['reused']===true,'opening duplicate is idempotent');
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'non-authorized actor rejected');
$check($db->row['STATUS']==='AWAITING_CHOICE','not changed on auth failure');
$allowed=true;
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001','PERSON_123','REFUND'),'payer mismatch');
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'CASH'),'invalid choice');
$amount=2100;
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'stale amount rejected');
$amount=2000;
$sourceHash=str_repeat('b',64);
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'stale source hash rejected');
$sourceHash=str_repeat('a',64);
$db->failExecute=true;
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'read failure cannot confirm');
$db->failExecute=false;
$confirmed=$journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND');
$check($confirmed['choice']==='REFUND'&&$confirmed['reused']===false,'confirmed choice recorded');
$check($confirmed['financial_effect_authorized']===false,'recording never settles');
$check($db->row['CHOICE_REQUEST_ID']===$request,'durable requestId');
$check(strlen($db->row['CHOICE_PAYLOAD_HASH'])===64,'durable payload fingerprint');
$check($db->row['CHOICE_EVIDENCE_HASH']===$consentHash,'linked verified consent proof hash');
$check($db->row['CHOICE_EVIDENCE_REF']==='private/uc090/CONSENT-0001','private proof reference only');
$check($journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND')['reused']===true,'same replay reused');
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'CREDIT_BALANCE'),'choice cannot be changed by replay');
$consentHash=str_repeat('d',64);
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'private evidence changed on replay');
$consentHash=str_repeat('c',64);
$reject(static fn()=> $journal->choose($db,$c,'REQ-UC090-000002','EMPLOYEE_001',$payer,'REFUND'),'different request conflicts');
$allowed=false;
$reject(static fn()=> $journal->choose($db,$c,$request,'EMPLOYEE_001',$payer,'REFUND'),'replay still requires authority');
$check($db->row['STATUS']==='CHOICE_RECORDED_PENDING_SETTLEMENT','terminal journal state');
echo "UC090 choice journal fake-PDO: {$n} PASS / 0 FAIL\n";
