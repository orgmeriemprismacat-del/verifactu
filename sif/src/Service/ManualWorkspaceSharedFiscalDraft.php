<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\ManualInvoiceOriginalPricingReader;
use Prisma\Sif\Repository\ManualLinkedSettlementReader;

/** Reconciled shared purchase and new fiscal fractions. Fiscal gross lines and the exact
 * original economic shares are different representations of the same net.
 * No owner may use the gross fiscal lines to infer payment attribution. */
final class ManualWorkspaceSharedFiscalDraft
{
    public static function scope(array $observation):array
    {
        $s=$observation['scope']??[];$p=$observation['plan']??[];
        if(($observation['coverage_state']??null)!=='RECONCILED_OBSERVATION'
            ||!in_array($s['kind']??null,['PACK','GRUP'],true)
            ||count($s['member_ids']??[])<2||($p['receipt']??null)!==null
            ||!is_array($p['invoice_allocations']??null)||!is_string($p['new_invoice_amount']??null))
            throw SifException::conflict('Shared fiscal coverage not reconciled');
        $net=ManualLinkedSettlementPolicy::cents($s['net']);$paid=ManualLinkedSettlementPolicy::cents($s['paid']);
        $new=ManualLinkedSettlementPolicy::cents($p['new_invoice_amount']);
        if($new<=0||$paid>$net||$new>$net-$paid)
            throw SifException::conflict('Shared fiscal remainder out of bounds');
        if(($p['mode']??null)==='NONE'){
            if($paid!==0||$p['action']!=='PREINVOICE_CANDIDATE'||$new!==$net||$p['invoice_allocations']!==[])
                throw SifException::conflict('Shared preinvoice requires untouched coverage');
        }else{
            if(($p['mode']??null)!=='TRANSFER'||($p['owner']??null)!=='SHARED_RECEIPT'
                ||!in_array($p['action'],['ISSUE_INVOICE_FOR_UNBILLED_RECEIPT','ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER'],true))
                throw SifException::conflict('Shared new fiscal coverage requires a bank receipt');
            $old=0;$seen=[];
            foreach($p['invoice_allocations'] as $a){
                $f=$a['uuid_factura']??null;$n=ManualLinkedSettlementPolicy::cents($a['amount']??null);
                if(!is_string($f)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$f)||isset($seen[$f])||$n<=0)
                    throw SifException::conflict('Invalid prior shared allocation');
                $seen[$f]=true;$old+=$n;
            }
            if($old+$new!==ManualLinkedSettlementPolicy::cents($p['collection_amount']??null)||$old+$new>$net-$paid
                ||($old===0)!==($p['action']==='ISSUE_INVOICE_FOR_UNBILLED_RECEIPT'))
                throw SifException::conflict('Shared receipt partition differs');
        }
        return $s;
    }

    /** Use only a reconciled original quote and independently read canonical
     * source lines. Keep per-member net in the fingerprint, never in a
     * second invoice line or browser-supplied allocation. */
    public static function compose(array $scope,array $pricing,array $canonical,array $titles):array
    {
        if(($pricing['state']??null)!=='VERIFIED_ORIGINAL_PRICE'||($pricing['kind']??null)!==$scope['kind']
            ||($pricing['idpag']??null)!==$scope['idpag']||($canonical['source_type']??null)!==$scope['kind'])
            throw SifException::conflict('Shared frozen price identity differs');
        $rows=[];foreach($pricing['members']??[] as $r){
            $id=$r['enrollment_id']??null;
            if(!is_int($id)||isset($rows[$id]))throw SifException::conflict('Shared original member repeated');
            $rows[$id]=$r;
        }
        $ids=array_keys($rows);sort($ids,SORT_NUMERIC);
        if($ids!==$scope['member_ids']||count($canonical['lines']??[])!==count($ids))
            throw SifException::conflict('Shared frozen members differ');
        $g=$d=$n=0;$seen=[];$products=[];$shares=[];
        $tax=['iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','exemption_reason'=>'E1'];
        foreach($canonical['lines'] as $line){
            $id=(int)($line['source_id']??0);$r=$rows[$id]??null;$title=$titles[$id]??null;
            if(!$r||isset($seen[$id])||($line['source_type']??null)!=='INSCRIPCIO'
                ||!is_string($title)||trim($title)===''||strlen($title)>155||preg_match('/[\x00-\x1f\x7f]/',$title)
                ||($line['iva_regim']??null)!=='EXEMPT'||($line['exemption_reason']??null)!=='E1')
                throw SifException::conflict('Shared fiscal source line differs');
            $gross=ManualLinkedSettlementPolicy::cents($r['original_price']);$discount=ManualLinkedSettlementPolicy::cents($r['discount']);$net=ManualLinkedSettlementPolicy::cents($r['net']);
            if($gross<=0||$net<=0||$gross-$discount!==$net
                ||$gross!==ManualLinkedSettlementPolicy::cents($line['import_base']??null)
                ||$discount!==ManualLinkedSettlementPolicy::cents($line['discount_amount']??null)
                ||$net!==ManualLinkedSettlementPolicy::cents($line['total']??null))
                throw SifException::conflict('Shared original amount changed');
            $seen[$id]=true;$g+=$gross;$d+=$discount;$n+=$net;
            $shares[]=['enrollment_id'=>$id,'net'=>$r['net'],'discount'=>$r['discount']];
            $money=ManualLinkedSettlementPolicy::money($gross);
            $products[]=['concept'=>'Curs '.trim($title),'detail'=>$line['detail']??null,'quantity'=>'1.00',
                'unit_price'=>$money,'base'=>$money,'import_base'=>$money,'discount_amount'=>'0.00',
                'taxable_base'=>$money,'total'=>$money,'source_type'=>'INSCRIPCIO','source_id'=>$id]+$tax;
        }
        if($n!==ManualLinkedSettlementPolicy::cents($scope['net'])||$g-$d!==$n
            ||$g!==ManualLinkedSettlementPolicy::cents($canonical['totals']['import_base']??null)
            ||$d!==ManualLinkedSettlementPolicy::cents($canonical['totals']['discount']??null)
            ||$n!==ManualLinkedSettlementPolicy::cents($canonical['totals']['total']??null))
            throw SifException::conflict('Shared fiscal totals differ');
        if($d>0){
            $amount=ManualLinkedSettlementPolicy::money($d);$label=$scope['kind']==='PACK'?'Descompte del pack':'Descompte del grup';
            $products[]=['concept'=>$label,'detail'=>'Descompte: '.$scope['kind'],'quantity'=>'1.00','unit_price'=>'-'.$amount,
                'base'=>'0.00','import_base'=>'0.00','discount_amount'=>$amount,'discount_origin'=>$scope['kind'],
                'discount_mode'=>'AMOUNT','discount_text'=>$label,'taxable_base'=>'-'.$amount,
                'total'=>'-'.$amount]+$tax;
        }
        return ['lines'=>$products,'shares'=>$shares,'total'=>ManualLinkedSettlementPolicy::money($n)];
    }

    /** Reuse the canonical cumulative-floor discount rule, allocating net
     * by numeric ID_INSC. Preview has no fabricated commercial UUIDs.
     * Terminal repeats with actual locked commercial coverage and binds
     * every materialized product to its immutable commercial UUID. */
    public static function fraction(array $scope,array $full,string $amount,?array $frozen):array
    {
        $byId=array_column($full['shares'],null,'enrollment_id');$ids=array_keys($byId);sort($ids,SORT_NUMERIC);
        if($ids!==$scope['member_ids'])throw SifException::conflict('Incomplete shared fraction family');
        $prior=[];
        if($frozen!==null){
            $f=$frozen['fiscal'];
            if($f['source_type']!==$scope['kind']||$f['contract_total']!==$scope['net']||$f['paid_before']!==$scope['paid'])
                throw SifException::conflict('Locked fiscal scope differs');
            foreach($frozen['lines'] as $l){
                $id=$l['id_insc'];$share=$byId[$id]??null;
                if(!$share||isset($prior[$id])||$share['net']!==$l['net_amount']||$share['discount']!==$l['discount_amount']
                    ||ManualLinkedSettlementPolicy::cents($l['gross_amount'])!==ManualLinkedSettlementPolicy::cents($share['net'])+ManualLinkedSettlementPolicy::cents($share['discount'])
                    ||$l['recipient_key']!==$frozen['recipient_key']||$l['tax_regime']!=='EXEMPT'||$l['exemption_reason']!=='E1')
                    throw SifException::conflict('Immutable shared commercial terms changed');
                $prior[$id]=$l;
            }
            $priorIds=array_keys($prior);sort($priorIds,SORT_NUMERIC);
            if($priorIds!==$ids)throw SifException::conflict('Locked commercial members differ');
        }elseif($scope['paid']!=='0.00')throw SifException::conflict('Prior payment has no canonical fiscal graph');
        $left=ManualLinkedSettlementPolicy::cents($amount);$shares=[];$discount=0;$netTotal=0;
        if($left<=0)throw SifException::conflict('Positive shared fraction required');
        foreach($ids as $id){
            $share=$byId[$id];$net=ManualLinkedSettlementPolicy::cents($share['net']);$d=ManualLinkedSettlementPolicy::cents($share['discount']);
            $before=ManualLinkedSettlementPolicy::cents($prior[$id]['covered_before']??'0.00');
            // Match canonical fiscal repository safe range before multiplying.
            if($net<=0||$net>999999999||$d>999999999||$before>$net)
                throw SifException::conflict('Invalid frozen shared fraction cap');
            $prevDiscount=intdiv($d*$before,$net);
            if($prevDiscount!==ManualLinkedSettlementPolicy::cents($prior[$id]['discount_materialized_before']??'0.00'))
                throw SifException::conflict('Prior shared discount differs');
            $n=min($left,$net-$before);$left-=$n;
            if($n===0)continue;
            $delta=intdiv($d*($before+$n),$net)-$prevDiscount;$discount+=$delta;$netTotal+=$n;
            $shares[$id]=['enrollment_id'=>$id,'net'=>ManualLinkedSettlementPolicy::money($n),'discount'=>ManualLinkedSettlementPolicy::money($delta)];
        }
        if($left!==0)throw SifException::conflict('Shared fraction exceeds uncovered commercial amount');
        $lines=[];$manifest=[];
        foreach($full['lines'] as $line){
            $id=$line['source_id']??null;
            if(!is_int($id)||!isset($shares[$id]))continue;
            $gross=ManualLinkedSettlementPolicy::money(ManualLinkedSettlementPolicy::cents($shares[$id]['net'])+ManualLinkedSettlementPolicy::cents($shares[$id]['discount']));
            foreach(['unit_price','base','import_base','taxable_base','total'] as $field)$line[$field]=$gross;
            if($frozen!==null){
                $uuid=$prior[$id]['uuid_line'];
                $manifest[]=['uuid_operation_line'=>$uuid,'id_insc'=>$id,'net_amount'=>$shares[$id]['net'],'fiscal_line_index'=>count($lines)];
            }
            $lines[]=$line;
        }
        if(count($lines)!==count($shares))throw SifException::conflict('Missing shared product');
        if($discount>0){
            $line=end($full['lines']);
            if(isset($line['source_id']))throw SifException::conflict('Missing original shared discount');
            $d=ManualLinkedSettlementPolicy::money($discount);
            foreach(['unit_price','taxable_base','total'] as $field)$line[$field]='-'.$d;
            $line['discount_amount']=$d;$lines[]=$line;
        }
        $total=ManualLinkedSettlementPolicy::money($netTotal);
        return ['lines'=>$lines,'shares'=>array_values($shares),'total'=>$total,
            'totals'=>['import_base'=>ManualLinkedSettlementPolicy::money($netTotal+$discount),
                'discount'=>ManualLinkedSettlementPolicy::money($discount),'taxable_base'=>$total,'iva_import'=>'0.00','total'=>$total],
            'manifest'=>$manifest];
    }

    private function fiscalCoverage(PDO $db,array $scope,bool $locked):?array
    {
        if(!$locked){
            if($db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY')===false||!$db->beginTransaction())
                throw SifException::unavailable('Shared fiscal read snapshot unavailable');
        }
        try{
            $prefix='IDPAG:'.$scope['idpag'];
            $q=$db->prepare("SELECT UUID_OPERATION FROM commercial_operation WHERE
                (SOURCE_TYPE='GRUP_INVOICE' AND SOURCE_ID=?) OR
                (SOURCE_TYPE='PACK_PAYMENT' AND SOURCE_ID LIKE CONCAT(?, '|PACK:%')) LIMIT 2".($locked?' FOR UPDATE':''));
            $q->execute([$prefix,$prefix]);$ops=$q->fetchAll(PDO::FETCH_COLUMN);
            if($ops===[])return null;
            if(count($ops)!==1)throw SifException::conflict('Shared commercial origin is ambiguous');
            return (new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())
                ->lockForNewInvoice($db,$ops[0],$scope['idpag'],$locked);
        }finally{if(!$locked&&$db->inTransaction())$db->rollBack();}
    }

    public function preview(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $collection,array $billing,?string $payerDocument=null):array
    {
        $preview=$this->prepare($sif,$web,$intra,$config,$actor,$anchor,$collection,$billing)['preview'];
        $collection=ManualLinkedSettlementPolicy::request($collection);
        $bank=$collection['mode']==='TRANSFER';
        if($payerDocument!==null&&(!$bank||strlen($payerDocument)>40))
            throw SifException::validation('Unexpected shared payer document');
        if($payerDocument!==null)SharedDeclaredPayerIdentityPolicy::classify($payerDocument);
        if(ManualWorkspaceSharedFiscalCommand::enabled($config)&&($preview['recipient_compatible']??null)===true
            &&(!$bank||$payerDocument!==null)){
            $id=(new \Prisma\Sif\Domain\UuidGenerator())->generate();
            $preview['command_id']=$id;$preview['execution_available']=true;
            $preview['candidate']=['action'=>'CONFIRM_SHARED_WORKSPACE_FISCAL','command_id'=>$id,'anchor'=>$anchor,
                'collection'=>$collection,'billing'=>$billing,'fingerprint'=>$preview['fingerprint'],'payer_document'=>$payerDocument];
        }
        return $preview;
    }

    /** Internal typed preparation; never expose raw WEB snapshots to the client. */
    public function prepare(PDO $sif,PDO $web,PDO $intra,array $config,array $actor,int $anchor,array $collection,array $billing,?array $lockedIds=null,?array $historical=null,?string $externalFirstAmount=null):array
    {
        ManualLinkedCollectionCommand::authorize($sif,$config,$actor,false);
        (new InternalInvoiceBeforePaymentScopeResolver((array)($config['invoice_before_payment']['write_roles']??[])))->resolve($actor);
        if($web->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('web')||$intra->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('intranet'))
            throw SifException::unavailable('Shared draft requires DEV sources');
        $reader=new ManualLinkedSettlementReader();
        $observe=fn()=>$lockedIds===null?$reader->read($web,$sif,$anchor,$collection,true):$reader->readLockedShared($web,$sif,$anchor,$collection,$lockedIds);
        $obs=$observe();
        if($historical===null)$scope=self::scope($obs);
        else{
            if($obs!==$historical['observation']||($collection['mode']??null)!=='EXISTING'
                ||!in_array($obs['scope']['kind']??null,['PACK','GRUP'],true))
                throw SifException::conflict('Historical shared draft changed');
            $scope=$obs['scope'];
            // This is the fiscal coverage BEFORE the already recorded receipt.
            $scope['paid']=$historical['route']['collection_before'];
        }
        if($externalFirstAmount!==null){
            if($historical!==null||$collection!==['mode'=>'NONE']||$scope['paid']!=='0.00'
                ||($obs['related_invoice_ids']??[])!==[]||ManualLinkedSettlementPolicy::cents($externalFirstAmount)<=0
                ||ManualLinkedSettlementPolicy::cents($externalFirstAmount)>ManualLinkedSettlementPolicy::cents($scope['net']))
                throw SifException::conflict('External first receipt requires untouched shared fiscal coverage');
        }
        $prices=new ManualInvoiceOriginalPricingReader();
        $priceRead=fn()=>$lockedIds===null?$prices->read($web,$sif,$anchor):$prices->readLockedShared($web,$sif,$anchor);
        $pricing=$priceRead();
        $pack=$scope['kind']==='PACK';
        $load=fn()=>$pack?(new LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$scope['idpag']):
            (new LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$scope['idpag']);
        $snapshot=$load();
        $fiscalSnapshot=$snapshot;
        if(!$pack){
            // The historical group loader exposes WEB net amounts, not
            // the accepted UC091 gross/discount rows. Enrich from the exact
            // independently verified accepted quote, never today's tariff.
            $byId=array_column($pricing['members'],null,'enrollment_id');
            foreach($fiscalSnapshot['items'] as &$item){
                $row=$item['inscription'];$id=(int)$row['ID'];$price=$byId[$id]??null;
                if(!$price||ManualLinkedSettlementPolicy::cents($row['A_PAGAR']??null)!==ManualLinkedSettlementPolicy::cents($price['net']))
                    throw SifException::conflict('Accepted group quote differs from WEB');
                $item['inscription']=array_replace($row,['IMPORT_BASE'=>$price['original_price'],
                    'DESC_IMPORT'=>$price['discount'],'TOTAL'=>$price['net']]);
            }
            unset($item);
        }
        $canonical=$pack?(new LegacyPackInvoicePayloadBuilder())->build($fiscalSnapshot):(new LegacyGroupInvoicePayloadBuilder())->build($fiscalSnapshot);
        $titles=[];
        foreach($snapshot['items'] as $item){
            $id=(int)$item['inscription']['ID'];if(isset($titles[$id]))throw SifException::conflict('Shared member repeated');
            $titles[$id]=$item['course']['NOM_CURS']??null;
        }
        $periods=[];foreach($snapshot['items'] as $item)$periods[(int)$item['inscription']['ID']]=$item['course'];
        foreach($canonical['lines'] as &$line){
            $course=$periods[(int)$line['source_id']]??[];
            $line['detail']=ManualWorkspaceInvoiceMail::withCoursePeriod((string)($line['detail']??''),$course['DATAI']??null,$course['DATAF']??null);
        }
        unset($line);
        $full=self::compose($scope,$pricing,$canonical,$titles);
        $frozen=$this->fiscalCoverage($sif,$scope,$lockedIds!==null);
        $expected=$historical===null?($obs['verified_coverage']??[]):$historical['family']['coverage'];
        if($frozen===null&&$expected!==[])throw SifException::conflict('Missing shared fiscal operation');
        if($historical!==null)foreach($historical['retirements'] as $r)
            if($frozen===null||$r['uuid_operation']!==$frozen['fiscal']['uuid_operation'])
                throw SifException::conflict('Retired shared intent belongs to another original commercial graph');

        if($frozen!==null){
            $actual=$frozen['fiscal']['issued_coverage'];foreach($actual as &$r)unset($r['recipient_key']);unset($r);
            
            usort($actual,static fn($a,$b)=>strcmp($a['uuid_factura'],$b['uuid_factura']));
            usort($expected,static fn($a,$b)=>strcmp($a['uuid_factura'],$b['uuid_factura']));
            if($actual!=$expected)throw SifException::conflict('Shared fiscal observation differs from immutable graph');
        }
        $draft=self::fraction($scope,$full,$externalFirstAmount??($historical===null?$obs['plan']['new_invoice_amount']:$historical['new_amount']),$frozen);
        $choice=ManualWorkspaceUc023Command::billingRequest($billing);
        if($choice['billing_mode']==='ORIGINAL'){
            $b=$canonical['billing'];
            // Original group recipient is the responsible party, NOT the
            // first participant. Use the same strict recipient boundary.
            $recipient=Uc023FiscalApprovalProposal::resolveBilling($intra,[],['billing_mode'=>'CUSTOM','billing_custom'=>[
                'name'=>$b['name'],'nif'=>$b['nif'],'address'=>$b['address'],'city'=>$b['city'],'cp'=>$b['cp'],
                'province'=>$choice['billing_province'],'country'=>$b['country']]]);
            if(($mail=Uc023FiscalApprovalProposal::verifiedContact($b['email']??null))!==null)$recipient['email']=$mail;
        }else $recipient=Uc023FiscalApprovalProposal::resolveBilling($intra,[],$choice,true);
        $sourcePayload=$canonical;
        $identity=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($recipient);
        $original=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($sourcePayload['billing']);
        $compatible=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::canSelect($identity,$original,$frozen);

        $canonical['billing']=$recipient;$canonical['lines']=$draft['lines'];
        $canonical['totals']=array_replace($canonical['totals'],$draft['totals']);
        $canonical['source_channel']='INTRANET';$canonical['created_by']=$actor['actor_id'];
        // A preview-only identity deliberately cannot share the original
        // legacy Redsys invoice's idempotency key.
        $canonical['idempotency_key']='INTRANET|SHARED_WORKSPACE_DRAFT|'.$scope['kind'].'|'.$scope['idpag'];
        (new InvoicePayloadValidator())->validate($canonical);
        if($observe()!==$obs||$priceRead()!==$pricing||$load()!==$snapshot||$this->fiscalCoverage($sif,$scope,$lockedIds!==null)!==$frozen)
            throw SifException::conflict('Shared original purchase changed during preview');
        $preview=['ok'=>true,'status'=>'SHARED_WORKSPACE_FISCAL_PREVIEW','scope'=>$historical===null?$scope:$obs['scope'],'simulation'=>true,
            'creates_invoice'=>false,'creates_payment'=>false,'execution_available'=>false,
            'billing'=>$recipient,'lines'=>$draft['lines'],'total'=>$draft['total'],'totals'=>$canonical['totals'],
            'recipient_compatible'=>$compatible,
            'collection_amount'=>$externalFirstAmount??$obs['plan']['collection_amount']??null,'prior_allocations'=>$obs['plan']['invoice_allocations'],
            'fingerprint'=>(new PayloadIdempotencyValidator())->calculateHash([$canonical,$draft['shares'],$obs,$pricing,$snapshot,$frozen,...($externalFirstAmount===null?[]:[$externalFirstAmount])])];
        return ['preview'=>$preview,'payload'=>$canonical,'snapshot'=>$snapshot,'fiscal_snapshot'=>$fiscalSnapshot,
            'source_payload'=>$sourcePayload,'recipient_identity'=>$identity,'original_identity'=>$original,'shares'=>$draft['shares'],'fiscal_scope'=>$scope,'pricing'=>$pricing,'observation'=>$obs,'full_draft'=>$full,'frozen'=>$frozen];
    }
}
