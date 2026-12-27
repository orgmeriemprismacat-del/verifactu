<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Reuses UC-074 evidence and the UC-005 preview/confirm boundary for each payer. */
final class UsocCourseChangeFiscalService
{
    public function __construct(
        private FiscalCorrectionDecisionResolver $decisions,
        private RectificationCommandService $commands,
        private InternalRectificationScopeResolver $scopes,
        private UsocCourseChangeIdempotency $keys
    ) {}

    public static function correction(string $requestId, string $actorId, string $role, array $invoice): array
    {
        $amount = $invoice['TOTAL'] ?? null;
        if (!is_string($amount) && !is_int($amount)) throw SifException::conflict('Invalid USOC source total');
        try { $cents = DecimalAmount::cents($amount); }
        catch (\InvalidArgumentException) { throw SifException::conflict('Invalid USOC source total'); }
        if ($cents <= 0) throw SifException::conflict('USOC source total must be positive');
        return [
            'amount' => DecimalAmount::format(-$cents), 'reason' => 'CANVI_CURS', 'mode' => 'DIFERENCIES',
            'reference' => (new UsocCourseChangeIdempotency())->key($requestId,$role,'RECTIFY_SOURCE'),
            'concept' => 'Canvi de curs USOC · ' . $role, 'detail' => 'Rectificació íntegra del curs origen per canvi USOC',
            'created_by' => $actorId,
        ];
    }

    /** The native financing case, not the common IDPAG or identical
     * enrollment line, determines which party owns each fiscal obligation. */
    public static function assertPayerIdentity(array $case,array $invoices):void
    {
        $seen=[];
        foreach(['student','entity'] as $role){
            $prefix=strtoupper($role);$invoice=$invoices[$role]??null;
            $expected=$case['UUID_'.$prefix.'_INVOICE']??null;
            if($expected===null&&$role==='entity'&&$invoice===null)continue;
            if(!is_array($invoice)||!CourseReceiptOwnershipJournal::uuid($expected)
                ||($invoice['UUID_FACTURA']??null)!==$expected||isset($seen[$expected])
                ||($invoice['TIPUS_FACTURA']??null)!=='F1'
                ||($invoice['ESTAT_FACTURA']??null)!=='ISSUED'
                ||DecimalAmount::cents($invoice['TOTAL'])!==DecimalAmount::cents($case[$prefix.'_AMOUNT'])
                ||DecimalAmount::cents($invoice['TOTAL'])<=0)
                throw SifException::conflict('USOC native fiscal obligation differs for '.$role);
            $seen[$expected]=true;
        }
    }

