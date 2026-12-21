<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;
use Prisma\Sif\Repository\InvoiceBeforePaymentFiscalConfirmationRepository;

/** UC004 individual course in the manual workspace. No payment block,
 * receipt, bank reference, or simulated service date is ever generated. */
final class ManualWorkspaceUc004Command
{
    public const TERMINAL_RELEASED = false;

    public static function scope(array $observation): array
    {
        $scope=$observation['scope']??[];
        $plan=$observation['plan']??[];
        if (($observation['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||($scope['kind']??null)!=='CURS'||count($scope['member_ids']??[])!==1
            ||($scope['paid']??null)!=='0.00'||($plan['owner']??null)!=='UC004'
            ||($plan['mode']??null)!=='NONE'||($plan['action']??null)!=='PREINVOICE_CANDIDATE'
            ||($plan['new_invoice_amount']??null)!==($scope['net']??null)
            ||($plan['receipt']??null)!==null||($plan['invoice_allocations']??null)!==[])
            throw SifException::conflict('UC004 requires one unpaid, unbilled course');
        return $scope;
    }

    /** Server preparation shared by preview and eventual confirmation.
     * The old school/multi-enrollment assembler remains untouched. */
    public static function buildInput(array $scope,array $contract,array $billing,array $choice,string $actor):array
    {
        $context=$contract['context']; $price=$contract['price'];
        $i=$context['inscription']; $course=$context['course'];
        $net=$scope['net']; $id=$scope['member_ids'][0]; $idpag=$scope['idpag'];
        $gross=$price['gross']; $discount=$price['discount'];
        $name=trim((string)($course['NOM_CURS']??''));
        if($name===''||strlen($name)>160||preg_match('/[\x00-\x1f\x7f]/',$name)
            ||(string)($i['ID']??'')!==(string)$id||(string)($i['IDPAG']??'')!==(string)$idpag
            ||ManualLinkedSettlementPolicy::cents($gross)-ManualLinkedSettlementPolicy::cents($discount)
                !==ManualLinkedSettlementPolicy::cents($net))
            throw SifException::conflict('UC004 original course and price do not reconcile');
        $concept='Curs '.$name;
        $detail="Operació exempta d'IVA segons l'article 20.Uno.9 de la Llei 37/1992.";
        $tax=['iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','exemption_reason'=>'E1'];
        $input=[
            'idempotency_key'=>'INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:'.$id.':'.$idpag,
            'series'=>'A','type'=>'F1','source_channel'=>'INTRANET','created_by'=>$actor,
            'year'=>(int)(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y'),
            'billing'=>$billing,'totals'=>['import_base'=>$gross,'discount'=>$discount,
                'taxable_base'=>$net,'total'=>$net]+$tax,
            'lines'=>[['concept'=>$concept,'detail'=>$detail,'quantity'=>'1.00',
                'unit_price'=>$gross,'base'=>$gross,'import_base'=>$gross,'discount_amount'=>$discount,
                'taxable_base'=>$net,'total'=>$net,'source_type'=>'INSCRIPCIO','source_id'=>$id]+$tax],
            'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>$id,'idpag'=>$idpag,
                'relation_type'=>'ORIGIN','visible_alumne'=>1]],
            'uc004_context'=>[
                'workspace_schema'=>'UC004_MANUAL_CURS_V1',
                'billing_entity_id'=>$choice['billing_entity_id']??null,
                'billing_mode'=>$choice['billing_mode'],
                'billing_country_source'=>'OPERATOR_DECLARED','billing_province_source'=>'OPERATOR_DECLARED',
                'inscription_ids'=>[$id],'course_code'=>(string)$i['CURS'],'course_year'=>(int)$i['ANY'],
                'course_month'=>(string)$i['MES'],'course_title'=>$name,
                'legacy_concept1'=>$concept,'legacy_concept2'=>null,
                'pricing_source'=>$price['source'],'commercial_source_sha256'=>$contract['source_sha256'],
            ],
        ];
        return (new InvoiceDiscountLineSplitter())->split($input,$price['components']?:null);
    }

    private function prepare(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing):array
    {
        ManualLinkedCollectionCommand::authorize($sif,$config,$actor,false);
        $actor=(new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor);
        if($intra->query('SELECT DATABASE()')->fetchColumn()!=='intra_dev')
            throw SifException::unavailable('UC004 requires DEV recipient source');
        $reader=new ManualLinkedSettlementReader();
        $obs=$reader->read($web,$sif,$anchor,['mode'=>'NONE']);
        $scope=self::scope($obs);
        $contract=Uc023ManualCommercialSnapshotProducer::observeUnpaidContract($sif,$web,$scope);
        $choice=ManualWorkspaceUc023Command::billingRequest($billing);
        $recipient=Uc023FiscalApprovalProposal::resolveBilling($intra,$contract['context']['inscription'],$choice);
        $input=self::buildInput($scope,$contract,$recipient,$choice,$actor['actor_id']);
        $payload=(new InvoiceBeforePaymentPayloadBuilder())->build($input);
        $fingerprint=(new PayloadIdempotencyValidator())->calculateHash($payload);
        $prepared=['input'=>$input,'payload'=>$payload,'fingerprint'=>$fingerprint];
        $confirmation=InvoiceBeforePaymentFiscalConfirmation::fromPreview($prepared,$fingerprint,$actor['actor_id'],
            ['actor_role'=>$actor['invoice_before_payment_write_role'],'request_id'=>$actor['request_id']??null]);
        // Validate the same complete payload the canonical issuer will consume.
        (new InvoicePayloadValidator())->validate($payload);
        if($reader->read($web,$sif,$anchor,['mode'=>'NONE'])!==$obs
            ||Uc023ManualCommercialSnapshotProducer::observeUnpaidContract($sif,$web,$scope)['source_sha256']!==$contract['source_sha256'])
            throw SifException::conflict('UC004 original purchase changed during preview');
        return [$scope,$prepared,$confirmation];
    }

    public function preview(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing):array
    {
        [$scope,$prepared]=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$billing);
        $p=$prepared['payload'];
        return ['ok'=>true,'status'=>'UC004_FISCAL_PREVIEW','simulation'=>true,'creates_invoice'=>false,
            'creates_payment'=>false,'execution_available'=>false,'scope'=>$scope,'billing'=>$p['billing'],
            'product'=>['concept'=>$p['lines'][0]['concept']], 'lines'=>$p['lines'],
            'total'=>$p['totals']['total'],'fingerprint'=>$prepared['fingerprint']];
    }

