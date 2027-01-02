<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** An original instrument is a refund destination, not a person's economic
 * identity. Never export this proof as owner_verified, wallet or consent. */
final class Fac044OriginalTpvReturn
{
    public const SCHEMA='FAC044_ORIGINAL_TPV_V1';
    public const BENEFICIARY='ORIGINAL_TPV';
    public const BANK_SCHEMA='FAC044_DIRECT_BANK_V1';
    public const SELECTED_TPV='FAC044_SELECTED_TPV_V1';
    public const SELECTED_BANK='FAC044_SELECTED_BANK_V1';
    public const TRANSFER='SETTLED_TRANSFER';

    public static function receiptDestination(mixed $type):bool
    {return in_array($type,[self::BENEFICIARY,self::TRANSFER],true);}

    public static function independentPart(array $p):bool
    {return ($p['direct_independent_receipt']??null)===true&&($p['uc004_entity_line']??null)===1
        &&array_key_exists('source_enrollment_id',$p)&&$p['source_enrollment_id']===null;}

    private static function directPart(array $p):bool
    {return self::independentPart($p)||(RefundRegistrationSourceResolver::kind($p)==='MEMBER'&&is_int($p['source_enrollment_id']??null));}

    public static function validScope(array $scope):bool
    {return in_array($scope['schema']??null,[self::SCHEMA,self::BANK_SCHEMA,self::SELECTED_TPV,self::SELECTED_BANK],true);}

    public static function selectedScope(array $scope):bool
    {return in_array($scope['schema']??null,[self::SELECTED_TPV,self::SELECTED_BANK],true);}

    public static function tpvScope(array $scope):bool
    {return in_array($scope['schema']??null,[self::SCHEMA,self::SELECTED_TPV],true);}

    public static function orderedScope(array $scope):array
    {
        $keys=['schema','uuid_payment','ds_order','enrollment_id','uuid_factura','line_id','lots','confirmed_charge_cents'];
        self::need(count($scope)===count($keys)&&array_diff($keys,array_keys($scope))===[]&&self::validScope($scope));
        $out=[];foreach($keys as $key)$out[$key]=$scope[$key];
        return $out;
    }

    public static function sameScope(array $a,array $b):bool
    {return self::orderedScope($a)===self::orderedScope($b);}