    public static function assertNativeCase(\PDO $db,int $id,int $idpag,array $invoices):void
    {
        if(!$db->inTransaction())throw SifException::conflict('USOC source proof requires a transaction');
        $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findByInscriptionAndIdpag($db,$id,$idpag,true);
        if(!is_array($case))throw SifException::conflict('USOC native financing case missing');
        self::assertPayerIdentity($case,$invoices);
        foreach($invoices as $role=>$invoice){
            if($invoice===null)continue;
            $uuid=$invoice['UUID_FACTURA'];
            $current=(new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository())->findByUuid($db,$uuid,true);
            if(!is_array($current)||($current['TOTAL']??null)!==$invoice['TOTAL']||($current['ESTAT_FACTURA']??null)!=='ISSUED')
                throw SifException::conflict('USOC source changed before fiscal execution');
            $relations=RefundRegistrationSql::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE,VISIBLE_ALUMNE FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$uuid]);
            if(count($relations)!==1||($role==='entity'?!UsocEntityInvoiceLinkScope::matchesRelation($relations[0],$id,$idpag):
                ($relations[0]['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$relations[0]['SOURCE_ID']!==(string)$id
                ||(string)$relations[0]['IDPAG']!==(string)$idpag||$relations[0]['RELATION_TYPE']!=='ORIGIN')))
                throw SifException::conflict('USOC source invoice relation differs for '.$role);
        }
    }

    public function prepare(\PDO $db, string $requestId, string $actorId, array $roles, array $invoices, array $events): array
    {
        if (array_diff(array_keys($events), ['student','entity']) !== []) throw SifException::validation('Unknown USOC fiscal payer');
        $result = []; $seen = []; $seenInvoices=[];
        foreach (['student','entity'] as $role) {
            $invoice = $invoices[$role] ?? null;
            if ($invoice === null) {
                if (!empty($events[$role])) throw SifException::validation('USOC approval supplied for an unissued source invoice');
                continue;
            }
            $event = $events[$role] ?? null;
            if (!is_string($event) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$event) !== 1) {
                throw SifException::validation('USOC ' . $role . ' needs its own UC-074 approval UUID');
            }
            $event = strtolower($event);
            if (isset($seen[$event])) throw SifException::conflict('USOC payer approvals cannot be shared');
            $seen[$event] = true;
            $actor = $this->scopes->resolve(['actor_id'=>$actorId,'roles'=>$roles,
                'request_id'=>$this->keys->key($requestId,$role,'RECTIFY_SOURCE'), 'source_channel'=>'INTERNAL_API']);
            $input = $this->correction($requestId,$actorId,$role,$invoice);
            $uuid = (string) $invoice['UUID_FACTURA'];
            if(isset($seenInvoices[$uuid]))throw SifException::conflict('USOC payer invoices cannot be shared');
            $seenInvoices[$uuid]=true;
            $classification = $this->decisions->resolve($db,$event,$uuid,$input);
            if (preg_match('/^[a-f0-9]{64}$/D',(string)($classification['source_fingerprint'] ?? '')) !== 1) {
                throw SifException::conflict('USOC course change requires immutable UC-074 source evidence');
            }
            $input['type'] = $classification['invoice_type'];
            $preview = $this->commands->preview($actor,$uuid,$input,$classification,
                ['correlation_id'=>$this->keys->key($requestId,$role,'RECTIFY_SOURCE')]);
            $result[$role] = ['actor'=>$actor,'invoice_uuid'=>$uuid,'input'=>$input,
                'classification'=>$classification,'fingerprint'=>$preview['fingerprint']];
        }
        return $result;
    }

    /** Reconcile both native fiscal results before an economic application.
     * An R for the other payer or an unrelated issued F1 is not an ACK. */
    public static function assertCorrectionResult(\PDO $db,array $approval,array $result):void
    {
        if(!$db->inTransaction())throw SifException::conflict('USOC correction proof requires a transaction');
        $original=$approval['invoice_uuid'];$rect=$result['uuid_factura']??null;
        $event=$approval['classification']['decision_event_uuid']??null;
        if(!CourseReceiptOwnershipJournal::uuid($rect)||!CourseReceiptOwnershipJournal::uuid($event)
            ||$rect===$original||($result['fingerprint_verified']??false)!==true
            ||($result['fingerprint']??null)!==$approval['fingerprint'])
            throw SifException::conflict('USOC native rectification result is not acknowledged');
        $links=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$original]);
        $inverse=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE',[$rect]);
        if(count($links)!==1)throw SifException::conflict('USOC source correction differs');
        TransitionalCourseChangeFiscalHandoff::assertSingleDifferenceRelation($links[0],$inverse,$original,$rect);
        // Existing UC005 confirmation provides immutable fiscal identity and
        // source classification. The native audit is checked for this payer.
        $audit=RefundRegistrationSql::rows($db,"SELECT RESOURCE_ID,CHANGESET_JSON FROM sif_audit_event
            WHERE UUID_EVENT=? AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='RECTIFICATION_CONFIRM'
              AND RESULT IN ('SUCCEEDED','REUSED') FOR UPDATE",[$result['audit']['uuid_audit_event']??'',$rect]);
        if(count($audit)!==1)throw SifException::conflict('USOC correction audit missing');
        $change=json_decode($audit[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(($change['classification']['decision_event_uuid']??null)!==$event
            ||($change['fingerprint']??null)!==$approval['fingerprint'])
            throw SifException::conflict('USOC correction belongs to another fiscal decision');
        $doc=TransitionalCourseChangeFiscalHandoff::document($db,$rect);
        $source=TransitionalCourseChangeFiscalHandoff::document($db,$original);
        $holder=static fn(array $d):string=>strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)$d['BILLING_NIF_CIF'])));
        if(!str_starts_with($doc['TIPUS_FACTURA'],'R')||$doc['ESTAT_FACTURA']!=='ISSUED'
            ||DecimalAmount::cents($doc['TOTAL'])!==DecimalAmount::cents($approval['input']['amount'])
            ||$holder($doc)===''||$holder($doc)!==$holder($source))
            throw SifException::conflict('USOC fiscal correction amount or holder differs');
    }

    public function confirm(array $approval): array
    {
        return $this->commands->confirm($approval['actor'],$approval['invoice_uuid'],$approval['input'],
            $approval['classification'],$approval['fingerprint'],['reject_previously_rectified_original'=>true]);
    }
}
