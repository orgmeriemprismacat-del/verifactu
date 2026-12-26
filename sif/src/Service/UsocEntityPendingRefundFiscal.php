<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{DocumentJobRepository,FiscalCorrectionDecisionRepository,FiscalSequenceRepository,InvoiceRepository,ManualPaymentInvoiceRepository,OperationalEventRepository,RectificationRepository,SifAuditEventRepository};

/** Composition of the existing UC074 classifier/UC005 issuer. Fiscal issuance
 * and its success audit are atomic; the independent FAC044 ACK may be retried. */
final class UsocEntityPendingRefundFiscal
{
    public function __construct(private PDO $db,private array $config) {}
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('USOC entity fiscal proof unavailable');}

    private function actor(array $identity):array
    {
        $p=$this->config['rectification']??[];
        self::need(($p['enabled']??false)===true);
        return (new InternalRectificationScopeResolver($p['write_roles']??[]))->resolve($identity);
    }

    private function classification(string $uuid,string $invoice,array $correction):array
    {
        return (new FiscalCorrectionDecisionResolver(new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(),null,(string)($this->config['fiscal_correction']['policy_version']??''),
            (string)($this->config['env']??''),true))->resolve($this->db,$uuid,$invoice,$correction);
    }

    private function commands():RectificationCommandService
    {
        $fingerprints=new PayloadIdempotencyValidator();$invoices=new ManualPaymentInvoiceRepository();
        $invoiceService=new InvoiceService(new TransactionRunner($this->db),new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),new InvoiceRepository(new UuidGenerator(),new HashCalculator()),null,null,$fingerprints);
        $manual=new ManualRectificationService($invoices,new RectificationRepository(),new ManualRectificationPayloadBuilder(),$invoiceService);
        $issuer=$this->config['issuer']??[];$aeat=$this->config['aeat']??[];
        return new RectificationCommandService($this->db,$invoices,new ManualRectificationPayloadBuilder(),$manual,
            new FiscalCorrectionDecisionGuard(),$fingerprints,new SifAuditEventRepository(new UuidGenerator()),
            new OperationalEventRepository(new UuidGenerator()),(string)$this->config['env'],
            new AeatRectificationMapper($invoices,(string)($issuer['nif']??''),(string)($issuer['name']??''),[
                'system_name'=>(string)($aeat['system_name']??''),'system_id'=>(string)($aeat['system_id']??''),
                'system_version'=>(string)($aeat['system_version']??''),'installation_id'=>(string)($aeat['installation_id']??'')],false),
            new DocumentJobRepository(new UuidGenerator()),(string)($this->config['documents']['generator_version']??'invoice-documents-v1'),true);
    }

    public function approveAndPreview(array $identity,array $fiscalActor,string $case,string $invoice,array $d):array
    {
        $rectActor=$this->actor($identity);
        $correlation='FAC044:USOC:'.$case;
        $reference=$correlation.':RECT';
        $correction=['amount'=>$d['fiscal_amount'],'reason'=>'BAIXA_USOC_ENTITAT','mode'=>$d['mode'],
            'concept'=>'Baixa USOC · quota de l’entitat','detail'=>$d['fiscal_reason'],'reference'=>$reference];
        $classification=['decision'=>'RECTIFICATION','source_uc'=>'UC-74','reason_code'=>'BAIXA_USOC_ENTITAT',
            'policy_version'=>$this->config['fiscal_correction']['policy_version']??'',
            'invoice_type'=>$d['type'],'rectification_mode'=>$d['mode']];
        $request='FAC044:USOC:'.hash('sha256',json_encode([$case,$identity['actor_id'],$d],JSON_THROW_ON_ERROR));
        $approval=(new FiscalCorrectionApprovalService(new ManualPaymentInvoiceRepository(),
            new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),
            new FiscalRectificationTypeCompatibility(),new FiscalCorrectionSourceGuard(),
            new FiscalCorrectionSourceFingerprint(),new RectificationDecisionFingerprint(),(string)$this->config['env']))
            ->approve($this->db,$fiscalActor,$invoice,$correction,$classification,
                ['legal_basis'=>$d['legal_basis'],'business_facts'=>$d['fiscal_reason']],$request);
        $uuid=$approval['decision_event_uuid'];
        $resolved=$this->classification($uuid,$invoice,$correction);
        $preview=$this->commands()->preview($rectActor,$invoice,$correction,$resolved,['correlation_id'=>$correlation]);
        return ['classification_uuid'=>$uuid,'fingerprint'=>$preview['fingerprint'],'correlation'=>$correlation,
            'correction'=>$correction,'preview'=>array_intersect_key($preview,array_flip(['fingerprint','classification','fiscal_effect','totals','lines','num_visible_rectificada']))];
    }

    /** Recovery accepts only the unique immutable successful audit belonging
     * to this exact FAC044 approval, fingerprint, source and fiscal family. */
    private function committed(string $invoice,array $decision):?string
    {
        $rows=InvoicePaymentLinkService::rows($this->db,"SELECT RESOURCE_ID,CHANGESET_JSON,AFTER_HASH
            FROM sif_audit_event WHERE CORRELATION_ID=? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT='SUCCEEDED'
            AND SOURCE_ENVIRONMENT=? LIMIT 2",[$decision['correlation'],strtoupper((string)$this->config['env'])]);
        if($rows===[])return null;
        self::need(count($rows)===1);
        $r=$rows[0];$change=json_decode($r['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        $uuid=$r['RESOURCE_ID'];
        self::need(($change['fingerprint']??null)===$decision['fingerprint']
            &&($change['classification']['decision_event_uuid']??null)===$decision['classification_uuid']
            &&preg_match('/^[a-f0-9]{64}$/D',(string)$r['AFTER_HASH'])===1);
        $rels=InvoicePaymentLinkService::rows($this->db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?',[$invoice]);
        self::need(count($rels)===1&&$rels[0]['UUID_FACTURA_RECTIFICATIVA']===$uuid);
        return $uuid;
    }

    public function confirm(array $identity,string $invoice,array $decision):string
    {
        $actor=$this->actor($identity);
        $existing=$this->committed($invoice,$decision);
        if($existing!==null)return $existing;
        self::need(InvoicePaymentLinkService::rows($this->db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=?',[$invoice])===[]);
        $resolved=$this->classification($decision['classification_uuid'],$invoice,$decision['correction']);
        $result=$this->commands()->confirm($actor,$invoice,$decision['correction'],$resolved,$decision['fingerprint'],
            ['correlation_id'=>$decision['correlation'],'reject_previously_rectified_original'=>true]);
        $uuid=$this->committed($invoice,$decision);
        self::need($uuid!==null&&($result['uuid_factura']??null)===$uuid);
        return $uuid;
    }
}