    /** Exact confirmed transfer recorded by the native INTRANET receipt owner.
     * A migrated ledger entry or a bank reference alone does not qualify. */
    public static function lockedBankCharge(PDO $db,string $uuid):array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($uuid));
        $p=InvoicePaymentLinkService::one($db,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        self::need(is_array($p)&&$p['TIPUS_MOVIMENT']==='CHARGE'&&$p['ESTAT']==='CONFIRMED'
            &&$p['METODE']==='TRANSFERENCIA'&&$p['SOURCE_CHANNEL']==='INTRANET'&&empty($p['DS_ORDER'])
            &&is_string($p['REFERENCIA_BANCARIA'])&&trim($p['REFERENCIA_BANCARIA'])!==''
            &&CourseReceiptOwnershipJournal::sha($p['PAYLOAD_HASH']??null)&&DecimalAmount::cents($p['IMPORT'])>0);
        $ref=$p['REFERENCIA_BANCARIA'];
        $keys=['BANK_REFERENCE|'.$ref,'BANK_REF|'.$ref];
        if(!empty($p['PROVIDER_REF']))$keys[]='PROVIDER_REF|'.$p['PROVIDER_REF'];
        $claims=InvoicePaymentLinkService::rows($db,'SELECT RECEIPT_KEY,UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN ('.implode(',',array_fill(0,count($keys),'?')).') FOR UPDATE',$keys);
        self::need(array_intersect(array_column($claims,'RECEIPT_KEY'),array_slice($keys,0,2))!==[]
            &&array_values(array_unique(array_column($claims,'UUID_PAYMENT')))===[$uuid]);
        if(!empty($p['PROVIDER_REF']))self::need(in_array('PROVIDER_REF|'.$p['PROVIDER_REF'],array_column($claims,'RECEIPT_KEY'),true));
        $other=InvoicePaymentLinkService::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE REFERENCIA_BANCARIA=? LIMIT 2 FOR UPDATE',[$ref]);
        self::need(array_column($other,'UUID_PAYMENT')===[$uuid]);
        return $p;
    }

    /** No bank instruction: only re-read the registered source receipt. */
    public static function lockedReceipt(PDO $db,string $uuid):array
    {
        $p=InvoicePaymentLinkService::one($db,'SELECT METODE,DS_ORDER FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$uuid]);
        self::need(is_array($p));
        if($p['METODE']==='TRANSFERENCIA')return self::lockedBankCharge($db,$uuid);
        self::need($p['METODE']==='REDSYS'&&is_string($p['DS_ORDER']));
        return IndependentInvoiceRefundLedger::lockedOriginalCharge($db,$uuid,$p['DS_ORDER'],true);
    }

    public static function candidateForSnapshot(PDO $db,int $id,array $snapshot):?array
    {
        $payments=array_unique(array_column($snapshot['receipt_attributions_by_lot']??[],'uuid_payment'));
        if(count($payments)!==1||!is_string(reset($payments)))return null;
        return self::candidate($db,$id,$snapshot,reset($payments));
    }

    /** A local receipt scope is not a personal ownership certificate. */
    public static function scoped(PDO $db,int $id,array $snapshot):array
    {
        if(($snapshot['owner_verified']??false)===true)return $snapshot;
        $scope=self::candidateForSnapshot($db,$id,$snapshot);
        if($scope!==null)$snapshot['original_tpv_scope']=$scope;
        return $snapshot;
    }

    private static function need(bool $ok):void
    {
        if(!$ok) throw new \DomainException('FAC044 original TPV receipt requires review');
    }

    /** Only one directly attributed, individual CURS capture. The normal
     * snapshot has already reconciled physical and fiscal lots and protection. */
    public static function read(PDO $db,int $id,array $snapshot,string $payment,bool $selected=false):array
    {
        // PRE may verify a single original receipt. This grants no bank execution authority.
        if (getenv('SIF_ENV')!=='development') {
            self::need(!$selected && TransitionalBusinessRuntime::paidIndividualPre());
            TransitionalBusinessRuntime::assertDatabase($db,'sif');
        }
        self::need($db->inTransaction()&&($snapshot['receipts_verified']??false)===true
            &&CourseReceiptOwnershipJournal::uuid($payment)&&$id>0);
        $roots=$snapshot['receipt_attributions_by_lot']??[];
        self::need(is_array($roots)&&$roots!==[]&&count($roots)<=200);
        // A selected refund can have several receipts, but each must independently
        // be an exact, unmixed native allocation to the SAME individual fiscal
        // line. No ownership relation between the instruments is asserted.
        if($selected){
            $groups=[];foreach($roots as $lot=>$root){
                self::need(CourseReceiptOwnershipJournal::uuid($root['uuid_payment']??null));
                $groups[$root['uuid_payment']][$lot]=$root;
            }
            self::need(isset($groups[$payment])&&count($groups)<=20);
            ksort($groups,SORT_STRING);$scopes=[];
            foreach($groups as $uuid=>$group){$one=$snapshot;$one['receipt_attributions_by_lot']=$group;
                $scopes[$uuid]=self::read($db,$id,$one,$uuid);}
            $chosen=$scopes[$payment];
            foreach($scopes as $scope)self::need($scope['uuid_factura']===$chosen['uuid_factura']&&$scope['line_id']===$chosen['line_id']);
            $chosen['schema']=self::tpvScope($chosen)?self::SELECTED_TPV:self::SELECTED_BANK;
            return $chosen;
        }
        $charge=self::lockedReceipt($db,$payment);
        $invoice=null;$line=null;$lots=[];
        foreach($roots as $lot=>$r){
            self::need(($r['uuid_payment']??null)===$payment&&($r['root_movement_uuid']??null)===$lot
                &&($r['root_enrollment_id']??null)===$id
                &&!isset($r['incoming_transfer_uuid'])&&!isset($r['compensation_receipt_uuid'])&&!isset($r['historical_receipt_parts'])
                &&($r['current_invoice_uuid']??null)===($r['uuid_factura']??null)
                &&CourseReceiptOwnershipJournal::uuid($r['uuid_factura']??null)&&is_int($r['line_id']??null)&&$r['line_id']>0);
            $invoice??=$r['uuid_factura'];$line??=$r['line_id'];
            self::need($invoice===$r['uuid_factura']&&$line===$r['line_id']);
            $lots[]=$lot;
        }
        $f=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$line]);
        self::need(is_array($f)&&$f['UUID_FACTURA']===$invoice&&$f['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$f['SOURCE_ID']===(string)$id);
        // Full gross capture allocated to one original enrollment/invoice.
        // Include spent lots: multiple original recipients must not pass.
        $rows=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($db,$payment,true);
        $total=0;$seen=[];
        foreach($rows as $r){
            self::need(($r['UUID_PAYMENT']??null)===$payment&&($r['UUID_FACTURA']??null)===$invoice
                &&(string)($r['ID_FACTURA_LINIA']??'')===(string)$line
                &&(string)($r['ID_INSC_DESTI']??'')===(string)$id&&($r['CURRENCY']??null)==='EUR'
                &&CourseReceiptOwnershipJournal::uuid($r['UUID_MOVEMENT']??null)&&!isset($seen[$r['UUID_MOVEMENT']]));
            $seen[$r['UUID_MOVEMENT']]=true;$total+=DecimalAmount::cents($r['IMPORT']);
        }
        self::need($total===DecimalAmount::cents($charge['IMPORT'])&&array_diff($lots,array_keys($seen))===[]);
        sort($lots,SORT_STRING);
        // Also require the complete fiscal allocation, not only the money lots.
        $alloc=InvoicePaymentLinkService::rows($db,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? FOR UPDATE',[$payment]);
        $allocated=0;foreach($alloc as $a){self::need($a['UUID_FACTURA']===$invoice&&in_array($a['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true));$allocated+=DecimalAmount::cents($a['IMPORT_ASSIGNAT']);}
        self::need($allocated===$total);
        return ['schema'=>$charge['METODE']==='REDSYS'?self::SCHEMA:self::BANK_SCHEMA,'uuid_payment'=>$payment,'ds_order'=>$charge['DS_ORDER']?:null,'enrollment_id'=>$id,
            'uuid_factura'=>$invoice,'line_id'=>$line,'lots'=>$lots,'confirmed_charge_cents'=>$total];
    }

    public static function candidate(PDO $db,int $id,array $snapshot,string $payment):?array
    {
        try{return self::read($db,$id,$snapshot,$payment);}
        catch(\DomainException|SifException){return null;}
    }

    public static function matches(array $source,array $scope):bool
    {
        if(self::selectedScope($scope)){
            $expected=[];
            foreach(($source['receipt_attributions_by_lot']??[]) as $lot=>$root)
                if(($root['uuid_payment']??null)===($scope['uuid_payment']??null))$expected[]=$lot;
            sort($expected,SORT_STRING);
            if($expected!==($scope['lots']??null))return false;
        }
        return self::validScope($scope)&&($source['original_tpv_scope']??null)===$scope
            &&($source['receipts_verified']??null)===true
            &&is_array($scope['lots']??null)&&$scope['lots']!==[]
            &&(self::selectedScope($scope)||array_diff(array_keys($source['eligible_lots']??[]),$scope['lots'])===[])
            &&array_diff($scope['lots'],array_keys($source['eligible_lots']??[]))===[];
    }

    public static function destinationHash(string $payment,string $order):string
    {return hash('sha256',self::SCHEMA.'|'.$payment.'|'.$order);}

    /** The independent settled-receipt signer attests the same original order,
     * not a fictional person. This identity is never accepted on bank rails,
     * credits, specialist or multisource allocations. */
    public static function assertEvidence(array $e):void
    {
        $type=$e['beneficiary']['type']??null;
        if($type===self::TRANSFER){self::assertTransferEvidence($e);return;}
        if($type!==self::BENEFICIARY) return;
        $o=$e['redsys_origin']??[];$parts=$e['allocations']??[];
        self::need(($e['environment']??null)==='development'&&($e['method']??null)==='REDSYS'
            &&is_array($o)&&CourseReceiptOwnershipJournal::uuid($o['uuid_payment']??null)&&is_string($o['ds_order']??null)
            &&($e['beneficiary']['ref']??null)===$o['uuid_payment']
            &&($e['beneficiary']['destination_sha256']??null)===self::destinationHash($o['uuid_payment'],$o['ds_order'])
            &&($e['beneficiary']['name']??null)==='TPV original'
            &&is_array($parts)&&array_is_list($parts)&&count($parts)===1&&is_array($parts[0]));
        $p=$parts[0];
        self::need(self::directPart($p)
            &&($p['owner_type']??null)===self::BENEFICIARY&&($p['owner_ref']??null)===$o['uuid_payment']
            &&($p['ownership_basis']??null)==='DIRECT'&&($p['ownership_evidence_ref']??null)===self::destinationHash($o['uuid_payment'],$o['ds_order'])
            &&($p['consent_evidence_ref']??null)===null&&($p['uuid_credit']??null)===null
            &&!isset($p['credit_ownership_bindings'])&&!isset($p['uuid_application'])
            &&($p['origin_payment_uuids']??null)===[$o['uuid_payment']]
            &&(!self::independentPart($p)||!isset($p['pending_refund_reservations'])));
        IndependentInvoiceRefundLedger::assertReceiptMethod($e);
    }

    /** Signed settlement, not a certificate of a person's identity. The hash
     * binds the actual source document to one original receipt. No consent,
     * credit, multiple origins or notification can be inferred from it. */
    public static function assertTransferEvidence(array $e):void
    {
        $parts=$e['allocations']??[];$b=$e['beneficiary']??[];$uuid=$b['ref']??null;
        self::need(($e['environment']??null)==='development'&&($e['method']??null)==='TRANSFERENCIA'
            &&!isset($e['redsys_origin'])&&CourseReceiptOwnershipJournal::uuid($uuid)
            &&CourseReceiptOwnershipJournal::sha($e['source_evidence_sha256']??null)
            &&($b['name']??null)==='Transferència registrada'
            &&($b['destination_sha256']??null)===$e['source_evidence_sha256']
            &&($e['notification']??null)===null&&is_array($parts)&&array_is_list($parts)&&count($parts)===1&&is_array($parts[0]));
        $p=$parts[0];
        self::need(self::directPart($p)
            &&($p['owner_type']??null)===self::TRANSFER&&($p['owner_ref']??null)===$uuid
            &&($p['ownership_basis']??null)==='DIRECT'&&($p['ownership_evidence_ref']??null)===$e['source_evidence_sha256']
            &&($p['consent_evidence_ref']??null)===null&&($p['uuid_credit']??null)===null
            &&!isset($p['credit_ownership_bindings'])&&!isset($p['uuid_application'])
            &&($p['origin_payment_uuids']??null)===[$uuid]
            &&(!self::independentPart($p)||!isset($p['pending_refund_reservations'])));
    }

    /** Checked under case and FLOW locks before UC028 registers any receipt. */
    public static function assertCase(array $case,array $evidence):void
    {
        $display=json_decode($case['display_json'],true,16,JSON_THROW_ON_ERROR);
        $scope=$display['original_tpv_scope']??null;
        // Neutral destinations are valid only on an explicitly scoped FAC044 case.
        if($scope===null){self::need(!self::receiptDestination($evidence['beneficiary']['type']??null));return;}
        self::need(self::validScope($scope));
        self::assertEvidence($evidence);
        $origin=$evidence['redsys_origin']??[];
        $parts=$evidence['allocations']??[];
        $method=$evidence['method']??null;
        self::need(($method==='TRANSFERENCIA'||($method==='REDSYS'&&self::tpvScope($scope)
            &&($origin['uuid_payment']??null)===$scope['uuid_payment']&&($origin['ds_order']??null)===$scope['ds_order']))
            &&is_array($parts)&&array_is_list($parts)&&count($parts)===1&&is_array($parts[0])
            &&($parts[0]['source_enrollment_id']??null)===$scope['enrollment_id']
            &&($parts[0]['uuid_factura']??null)===$scope['uuid_factura']
            &&($parts[0]['origin_payment_uuids']??null)===[$scope['uuid_payment']]
            &&($parts[0]['ownership_basis']??null)==='DIRECT'&&($parts[0]['uuid_credit']??null)===null
            &&!isset($parts[0]['credit_ownership_bindings'])&&RefundRegistrationSourceResolver::kind($parts[0])==='MEMBER');
    }

    /** Actual UC028 selected movements must be direct on the same enrollment
     * and invoice; matching only the ancestry of a transferred lot is unsafe. */
    public static function assertSelection(PDO $db,array $evidence,array $selection):void
    {
        if(!self::receiptDestination($evidence['beneficiary']['type']??null))return;
        self::assertEvidence($evidence);
        $p=$evidence['allocations'][0];$id=$p['source_enrollment_id'];$uuid=$p['origin_payment_uuids'][0];
        self::need(count($selection)===1&&isset($selection[$id])&&$selection[$id]!==[]);
        $charge=self::lockedReceipt($db,$uuid);
        self::need(DecimalAmount::cents($charge['IMPORT'])>=RefundRegistrationSourceResolver::cents($evidence['amount'])
            &&$charge['DATA_MOVIMENT']<=$evidence['settled_at']);
        if($evidence['method']==='REDSYS')self::need($charge['METODE']==='REDSYS'&&$charge['DS_ORDER']===$evidence['redsys_origin']['ds_order']);
        $roots=(new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findLogicalExternalAllocationsForPayment($db,$uuid,true);
        $gross=0;$seen=[];
        foreach($roots as $root){
            self::need(($root['UUID_PAYMENT']??null)===$uuid&&($root['UUID_FACTURA']??null)===$p['uuid_factura']
                &&(int)($root['ID_INSC_DESTI']??0)===$id&&($root['CURRENCY']??null)==='EUR'
                &&CourseReceiptOwnershipJournal::uuid($root['UUID_MOVEMENT']??null)&&!isset($seen[$root['UUID_MOVEMENT']]));
            $seen[$root['UUID_MOVEMENT']]=$root['ID_FACTURA_LINIA'];$gross+=DecimalAmount::cents($root['IMPORT']);
        }
        self::need($gross===DecimalAmount::cents($charge['IMPORT'])&&array_diff_key($selection[$id],$seen)===[]);
        foreach($selection[$id] as $lot=>$n){
            $r=InvoicePaymentLinkService::one($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]);
            self::need(is_array($r)&&$r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['UUID_PAYMENT']===$uuid
                &&(int)$r['ID_INSC_DESTI']===$id
                &&(int)($r['ID_INSC_ORIGEN']??0)===0&&$r['UUID_CREDIT']===null);
            $line=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE',[$seen[$lot]]);
            self::need(is_array($line)&&$line['SOURCE_TYPE']==='INSCRIPCIO'&&$line['UUID_FACTURA']===$p['uuid_factura']&&(string)$line['SOURCE_ID']===(string)$id);
        }
    }
}
