<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{ManualPaymentInvoiceRepository,SifAuditEventRepository};
use Prisma\Sif\Domain\UuidGenerator;

/** Explicit human UC074 approval, bound to the exact server-owned USOC correction. */
final class UsocCourseChangeFiscalApprovalService
{
    public function __construct(private \PDO $db,private array $config) {}

    public function handle(array $actor,array $execution,array $input,bool $statusOnly): array
    {
        $allowed=['action','request_id','payer_role','approval_request_id'];
        if (!$statusOnly) $allowed=array_merge($allowed,['proposal_fingerprint','invoice_type','legal_basis','business_facts']);
        if (array_diff(array_keys($input),$allowed)!==[]) throw SifException::validation('Unknown USOC fiscal approval field');
        $cfg=$this->config['fiscal_correction'] ?? [];
        if (($cfg['enabled'] ?? false)!==true || trim((string)($cfg['policy_version'] ?? ''))==='') throw SifException::forbidden('UC074 fiscal classification approval is disabled');
        $fiscalActor=(new InternalFiscalCorrectionScopeResolver((array)($cfg['write_roles'] ?? [])))->resolve($actor);
        if (($execution['state'] ?? '')!=='REQUESTED' || ($execution['phase'] ?? '')!=='LEGACY_COMPLETED') throw SifException::conflict('USOC academic handoff must be completed before fiscal approval');
        $role=$input['payer_role'] ?? null; $approvalId=$input['approval_request_id'] ?? null;
        if (!in_array($role,['student','entity'],true) || !is_string($approvalId)
            || preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$approvalId)!==1) throw SifException::validation('Invalid USOC approval payer or request');
        $requestId=(string)$execution['request_id'];
        $approvalKey='UC074.USOC.'.hash('sha256',$requestId.'|'.$role.'|'.$approvalId);
        $proposal=UsocCourseChangeServiceFactory::create($this->db,$this->config,false)->fiscalProposal($this->db,$requestId,(string)$actor['actor_id']);
        $payer=$proposal['payers'][$role] ?? null;
        if (!is_array($payer) || ($payer['requires_uc74_approval'] ?? false)!==true) throw SifException::conflict('USOC payer has no source invoice to approve');
        return $this->classify($actor,$input,$statusOnly,$payer,$approvalKey,'CANVI_CURS',$cfg,$fiscalActor);
    }

    /** The caller supplies only the freshly computed server proposal, never a browser invoice. */
    public function cancellation(array $actor,array $proposal,array $input,string $reason,bool $statusOnly):array
    {
        $cfg=$this->config['fiscal_correction']??[];
        if (($cfg['enabled']??false)!==true || trim((string)($cfg['policy_version']??''))==='')
            throw SifException::forbidden('UC074 fiscal classification approval is disabled');
        $fiscalActor=(new InternalFiscalCorrectionScopeResolver((array)($cfg['write_roles']??[])))->resolve($actor);
        $role=$input['payer_role']??null;
        if (!in_array($role,['student','entity'],true)) throw SifException::validation('Invalid cancellation payer');
        $payer=$proposal['payers'][$role]??null;
        if (($payer['requires_uc74_approval']??false)!==true || ($proposal['read_only']??false)!==true
            || ($payer['correction']['created_by']??null)!==$actor['actor_id'])
            throw SifException::conflict('No matching USOC correction');
        $invoices=new ManualPaymentInvoiceRepository();
        $uuid=$payer['invoice_uuid'];
        $invoice=$invoices->findByUuid($this->db,$uuid);
        $record=$invoices->findLatestFiscalRecordByUuid($this->db,$uuid);
        if (!$invoice || !$record) throw SifException::conflict('Cancellation fiscal source missing');
        $source=(new FiscalCorrectionSourceFingerprint())->calculate($invoice,$record);
        $hash=(new RectificationDecisionFingerprint())->calculate($payer['correction']);
        $payer['source_fingerprint']=$source;
        $payer['proposal_fingerprint']=hash('sha256',$uuid.'|'.$source.'|'.$hash);
        $reason=strtoupper(trim($reason));
        $key='UC074.CANCEL.'.hash('sha256',json_encode([$proposal['request_id'],$actor['actor_id'],$role,
            $payer['proposal_fingerprint'],$reason,$cfg['policy_version']],JSON_THROW_ON_ERROR));
        $result=$this->classify($actor,$input,$statusOnly,$payer,$key,$reason,$cfg,$fiscalActor);
        if (isset($result['approval']['classification'])) $result['approval']=['decision_event_uuid'=>$result['approval']['decision_event_uuid'],'invoice_type'=>$result['approval']['classification']['invoice_type']];
        return $result+['payer_role'=>$role,'request_id'=>$proposal['request_id'],'invoice_uuid'=>$uuid,
            'amount'=>$payer['correction']['amount'],'reason'=>$payer['correction']['reason'],
            'proposal_fingerprint'=>$payer['proposal_fingerprint']];
    }

    private function classify(array $actor,array $input,bool $statusOnly,array $payer,string $approvalKey,
        string $reason,array $cfg,array $fiscalActor):array
    {
        if ($statusOnly) {
            $stmt=$this->db->prepare("SELECT UUID_EVENT,RESOURCE_ID,ACTOR_ID,SOURCE_ENVIRONMENT,CHANGESET_JSON FROM sif_audit_event
                WHERE REQUEST_ID=? AND ACTION='FISCAL_CORRECTION_CLASSIFIED' AND RESULT='SUCCEEDED' ORDER BY ID LIMIT 2");
            $stmt->execute([$approvalKey]); $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows===[]) return ['ok'=>true,'approval'=>null];
            if (count($rows)!==1 || $rows[0]['ACTOR_ID']!==$actor['actor_id'] || $rows[0]['RESOURCE_ID']!==$payer['invoice_uuid'] || strtoupper(trim($rows[0]['SOURCE_ENVIRONMENT']))!==strtoupper(trim((string)$this->config['env']))) throw SifException::conflict('USOC fiscal approval identity mismatch');
            $stored=json_decode($rows[0]['CHANGESET_JSON'],true,512,JSON_THROW_ON_ERROR);
            $storedFingerprint=hash('sha256',$payer['invoice_uuid'].'|'.($stored['source_fingerprint'] ?? '').'|'.($stored['correction_fingerprint'] ?? ''));
            if (!hash_equals((string)$payer['proposal_fingerprint'],$storedFingerprint)
                || ($stored['classification']['policy_version'] ?? null)!==$cfg['policy_version']) return ['ok'=>true,'approval'=>null,'review_required'=>true];
            return ['ok'=>true,'approval'=>['decision_event_uuid'=>$rows[0]['UUID_EVENT'],
                'invoice_type'=>$stored['classification']['invoice_type'] ?? null]];
        }
        if (!is_string($input['proposal_fingerprint'] ?? null)
            || !hash_equals((string)$payer['proposal_fingerprint'],$input['proposal_fingerprint'])) throw SifException::conflict('USOC fiscal proposal changed; load and review again');
        foreach (['invoice_type','legal_basis','business_facts'] as $key) if (!is_string($input[$key] ?? null)) throw SifException::validation('Missing human USOC fiscal classification');
        if (!in_array($input['invoice_type'],['R1','R3','R4'],true)) throw SifException::validation('Human fiscal invoice type is required');
        $classification=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>$reason,
            'policy_version'=>$cfg['policy_version'],'invoice_type'=>$input['invoice_type'],'rectification_mode'=>'DIFERENCIES'];
        $approved=(new FiscalCorrectionApprovalService(new ManualPaymentInvoiceRepository(),new SifAuditEventRepository(new UuidGenerator()),
            new FiscalCorrectionDecisionGuard(),new FiscalRectificationTypeCompatibility(),new FiscalCorrectionSourceGuard(),
            new FiscalCorrectionSourceFingerprint(),new RectificationDecisionFingerprint(),(string)$this->config['env']))->approve(
                $this->db,$fiscalActor,$payer['invoice_uuid'],$payer['correction'],$classification,
                ['legal_basis'=>$input['legal_basis'],'business_facts'=>$input['business_facts']],$approvalKey,$payer['source_fingerprint']);
        return ['ok'=>true,'approval'=>$approved];
    }
}
