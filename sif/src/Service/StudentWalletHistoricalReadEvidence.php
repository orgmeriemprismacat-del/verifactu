<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Only Consulta alumne's read owner constructs this adapter. An old fiscal
 * producer proves context, not a new authorization, receipt or debit permit.
 * No fund movement, historical allocation or fiscal document is rewritten. */
final class StudentWalletHistoricalReadEvidence
{
    private array $restrictions=[];
    private ?PDO $session=null;
    private array $legacyScopes=[];

    public function __construct(private \Closure|TransitionalEnrollmentCommercialEvidence $direct,private array $shared=[],private array $receiptMembers=[],private array $idpags=[],private array $creditConfig=[]) {}

    public function sharedBaseline(int $member):array
    {
        $baseline=$this->shared[$member]??[];
        // The current writer does not yet support allocating the residual
        // of a historical PACK/GRUP root as a new independent transfer.
        if (in_array($baseline['shared_family']['owner']??null,['PACK','GRUP'],true)) $this->restrict('SHARED_RECEIPT');
        return $baseline;
    }

    public function crossMemberIdpags(string $payment,array $members):array
    {
        sort($members,SORT_NUMERIC);
        if(($this->receiptMembers[$payment]??null)!==$members)
            throw new \DomainException('REVIEW: receipt membership was not pre-locked');
        $map=[];
        foreach($members as $id){
            if(!isset($this->idpags[$id]))throw new \DomainException('REVIEW: receipt member was not pre-locked');
            $map[$id]=$this->idpags[$id];
        }
        return $map;
    }

    public function legacyCreditOwner(PDO $sif,array $credit,array $graph):?array
    {
        $this->restrict();
        return HistoricalCreditOwnership::read($sif,$credit,$graph,$this->creditConfig);
    }

    public function restricted():bool { return $this->restrictions!==[]; }
    public function restrictions():array { return array_keys($this->restrictions); }
    public function restrict(string $reason='COMPENSATION'):void { $this->restrictions[$reason]=true; }

    /** Resolve unscoped UC071 / cancellation edges only through their native
     * immutable producer and completed academic terminal. No FIFO or inferred
     * invoice identity from the historical receipt. */
    public function scope(PDO $db,array $movement):array
    {
        if(($movement['MOVEMENT_TYPE']??null)==='COMPENSATION_ALLOCATION'){
            $movement=TransitionalEnrollmentFundSnapshot::compensationMovement($db,$movement);
            $this->restrict();
        }
        $current=TransitionalEnrollmentFundSnapshot::currentInvoiceScope($movement);
        if ($current!==null) return ['source'=>$movement['SOURCE_UUID_FACTURA']??null,'destination'=>$current];
        if (!$db->inTransaction()||($this->session!==null&&$this->session!==$db))
            throw new \LogicException('Locked historical read required');
        $this->session=$db;
        $id=$movement['UUID_MOVEMENT']??null;
        if (!CourseReceiptOwnershipJournal::uuid($id)) throw new \DomainException('REVIEW: invalid legacy movement identity');
        $facts=array_intersect_key($movement,array_flip(['ID','UUID_MOVEMENT','UUID_OPERATION','IDEMPOTENCY_KEY','MOVEMENT_TYPE',
            'ID_INSC_ORIGEN','ID_INSC_DESTI','UUID_PAYMENT','UUID_CREDIT','UUID_FACTURA','ID_FACTURA_LINIA',
            'SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA','IMPORT','CURRENCY','CORRELATION_ID','ORDRE','REVERSES_UUID_MOVEMENT']));
        ksort($facts,SORT_STRING);
        if (isset($this->legacyScopes[$id])) {
            if ($this->legacyScopes[$id]['facts']!==$facts) throw new \DomainException('REVIEW: legacy movement changed');
            return $this->legacyScopes[$id]['scope'];
        }
        $binding=RefundRegistrationMonetaryLineage::inspectHistoricalTransferBinding($db,$movement);
        $scope=self::validatedBinding($movement,$binding);
        $key=$movement['IDEMPOTENCY_KEY']??'';
        if (preg_match('/^UC071\\|([a-f0-9-]{36})\\|REALLOCATE$/D',$key,$m)) {
            $rows=InvoicePaymentLinkService::rows($db,'SELECT STATUS,ACADEMIC_COMPLETED_AT FROM course_change_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE',[$m[1]]);
            $completed=count($rows)===1&&$rows[0]['STATUS']==='COMPLETED'&&!empty($rows[0]['ACADEMIC_COMPLETED_AT']);
        } elseif (preg_match('/^CANCEL\\|([A-Za-z0-9._:@-]{1,120})\\|COMPENSATE$/D',$key,$m)) {
            $rows=InvoicePaymentLinkService::rows($db,'SELECT STATE FROM enrollment_cancellation_case WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$m[1]]);
            $completed=count($rows)===1&&$rows[0]['STATE']==='COMPLETED';
        } else $completed=false;
        if (!$completed) throw new \DomainException('REVIEW: historical academic terminal not completed');
        $this->restrict('LEGACY_SCOPE');
        $this->legacyScopes[$id]=['facts'=>$facts,'scope'=>$scope];
        return $scope;
    }

    public static function validatedBinding(array $movement,array $binding):array
    {
        if (($movement['MOVEMENT_TYPE']??null)!=='INTERNAL_TRANSFER'
            ||TransitionalEnrollmentFundSnapshot::currentInvoiceScope($movement)!==null
            ||!CourseReceiptOwnershipJournal::sha($binding['binding_hash']??null)
            ||!CourseReceiptOwnershipJournal::uuid($binding['source_invoice']??null)
            ||!CourseReceiptOwnershipJournal::uuid($binding['destination_invoice']??null)
            ||($binding['source_enrollment_id']??null)!==(int)($movement['ID_INSC_ORIGEN']??0)
            ||($binding['destination_enrollment_id']??null)!==(int)($movement['ID_INSC_DESTI']??0)
            ||$binding['source_enrollment_id']<1||$binding['destination_enrollment_id']<1
            ||$binding['source_enrollment_id']===$binding['destination_enrollment_id'])
            throw new \DomainException('REVIEW: historical fiscal context differs');
        return ['source'=>$binding['source_invoice'],'destination'=>$binding['destination_invoice']];
    }

    public function __invoke(PDO $sif,int $id,array $roots,?int $destination=null):array
    {
        if ($destination!==null||!$sif->inTransaction())
            throw new \DomainException('Historical wallet evidence is read only');
        $ordinary=[];$compensations=[];
        foreach ($roots as $lot=>$root) {
            if (isset($root['compensation_receipt_uuid'])&&!isset($root['incoming_transfer_uuid'])) $compensations[$lot]=$root;
            else $ordinary[$lot]=$root;
        }
        $proof=($this->direct)($sif,$id,$ordinary,null,$this);
        foreach ($compensations as $lot=>$root) {
            // The identical canonical persisted scope and credit owner used
            // by the reservation adapter; a compensation is not fresh cash.
            $rows=InvoicePaymentLinkService::rows($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]);
            $verified=count($rows)===1?TransitionalEnrollmentFundSnapshot::compensationRoot($sif,$rows[0],$this):null;
            $expected=$root;unset($expected['current_invoice_uuid'],$expected['remaining_cents']);
            $proof['verified_lots'][$lot]=$verified===$expected&&($root['root_enrollment_id']??null)===$id
                &&CourseReceiptOwnershipJournal::sha($root['credit_owner_key']??null);
            $this->restrict();
        }
        return $proof;
    }
}
