<?php
declare(strict_types=1);
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\{UuidGenerator,PaymentStatusCalculator};
use Prisma\Sif\Service\{HistoricalInvoicePayloadBuilder,HistoricalInvoiceMigrationPreflight,IncrementalHistoricalImport,PaymentPayloadValidator,PaymentService};
use Prisma\Sif\Repository\{HistoricalInvoiceMigrationRepository,PaymentRepository,EnrollmentFundMovementRepository,CreditBalanceRepository,OperationalEventRepository,SifAuditEventRepository};

function verifyHistoricalRelationReferences(PDO $d,array $payload,string $uuid):void{
    foreach($payload['relations'] as $rel)if(isset($rel['line_order'])||isset($rel['ds_order'])){
        $r=single($d,'SELECT r.ID_FACTURA_LINIA,r.DS_ORDER,l.ORDRE FROM fact_rels r
             LEFT JOIN factura_linia l ON l.ID=r.ID_FACTURA_LINIA AND l.UUID_FACTURA=r.UUID_FACTURA
             WHERE r.UUID_FACTURA=? AND r.SOURCE_TYPE=? AND r.SOURCE_ID=? AND r.RELATION_TYPE=?',
             [$uuid,$rel['source_type'],$rel['source_id'],$rel['relation_type']]);
        guard(($r['DS_ORDER']??null)===($rel['ds_order']??null)
            &&(($rel['line_order']??null)===null?$r['ID_FACTURA_LINIA']===null:(int)$r['ORDRE']===$rel['line_order']),
            'HISTORICAL_RELATION_REFERENCE_POST');
    }
}
/** Verify the fields preserved by the third record-only plan on commit
 * and on replay. The linked invoice is always resolved in the target. */