    /** Future terminal consumer. Keep unavailable at source until recovery,
     * HTTP authorization and MySQL regression are accepted together.
     * All actual invoice, sequence, coverage and PDF writes belong to UC004. */
    public function confirm(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $billing,
        string $expectedFingerprint,bool $confirmed,InvoiceBeforePaymentService $issuer):array
    {
        if(!self::TERMINAL_RELEASED||getenv('SIF_MANUAL_UC004_WORKSPACE_WRITE_ENABLED')!=='1')
            throw SifException::unavailable('UC004 workspace terminal disabled');
        if(!$confirmed)throw SifException::validation('UC069 explicit fiscal acceptance required');
        [$scope,$prepared,$confirmation]=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$billing);
        if(!hash_equals($prepared['fingerprint'],$expectedFingerprint))
            throw SifException::conflict('UC004 preview changed');
        $input=$prepared['input'];
        $input['actor_type']='HUMAN';$input['actor_role']=$confirmation['actor_role'];$input['request_id']=$confirmation['request_id'];
        $result=$issuer->issueBeforePayment($input,static function(PDO $db,array $invoice) use($sif,$web,$intra,$scope,$billing,$prepared,$confirmation):void {
            if($db!==$sif||!$db->inTransaction())throw SifException::conflict('UC004 requires owned SIF transaction');
            $contract=Uc023ManualCommercialSnapshotProducer::observeUnpaidContract($db,$web,$scope);
            $fresh=Uc023FiscalApprovalProposal::resolveBilling($intra,$contract['context']['inscription'],
                ManualWorkspaceUc023Command::billingRequest($billing));
            if($contract['source_sha256']!==$prepared['input']['uc004_context']['commercial_source_sha256']
                ||$fresh!==$prepared['input']['billing'])
                throw SifException::conflict('UC004 purchase or receiver changed before commit');
            (new InvoiceBeforePaymentFiscalConfirmationRepository())->record($db,$confirmation,$invoice);
        });
        return $result+['payment_registered'=>false];
    }
}