function verifyHistoricalExtraMetadata(PDO $d,array $job,array $f):void{
    if(array_key_exists('operation_description',$job['payload']))
        guard($f['DESCRIPCIO_OPERACIO']===$job['payload']['operation_description'],'HISTORICAL_DESCRIPTION_POST');
    if(isset($job['member_policy'])){
        require_once dirname(__DIR__,2).'/lots/document-plan.php';
        guard($job['member_policy']===MigrationDocumentPlan::HISTORICAL_MEMBER_POLICY&&isset($job['record_evidence']),'HISTORICAL_MEMBER_POST');
        $rels=rows($d,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,FACTURA_RELACIONADA,IDPAG,VISIBLE_ALUMNE,DS_ORDER,ID_FACTURA_LINIA FROM fact_rels WHERE UUID_FACTURA=?',[$f['UUID_FACTURA']]);
        guard(count($rels)===count($job['payload']['relations']),'HISTORICAL_MEMBER_POST');
        foreach($job['payload']['relations'] as $r){
            $found=array_values(array_filter($rels,fn($x)=>$x['SOURCE_TYPE']===$r['source_type']&&(int)$x['SOURCE_ID']===$r['source_id']&&$x['RELATION_TYPE']===$r['relation_type']));
            guard(count($found)===1&&matches($found[0],['FACTURA_RELACIONADA'=>$r['factura_relacionada']??null,
                'IDPAG'=>$r['idpag']??null,'VISIBLE_ALUMNE'=>$r['visible_alumne'],'DS_ORDER'=>$r['ds_order']??null])
                &&(isset($r['line_order'])||$found[0]['ID_FACTURA_LINIA']===null),'HISTORICAL_MEMBER_POST');
        }
    }
    $expected=array_values(array_filter($job['rectifies']??[],fn($x)=>array_key_exists('parent_source_digest',$x)));
    if(!$expected)return;
    $all=rows($d,'SELECT UUID_FACTURA_RECTIFICADA,MOTIU,MODE_RECTIFICACIO,DETAILS FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=?',[$f['UUID_FACTURA']]);
    guard(count($all)===count($expected),'HISTORICAL_RECTIFICATION_POST');
    foreach($expected as $x){
        if(isset($x['details_policy'])){
            require_once dirname(__DIR__,2).'/lots/document-plan.php';
            guard(MigrationDocumentPlan::historicalRectification($x)&&$x['rectifier_invoice']===$job['payload']['legacy_id'],'HISTORICAL_RECTIFICATION_POST');
        }
        $p=doc($d,$x['invoice']);$matches=array_values(array_filter($all,fn($r)=>$r['UUID_FACTURA_RECTIFICADA']===$p['UUID_FACTURA']));
        guard(count($matches)===1&&matches($matches[0],['MOTIU'=>$x['reason'],'MODE_RECTIFICACIO'=>$x['mode'],'DETAILS'=>$x['details']])
            &&$p['NUM_VISIBLE']===$x['parent_number']&&cents($p['TOTAL'])===cents($x['parent_total']),'HISTORICAL_RECTIFICATION_POST');
    }
}
function invoiceJob(PDO $d,array $job,bool $write,string $vault):void{
    $p=$job['payload'];$s=$job['source'];
    require_once dirname(__DIR__,2).'/lots/document-plan.php';
    MigrationPendingIssue::guardNoPendingInvoice($d,$p['legacy_id']);
    $alias=$p['legacy_alias']??null;
    if($alias!==null)guard(isset($job['record_evidence'])&&Prisma\Sif\Service\HistoricalLegacyAliasPolicy::sourceMatches($s,$alias)
        &&Prisma\Sif\Service\HistoricalLegacyAliasPolicy::payloadMatches($p),'D17_ALIAS_SCOPE');
    guard((int)$s['id']===$p['legacy_id']&&($alias!==null||$s['num']===$p['num_visible'])&&cents($s['import'])===cents($p['totals']['total'])
      &&$s['cif']===$p['billing']['nif']&&$s['data']===$p['issue_date']&&(int)$s['E_FACT']===$p['legacy_e_fact'],'DOCUMENT_DRIFT');
    if(isset($p['document'])){
        $doc=$p['document'];$root=realpath($vault);$path=realpath($vault.'/'.$doc['path']);
        guard($root&&$path&&str_starts_with($path,$root.'/')&&is_file($path)&&filesize($path)>0
            &&($doc['status']??'ARCHIVED')==='ARCHIVED'&&hash_equals($doc['hash'],hash_file('sha256',$path)),'ARCHIVE');
    }
    $builder=new HistoricalInvoicePayloadBuilder();
    $ready=$alias!==null?$builder->buildApprovedLegacyAlias($p):$builder->build($p);
    (new HistoricalInvoiceMigrationPreflight())->assertSafe($d,$ready);
    guard(!rows($d,'SELECT UUID_FACTURA FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE=? AND SOURCE_ID=? FOR UPDATE',['HISTORIC_WEB_FACTURES',$p['legacy_id']]),'PRIOR_COVERAGE');
    guard(!rows($d,"SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? FOR UPDATE",[$p['legacy_id']]),'PRIOR_LINK');
    $links=[];
    foreach($job['rectifies'] as $x){
        $a=doc($d,$x['invoice']);
        $extended=array_key_exists('parent_source_digest',$x)||array_key_exists('details',$x);
        guard($a['BILLING_NIF_CIF']===$p['billing']['nif']&&$a['EMISSOR_NIF']===$p['issuer']['nif'],'RECTIFICATION');
        if($extended){
            require_once dirname(__DIR__,2).'/lots/document-plan.php';
            guard(isset($job['record_evidence'])&&MigrationDocumentPlan::historicalRectification($x)
                &&(!isset($x['details_policy'])||$x['rectifier_invoice']===$p['legacy_id'])
                &&$a['NUM_VISIBLE']===$x['parent_number']&&cents($a['TOTAL'])===cents($x['parent_total']),'HISTORICAL_RECTIFICATION_PARENT');
        }else guard(in_array($x['mode'],['I','S'],true)&&trim($x['reason'])!=='','RECTIFICATION');
        $links[]=['UUID_FACTURA_RECTIFICADA'=>$a['UUID_FACTURA'],'MOTIU'=>$x['reason'],'MODE_RECTIFICACIO'=>$x['mode']]
            +($extended?['DETAILS'=>$x['details']]:[]);
    }
    guard((bool)$links===str_starts_with($p['type'],'R'),'RECTIFICATION_REQUIRED');
    if(!$write)return;
    $service=new IncrementalHistoricalImport(new TransactionRunner($d),$builder,new HistoricalInvoiceMigrationRepository(new UuidGenerator()));
    $r=$service->inTransaction($d,$p,$alias!==null);
    guard($r['ok']&&!$r['idempotency_reused'],'INVOICE_REUSE');
    foreach($links as $link)insertRow($d,'factura_rectificacio',$link+['UUID_FACTURA_RECTIFICATIVA'=>$r['uuid_factura']]);
    $f=doc($d,$p['legacy_id']);
    guard($f['UUID_FACTURA']===$r['uuid_factura']&&cents($f['TOTAL'])===cents($s['import'])&&$f['NUM_VISIBLE']===$p['num_visible'],'INVOICE_POST');
    $lines=rows($d,'SELECT TOTAL,ORDRE FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE',[$f['UUID_FACTURA']]);
    guard(count($lines)===count($p['lines']),'LINES');
    foreach($lines as $k=>$l)guard(cents($l['TOTAL'])===cents($p['lines'][$k]['total']),'LINE_AMOUNT');
    verifyHistoricalRelationReferences($d,$p,$f['UUID_FACTURA']);
    verifyHistoricalExtraMetadata($d,$job,$f);
    if(isset($p['document']))single($d,"SELECT ID FROM factura_documents WHERE UUID_FACTURA=? AND HASH_FITXER=? AND ESTAT='ARCHIVED'",[$f['UUID_FACTURA'],$p['document']['hash']]);
}
function evidence(PDO $d,array $e):void{
    guard($e['approved']===true&&preg_match('/^[a-f0-9]{64}$/D',$e['proof']),'EVIDENCE');
    $n=single($d,'SELECT count(*) n FROM prisma_migration_v3 WHERE evidence=? FOR UPDATE',[$e['proof']]);
    guard((int)$n['n']===0,'EVIDENCE_REUSED');
}
function provenance(PDO $d,array $e):void{
    $sum=0;
    foreach($e['funds'] as $lot=>$value){
        $f=single($d,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]);
        guard(in_array($f['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','INTERNAL_TRANSFER'],true)
         &&(int)$f['ID_INSC_DESTI']===(int)$e['origin']&&$f['CURRENCY']==='EUR'&&$value>0,'FUND_SOURCE');
        guard(!rows($d,'SELECT UUID_MOVEMENT FROM shared_receipt_fund_ownership WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]),'SPECIALIST_OWNERSHIP');
        guard(!rows($d,'SELECT UUID_MOVEMENT FROM uc090_family_payer_lot_reservation WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]),'SPECIALIST_RESERVATION');
        $used=single($d,'SELECT COALESCE(SUM(IMPORT),0) used_amount FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=?',[$lot]);
        guard(cents($f['IMPORT'])-cents($used['used_amount'])>=$value,'FUND_EXHAUSTED');
        $sum+=$value;
    }
    guard($sum===cents($e['amount']),'FUND_TOTAL');
}
function audit(PDO $d,array $e,string $corr,string $resource,?string $payment):void{
    $event=['source_channel'=>'MIGRACIO','actor_type'=>'PROCESS','correlation_id'=>$corr,'reason_code'=>'HISTORICAL_EVIDENCE'];
    $snap=['evidence'=>$e['proof'],'kind'=>$e['kind'],'amount'=>$e['amount']];
    if(isset($e['legacy_policy']))$snap+=['policy'=>$e['legacy_policy'],'basis'=>$e['legacy_basis'],'bank_verified'=>false];
    (new OperationalEventRepository(new UuidGenerator()))->append($d,$event+[
        'operation_type'=>'HISTORICAL_'.$e['kind'],'source_type'=>'INSCRIPCIO','source_id'=>(string)($e['origin']??$e['parts'][0]['student']),
        'uuid_payment'=>$payment,'fiscal_impact'=>'NONE','economic_impact'=>'HISTORICAL_BOOK_ENTRY','status'=>'COMPLETED','after_snapshot'=>$snap,
        'occurred_at'=>(new DateTimeImmutable())->format('Y-m-d H:i:s.u')]);
    (new SifAuditEventRepository(new UuidGenerator()))->append($d,$event+[
        'request_id'=>$corr,'action'=>'HISTORICAL_'.$e['kind'],'result'=>'COMPLETED','resource_type'=>$payment?'PAYMENT_TRANSACTION':'FUND_MOVEMENT',
        'resource_id'=>$resource,'source_environment'=>match(getenv('SIF_ENV')){'production'=>'production','development'=>'development',default=>throw new DomainException('ENVIRONMENT')},'changeset'=>$snap]);
}
function economic(PDO $d,array $job,bool $write):void{
    $e=$job['event'];$k=$e['kind'];$ref=$e['ref'];$key='MIG3|'.$k.'|'.$ref;
    $corr='MIG3-'.substr(hash('sha256',$key),0,40);
    $amount=euros(cents($e['amount']));$docs=[];$students=[];
    foreach($job['students'] as $x)$students[$x['ID']]=$x;
    foreach($job['sources'] as $x){
        $f=doc($d,$x['id']);guard(cents($x['import'])===cents($f['TOTAL'])&&(int)$f['family']===(int)$x['factura_relacionada'],'DOC_DRIFT');$docs[$x['id']]=$f;
    }
    if($k!=='CHARGE')provenance($d,$e);
    $payment=null;$uid=new UuidGenerator();$fund=new EnrollmentFundMovementRepository($uid);
    if(in_array($k,['REFUND','CREDIT'],true)){
        $orig=$docs[$e['original']];$rect=$docs[$e['rectifier']];
        guard($rect['TIPUS_SERIE']==='R'&&$orig['BILLING_NIF_CIF']===$rect['BILLING_NIF_CIF']&&
            (int)$students[$e['origin']]['FACTURA_RELACIONADA']===(int)$orig['family']&&
            cents($rect['TOTAL'])<0&&-cents($rect['TOTAL'])>=cents($amount),'RECTIFIER');
        single($d,'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$rect['UUID_FACTURA'],$orig['UUID_FACTURA']]);
        guard(!rows($d,'SELECT ID FROM credit_balance WHERE UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$rect['UUID_FACTURA']])
            &&!rows($d,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$rect['UUID_FACTURA']]),'PRIOR_SETTLEMENT');
    }
    if($k==='CHARGE'||$k==='REFUND'){
        guard($e['settled']===true&&(in_array($e['method'],['TRANSFERENCIA','REDSYS'],true)||($e['method']==='MANUAL'&&($e['legacy_policy']??null)==='DEV_FIRST_INVOICE_SIGN_V1'&&$ref==='LEGACY-INVOICE-'.($e['legacy_invoice']??0)))&&!in_array((int)$e['idpag'],[19680,23968,101224,183833],true),'NOT_SETTLED');
        if($e['method']==='REDSYS'){
            guard(!rows($d,'SELECT UUID_INTENT FROM redsys_payment_intent WHERE DS_ORDER=? FOR UPDATE',[$ref]),'PRIOR_TPV_INTENT');
            guard(!rows($d,'SELECT UUID_PAYMENT FROM course_payment_fiscal_link WHERE DS_ORDER=? FOR UPDATE',[$ref]),'PRIOR_TPV_LINK');
        }
        guard(!rows($d,'SELECT ID FROM payment_transaction WHERE DS_ORDER=? OR PROVIDER_REF=? OR REFERENCIA_BANCARIA=? OR IDEMPOTENCY_KEY=? FOR UPDATE',[$ref,$ref,$ref,$key]),'RECEIPT_EXISTS');
        guard(!rows($d,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?,?,?) FOR UPDATE',['DS_ORDER|'.$ref,'PROVIDER_REF|'.$ref,'BANK_REF|'.$ref,'BANK_REFERENCE|'.$ref]),'PRIOR_CLAIM');
        if(($e['legacy_policy']??null)==='DEV_FIRST_INVOICE_SIGN_V1'){
            $source=$docs[$e['legacy_invoice']];$u=$source['UUID_FACTURA'];
            guard(!rows($d,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$u]),'LEGACY_ALREADY_SETTLED');
            guard(!rows($d,'SELECT ID FROM enrollment_fund_movement WHERE UUID_FACTURA=? FOR UPDATE',[$u]),'LEGACY_EXISTING_FUND');
        }
        $alloc=[];$lots=[];$totals=[];$recipients=[];
        foreach($e['parts'] as $a){
            $f=$docs[$a['invoice']];$u=$f['UUID_FACTURA'];$student=$students[$a['student']];
            guard((int)$student['IDPAG']===(int)$e['idpag']&&cents($a['amount'])>0,'PART_OWNER');
            if($k==='CHARGE')guard($f['TIPUS_SERIE']==='A'&&$f['family']>0&&(int)$student['FACTURA_RELACIONADA']===(int)$f['family'],'INVOICE_FAMILY');
            else guard($u===$rect['UUID_FACTURA']&&$e['beneficiary']===$orig['BILLING_NIF_CIF']&&count($e['parts'])===1&&(int)$a['student']===(int)$e['origin'],'BENEFICIARY');
            $line=single($d,'SELECT ID,TOTAL,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? AND ORDRE=? FOR UPDATE',[$u,$a['line']]);
            guard($line['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&(int)$line['SOURCE_ID']===(int)$a['invoice'],'LINE_SOURCE');
            $recipients[$f['BILLING_NIF_CIF']]=true;
            $alloc[$u]=($alloc[$u]??0)+cents($a['amount']);
            $totals[$line['ID']]=($totals[$line['ID']]??0)+cents($a['amount']);
            guard($totals[$line['ID']]<=abs(cents($line['TOTAL'])),'LINE_CAP');
            $lots[]=[$a,$u,$line['ID']];
        }
        guard(count($recipients)===1&&array_sum($alloc)===cents($amount),'SPLIT_REQUIRED');
        $payload=['idempotency_key'=>$key,'movement_type'=>$k,'method'=>$e['method'],'amount'=>$amount,'source_channel'=>'MIGRATION',
          'movement_date'=>$e['date'],'idpag'=>(int)$e['idpag'],'notes'=>'Historical evidence '.$e['proof'],'allocations'=>[]];
        if(isset($e['legacy_policy']))$payload['notes']='Historical accounting reconstruction (not bank verified) '.$e['legacy_basis'].' '.$e['proof'];
        if($e['method']!=='MANUAL')$payload[$e['method']==='REDSYS'?'ds_order':'reference']=$ref;
        foreach($alloc as $u=>$n){
            $prior=rows($d,'SELECT p.ESTAT,p.TIPUS_MOVIMENT,a.IMPORT_ASSIGNAT,p.DATA_MOVIMENT,p.IDPAG FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE',[$u]);
            $used=0;
            foreach($prior as $v){
                guard($v['ESTAT']==='CONFIRMED'&&$v['TIPUS_MOVIMENT']==='CHARGE'&&
                 !($v['DATA_MOVIMENT']===$e['date']&&cents($v['IMPORT_ASSIGNAT'])===$n),'PRIOR_PAYMENT');
                $used+=cents($v['IMPORT_ASSIGNAT']);
            }
            $f=single($d,'SELECT TOTAL FROM factura WHERE UUID_FACTURA=?',[$u]);
            guard($used+$n<=abs(cents($f['TOTAL'])),'INVOICE_CAP');
            $payload['allocations'][]=['uuid_factura'=>$u,'amount'=>euros($n),'allocation_type'=>$k==='CHARGE'?'INVOICE_PAYMENT':'REFUND'];
        }
        $validator=new PaymentPayloadValidator();$validator->validate($payload);
        if(!$write)return;
        $payments=new PaymentService(new TransactionRunner($d),$validator,new PaymentRepository($uid,new PaymentStatusCalculator()));
        $r=$payments->registerPaymentInTransaction($d,$payload);
        guard($r['ok']&&!$r['idempotency_reused'],'RECEIPT_REUSED');$payment=$r['uuid_payment'];
        $stored=single($d,"SELECT IMPORT FROM payment_transaction WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT=?",[$payment,$k]);
        guard(cents($stored['IMPORT'])===cents($amount),'PAYMENT_POST');
        $posted=rows($d,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=?',[$payment]);
        guard(count($posted)===count($alloc),'ALLOCATION_COUNT');
        foreach($posted as $a){guard(($alloc[$a['UUID_FACTURA']]??null)===cents($a['IMPORT_ASSIGNAT']),'ALLOCATION_POST');unset($alloc[$a['UUID_FACTURA']]);}
        if($k==='CHARGE'){
            foreach($lots as $idx=>[$a,$u,$line]){
                $r=$fund->insertOrReuseExternalAllocation($d,['idempotency_key'=>$key.'|ROOT|'.$idx,'order'=>$idx+1,
                  'uuid_payment'=>$payment,'uuid_factura'=>$u,'invoice_line_id'=>$line,'id_insc'=>(int)$a['student'],
                  'amount'=>$a['amount'],'currency'=>'EUR','correlation_id'=>$corr]);
                guard(!$r['idempotency_reused'],'ROOT_REUSE');
            }
            $sum=single($d,"SELECT SUM(IMPORT) a FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION'",[$payment]);
            guard(cents($sum['a'])===cents($amount),'ROOT_TOTAL');audit($d,$e,$corr,$payment,$payment);return;
        }
    }
    $m=['idempotency_key'=>$key.'|FUND','order'=>1,'amount'=>$amount,'id_insc_origin'=>(int)$e['origin'],'correlation_id'=>$corr,'currency'=>'EUR'];
    if($k==='TRANSFER'){
        $m['id_insc_destination']=(int)$e['target'];
        guard($students[$e['origin']]['DNI']!==''&&$students[$e['origin']]['DNI']===$students[$e['target']]['DNI'],'TRANSFER_OWNER');
        guard(!rows($d,"SELECT ID FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? AND ID_INSC_DESTI=? AND MOVEMENT_TYPE='INTERNAL_TRANSFER' FOR UPDATE",[$e['origin'],$e['target']]),'PRIOR_TRANSFER');
    }
    if($k==='CREDIT')guard($e['holder']['holder_nif_cif']===$orig['BILLING_NIF_CIF']&&trim($e['holder']['holder_name'])!=='','HOLDER');
    if($k==='EXIT')guard(!rows($d,"SELECT ID FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='NON_RETURN_EXIT' AND ID_INSC_ORIGEN=? AND IMPORT=? FOR UPDATE",[$e['origin'],$amount]),'PRIOR_EXIT');
    if(!$write)return;
    if($k==='CREDIT'){
        $holder=array_intersect_key($e['holder'],array_flip(['holder_name','holder_type','holder_nif_cif','holder_id']));
        $c=(new CreditBalanceRepository($uid))->createCredit($d,$holder+['amount'=>$amount,'idempotency_key'=>$key,'idempotency_payload_hash'=>$job['id'],
          'source_type'=>'INSCRIPCIO','source_id'=>$e['origin'],'uuid_factura_origen'=>$orig['UUID_FACTURA'],'uuid_factura_rectificativa'=>$rect['UUID_FACTURA']]);
        $m['uuid_credit']=$c['uuid_credit'];$m['uuid_factura']=$orig['UUID_FACTURA'];
    }
    $r=match($k){
        'TRANSFER'=>$fund->insertOrReuseInternalTransfer($d,$m,$e['funds']),
        'CREDIT'=>$fund->insertOrReuseCreditCreate($d,$m,$e['funds']),
        'EXIT'=>$fund->insertOrReuseNonReturnExit($d,$m),
        'REFUND'=>$fund->insertOrReuseRefundExit($d,$m+['uuid_payment'=>$payment,'uuid_factura'=>$rect['UUID_FACTURA']]),
        default=>throw new DomainException('KIND')
    };
    guard(!$r['idempotency_reused'],'FUND_REUSE');$u=$r['uuid_movement'];$actual=[];
    foreach(rows($d,'SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=?',[$u]) as $a){
        $source=$a['UUID_SOURCE_MOVEMENT'];$actual[$source]=($actual[$source]??0)+cents($a['IMPORT']);
    }
    ksort($actual);ksort($e['funds']);guard($actual===$e['funds'],'PROVENANCE_MISMATCH');
    audit($d,$e,$corr,$payment??$u,$payment);
}
