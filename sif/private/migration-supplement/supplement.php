<?php
declare(strict_types=1);
/** Separate policy for the supplied zero-date cohort and documented payment
 * pairs. Never change the sealed exporter, masquerade as an ordinary graph,
 * or infer a person/date/fiscal document. All inputs remain private. */
final class MigrationSupplement
{
    const FORMAT='PRISMA_HELD_SUPPLEMENT_V1';
    const INPUT='PRISMA_HELD_COHORT_EVIDENCE_V1';
    const TABLES=['commercial_operation','commercial_operation_line','commercial_operation_party','enrollment_import_run','enrollment_import_item'];
    static function need(bool $ok,string $why):void{DevHistoricalGraph::need($ok,$why);}
    static function id(mixed $v):bool{return is_int($v)&&$v>0;}
    static function uuid(mixed $v):bool{return is_string($v)&&MigrationEconomic::uuid($v);}
    static function hash(mixed $v):bool{return is_string($v)&&MigrationEconomic::hex($v);}
    static function zero(mixed $v):bool{return in_array($v,['0000-00-00','0000-00-00 00:00:00'],true);}
    static function absent(mixed $v):bool{return in_array($v,[null,'',0,'0'],true);}
    static function input(array $a,string $run):array{
        self::need(($a['format']??null)===self::INPUT&&($a['source_export_run']??null)===$run&&self::hash($a['source_checkpoint_sha256']??null)
            &&($a['scope_complete']??null)===false&&($a['apply_authorized']??null)===false&&($a['database_writes']??null)===0
            &&is_array($a['enrollments']??null)&&array_is_list($a['enrollments'])&&count($a['enrollments'])===4431
            &&is_array($a['payments']??null)&&array_is_list($a['payments'])&&count($a['payments'])===23,'SUPPLEMENT_INPUT');
        $out=[];$seen=[];$members=[];$documents=[];$paymentIds=[];
        foreach($a['payments'] as $x){
            self::need(self::hash($x['held_sha256']??null)&&!isset($seen[$x['held_sha256']])&&self::id($x['payment_id_dev']??null)
                &&!isset($paymentIds[$x['payment_id_dev']])&&self::uuid($x['payment_uuid_dev']??null),'SUPPLEMENT_PAYMENT_INPUT');
            $seen[$x['held_sha256']]=true;$paymentIds[$x['payment_id_dev']]=true;
            if(($x['route']??null)==='PROVENANCE_REQUIRED_NO_ASSIGNMENT')continue; // the four transfers are NOT in this plan
            self::need(($x['route']??null)==='DOCUMENTARY_PAIR_AND_SETTLEMENT_REVIEW'&&($x['payment_kind']??null)==='CHARGE'
                &&($x['method']??null)==='REDSYS'&&($x['channel']??null)==='MIGRATION'&&($x['order_matches_key']??null)===true
                &&self::id($x['legacy_original_id']??null)&&self::id($x['legacy_rectifier_id']??null)&&$x['legacy_original_id']!==$x['legacy_rectifier_id']
                &&($x['key_original_id']??null)===$x['legacy_original_id']&&self::uuid($x['source_invoice_uuid_dev']??null)&&self::uuid($x['source_rectifier_uuid_dev']??null)
                &&self::hash($x['action_evidence_sha256']??null)&&self::hash($x['receipt_sha256']??null)
                &&MigrationEconomic::dbCents($x['amount'])>0&&MigrationEconomic::dbCents($x['rectifier_amount'])<0
                &&abs(MigrationEconomic::dbCents($x['rectifier_amount']))<=MigrationEconomic::dbCents($x['amount']),'SUPPLEMENT_PAIR_INPUT');
            foreach([$x['legacy_original_id'],$x['legacy_rectifier_id']] as $id){self::need(!isset($documents[$id]),'SUPPLEMENT_PAIR_DUPLICATE');$documents[$id]=true;}
            $out[]=['kind'=>'PAIR','row'=>$x];
        }
        self::need(count($out)===19,'SUPPLEMENT_PAIR_COUNT');
        foreach($a['enrollments'] as $x){
            self::need(self::hash($x['held_sha256']??null)&&!isset($seen[$x['held_sha256']])
                &&self::id($x['enrollment_id']??null)&&!isset($members[$x['enrollment_id']])&&self::id($x['idpag']??null)
                &&self::uuid($x['operation_uuid']??null)&&self::uuid($x['import_run_uuid']??null)&&self::id($x['import_item_id']??null)
                &&self::hash($x['root_sha256']??null)&&self::hash($x['source_row_hash']??null)&&$x['source_row_hash']===($x['snapshot_exact_hash']??null)
                &&is_int($x['snapshot_year']??null)&&$x['snapshot_year']>=2007&&$x['snapshot_year']<=2013&&self::zero($x['source_date']??null)
                &&($x['source_import_result']??null)==='HISTORICAL_IMPORTED'&&($x['source_identity_verified']??null)===false
                &&($x['human_review_required']??null)===true&&($x['source_had_no_document_or_payment_or_intent']??null)===true
                &&in_array($x['operation_type']??null,['HISTORICAL_ENROLLMENT','HISTORICAL_ENROLLMENT_GROUP'],true),'SUPPLEMENT_ENROLLMENT_INPUT');
            $seen[$x['held_sha256']]=true;$members[$x['enrollment_id']]=true;$out[]=['kind'=>'ENROLLMENT','row'=>$x];
        }
        return $out;
    }
    static function manifest(array $a,string $run):bool{
        self::need(($a['format']??null)===self::FORMAT&&($a['environment']??null)==='development'&&($a['run']??null)===$run
            &&($a['stable_two_passes']??null)===true&&($a['database_writes']??null)===0&&($a['flags_changed']??null)===0
            &&($a['scope_complete']??null)===false&&($a['apply_authorized']??null)===false&&($a['source_cases']??null)===4450
            &&self::hash($a['evidence_sha256']??null)&&self::hash($a['source_checkpoint_sha256']??null)
            &&is_array($a['components']??null)&&array_is_list($a['components'])&&is_array($a['holds']??null)
            &&count($a['components'])+count($a['holds'])===4450,'SUPPLEMENT_MANIFEST');
        $seen=[];$counts=['ENROLLMENT'=>0,'PAIR'=>0];
        foreach($a['components'] as $x){
            self::need(isset($counts[$x['kind']??''])&&self::hash($x['sha']??null)&&self::hash($x['held_sha256']??null)
                &&!isset($seen[$x['held_sha256']])&&($x['hold']??null)===null,'SUPPLEMENT_MANIFEST_COMPONENT');
            $seen[$x['held_sha256']]=true;$counts[$x['kind']]++;
        }
        foreach($a['holds'] as $h=>$code)self::need(self::hash($h)&&!isset($seen[$h])&&is_string($code)&&preg_match('/^[A-Z0-9_]{2,100}$/D',$code)===1,'SUPPLEMENT_MANIFEST_HOLD');
        self::need($counts['ENROLLMENT']<=4431&&$counts['PAIR']<=19
            &&$counts['ENROLLMENT']===($a['counts']['ENROLLMENT_PREPARED']??0)&&$counts['PAIR']===($a['counts']['PAIR_PREPARED']??0)
            &&($a['counts']['ENROLLMENT_HOLD']??0)===4431-$counts['ENROLLMENT']&&($a['counts']['PAIR_HOLD']??0)===19-$counts['PAIR'],'SUPPLEMENT_MANIFEST_COUNTS');
        return true;
    }
    static function held(array $a,array $x,string $kind,array $schema,array $seed):void{
        $t=$kind==='PAIR'?'payment_transaction':'commercial_operation';
        $key=DevHistoricalGraph::key($t,$seed,$schema);
        self::need(($a['format']??null)===DevHistoricalGraph::FORMAT&&($a['root']??null)===$key
            &&($a['hold']??null)===($kind==='PAIR'?'GRAPH_UNANCHORED':'GRAPH_ENROLLMENT_NOT_HISTORIC')
            &&($kind==='PAIR'||$key===$t.':'.$x['root_sha256']),'SUPPLEMENT_HELD_ROOT');
    }
    static function member(array $r):array{
        foreach(['ID','IDPAG','ANY','DATA_INSC','FACTURA_RELACIONADA','A_PAGAR','PAGAMENT','INSC CURS','DATA_BAIXA','TIPUS_INSC'] as $c)
            self::need(array_key_exists($c,$r),'SUPPLEMENT_MEMBER_FIELDS');
        self::need(ctype_digit((string)$r['ID'])&&(int)$r['ID']>0&&ctype_digit((string)$r['IDPAG'])&&(int)$r['IDPAG']>0
            &&ctype_digit((string)$r['ANY'])&&(int)$r['ANY']>=2007&&(int)$r['ANY']<=2013&&self::zero($r['DATA_INSC'])
            &&self::absent($r['FACTURA_RELACIONADA']),'SUPPLEMENT_MEMBER_SCOPE');
        return ['ID'=>(int)$r['ID'],'IDPAG'=>(int)$r['IDPAG'],'ANY'=>(int)$r['ANY'],'DATA_INSC'=>'ZERO_DATE_PRESERVED',
            'FACTURA_RELACIONADA'=>null,'A_PAGAR'=>MigrationEconomic::dbCents($r['A_PAGAR']),'PAGAMENT'=>MigrationEconomic::dbCents($r['PAGAMENT']),
            'INSC CURS'=>(string)$r['INSC CURS'],'DATA_BAIXA'=>self::absent($r['DATA_BAIXA'])||self::zero($r['DATA_BAIXA'])?null:(string)$r['DATA_BAIXA'],
            'TIPUS_INSC'=>(string)$r['TIPUS_INSC']];
    }
    static function liveMember(PDO $d,int $id):array{
        return self::member(DevHistoricalGraph::one(DevHistoricalGraph::read($d,'SELECT ID,IDPAG,`ANY`,DATA_INSC,FACTURA_RELACIONADA,A_PAGAR,PAGAMENT,`INSC CURS`,DATA_BAIXA,TIPUS_INSC FROM inscripcions WHERE ID=? LIMIT 2',[$id]),'SUPPLEMENT_MEMBER_MISSING'));
    }
    static function nodes(array $g,array $tables):array{
        self::need(is_array($g['rows']??null)&&is_array($g['edges']??null)&&count($g['rows'])>0,'SUPPLEMENT_GRAPH');
        $by=[];
        foreach($g['rows'] as $k=>$n){
            self::need(in_array($n['table']??null,$tables,true)&&is_array($n['row']??null),'SUPPLEMENT_UNSUPPORTED_NODE');
            $by[$n['table']][]=$n['row'];
        }
        foreach($g['edges'] as $key=>$edges)foreach($edges as $edge)
            self::need(isset($g['rows'][$key],$g['rows'][$edge[0]]),'SUPPLEMENT_GRAPH_EDGE');
        return $by;
    }
    static function enrollment(array $g,array $x):array{
        $by=self::nodes($g,self::TABLES);
        $op=DevHistoricalGraph::one($by['commercial_operation']??[],'SUPPLEMENT_OPERATION_COUNT');
        $item=DevHistoricalGraph::one($by['enrollment_import_item']??[],'SUPPLEMENT_ITEM_COUNT');
        $run=DevHistoricalGraph::one($by['enrollment_import_run']??[],'SUPPLEMENT_RUN_COUNT');
        self::need($op['UUID_OPERATION']===$x['operation_uuid']&&$op['STATUS']==='HISTORICAL'&&$op['OPERATION_TYPE']===$x['operation_type']
            &&$op['SOURCE_CHANNEL']==='WEB'&&$op['SOURCE_TYPE']==='LEGACY_INSCRIPCIO'&&(int)$op['SOURCE_ID']===$x['enrollment_id']
            &&$op['UUID_INTENT']===null&&$op['UUID_FACTURA']===null&&$op['UUID_PAYMENT']===null
            &&(int)$item['ID']===$x['import_item_id']&&$item['UUID_OPERATION']===$op['UUID_OPERATION']&&$item['STATUS']==='HISTORICAL_IMPORTED'
            &&(int)$item['SOURCE_ENROLLMENT_ID']===$x['enrollment_id']&&(int)$item['RESULT_ENROLLMENT_ID']===$x['enrollment_id']
            &&$item['UUID_IMPORT_RUN']===$x['import_run_uuid']&&$run['UUID_IMPORT_RUN']===$x['import_run_uuid']&&DevHistoricalGraph::closedRun($run),'SUPPLEMENT_OPERATION_IDENTITY');
        $snap=json_decode($item['INPUT_SNAPSHOT_JSON'],true,128,JSON_THROW_ON_ERROR);
        $result=json_decode($item['RESULT_JSON'],true,128,JSON_THROW_ON_ERROR);
        $price=json_decode($op['PRICE_SNAPSHOT_JSON'],true,128,JSON_THROW_ON_ERROR);
        self::need(is_array($snap)&&is_array($result)&&is_array($price),'SUPPLEMENT_SNAPSHOT');
        ksort($snap);$hash=DevHistoricalGraph::hash($snap);
        self::need($hash===$item['ROW_HASH']&&$hash===$x['source_row_hash']&&($result['source_row_hash']??null)===$hash&&($price['source_row_hash']??null)===$hash
            &&($result['identity_verified']??null)===false&&($result['human_review_required']??null)===true
            &&empty($result['invoice_references'])&&($result['payment_evidence_asserted']??null)===false,'SUPPLEMENT_SNAPSHOT_HASH');
        $m=self::member($snap);
        self::need($m['ID']===$x['enrollment_id']&&$m['IDPAG']===$x['idpag']&&$m['ANY']===$x['snapshot_year']&&$m['INSC CURS']===$x['source_course_state'],'SUPPLEMENT_SNAPSHOT_MEMBER');
        foreach($g['rows'] as $n)foreach(DevHistoricalGraph::memberIds($n['table'],$n['row']) as $id)
            self::need((int)$id===$m['ID'],'SUPPLEMENT_OTHER_MEMBER');
        return $m;
    }
    static function sourceDoc(PDO $d,PDO $hist,int $id,string $uuid):array{
        $r=DevHistoricalGraph::original($hist,(string)$id);
        $c=MigrationCoverageSupport::coverage($d,[$id])[$id]??[];
        self::need(DevHistoricalGraph::sourceCoverage($c,$id)&&$c[0]['UUID_FACTURA']===$uuid
            &&MigrationCoverageSupport::fieldMatch($c[0],['NUM_VISIBLE'=>$r['num'],'TOTAL'=>$r['import'],'E_FACT'=>$r['E_FACT']],['TOTAL']),'SUPPLEMENT_SOURCE_DOCUMENT');
        return $r;
    }
    static function pair(PDO $d,PDO $hist,array $g,array $x,array $schema):array{
        $by=self::nodes($g,['payment_transaction','payment_external_receipt_claim']);
        $p=DevHistoricalGraph::one($by['payment_transaction']??[],'SUPPLEMENT_PAYMENT_COUNT');
        $claim=DevHistoricalGraph::one($by['payment_external_receipt_claim']??[],'SUPPLEMENT_RECEIPT_COUNT');
        $orig=$x['legacy_original_id'];$rect=$x['legacy_rectifier_id'];$order=$p['DS_ORDER'];
        self::need((int)$p['ID']===$x['payment_id_dev']&&$p['UUID_PAYMENT']===$x['payment_uuid_dev']&&$p['TIPUS_MOVIMENT']==='CHARGE'
            &&$p['ESTAT']==='CONFIRMED'&&$p['METODE']==='REDSYS'&&$p['SOURCE_CHANNEL']==='MIGRATION'&&self::absent($p['IDPAG'])
            &&is_string($order)&&ctype_digit($order)&&hash('sha256',$order)===$x['receipt_sha256']&&$p['IDEMPOTENCY_KEY']==='MIGRATION|GESTIO|TPV|'.$orig.'|'.$order
            &&MigrationEconomic::dbCents($p['IMPORT'])===MigrationEconomic::dbCents($x['amount'])&&$p['DATA_MOVIMENT']===$x['date']
            &&substr($p['DATA_MOVIMENT'],0,10)<DevHistoricalGraph::CUT&&$claim['UUID_PAYMENT']===$p['UUID_PAYMENT']&&$claim['RECEIPT_TYPE']==='DS_ORDER'&&$claim['RECEIPT_VALUE']===$order,'SUPPLEMENT_PAYMENT_SOURCE');
        DevHistoricalGraph::sourceReceipts($d,$p,$schema['payment_transaction']);
        $e=DevHistoricalGraph::one(DevHistoricalGraph::read($d,'SELECT ID,UUID_PAYMENT,PAYMENT_IDEMPOTENCY_KEY,ACTION,RESULT,SOURCE_ENVIRONMENT,SOURCE_CHANNEL,CHANGESET_JSON FROM payment_action_event WHERE ID=? LIMIT 2',[$x['action_event_id_dev']]),'SUPPLEMENT_ACTION_MISSING');
        self::need($e['UUID_PAYMENT']===$p['UUID_PAYMENT']&&$e['PAYMENT_IDEMPOTENCY_KEY']===$p['IDEMPOTENCY_KEY']&&$e['ACTION']==='CREATE'
            &&$e['RESULT']==='SUCCEEDED'&&$e['SOURCE_ENVIRONMENT']==='DEVELOPMENT'&&$e['SOURCE_CHANNEL']==='MIGRATION'
            &&hash('sha256',$e['CHANGESET_JSON'])===$x['action_evidence_sha256'],'SUPPLEMENT_ACTION_CHANGED');
        $j=json_decode($e['CHANGESET_JSON'],true,128,JSON_THROW_ON_ERROR);$r=$j['rectification']??[];
        self::need((int)($j['legacy_id']??0)===$orig&&($j['legacy_table']??null)==='gestio_dev.factures'&&($j['invoice_uuid']??null)===$x['source_invoice_uuid_dev']
            &&(int)($r['rectification_legacy_id']??0)===$rect&&($r['rectification_uuid']??null)===$x['source_rectifier_uuid_dev']
            &&MigrationEconomic::dbCents($r['rectification_amount'])===MigrationEconomic::dbCents($x['rectifier_amount']),'SUPPLEMENT_ACTION_PAIR');
        $a=self::sourceDoc($d,$hist,$orig,$x['source_invoice_uuid_dev']);$b=self::sourceDoc($d,$hist,$rect,$x['source_rectifier_uuid_dev']);
        self::need(MigrationEconomic::dbCents($a['import'])===MigrationEconomic::dbCents($p['IMPORT'])
            &&MigrationEconomic::dbCents($b['import'])===MigrationEconomic::dbCents($x['rectifier_amount']),'SUPPLEMENT_PAIR_AMOUNTS');
        DevHistoricalGraph::one(DevHistoricalGraph::read($d,'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? LIMIT 2',[$x['source_rectifier_uuid_dev'],$x['source_invoice_uuid_dev']]),'SUPPLEMENT_RECTIFICATION_RELATION');
        return ['original'=>$a,'rectifier'=>$b,'charge'=>['uuid'=>$p['UUID_PAYMENT'],'key'=>$p['IDEMPOTENCY_KEY'],'order'=>$order,'amount'=>$p['IMPORT'],'date'=>$p['DATA_MOVIMENT']],
            'refund'=>['amount'=>MigrationEconomic::money(abs(MigrationEconomic::dbCents($b['import']))),'source_payment_date'=>$r['rectification_payment_date']??null,
                'basis'=>'NEGATIVE_ORIGINAL_DOCUMENT_ONLY','bank_verified'=>false,'movement_observed'=>false],
            'action_sha256'=>$x['action_evidence_sha256'],'allocation_observed'=>false,'fund_observed'=>false];
    }
    static function targetEnrollment(array $a,array $schema,array $sourceSchema,array $triggers,array $db,bool $lock,bool $write=false):array{
        $g=$a['graph'];$m=self::enrollment($g,$a['entry']);
        self::need($m===$a['member']&&self::liveMember($db['gestio'],$m['ID'])===$m&&self::liveMember($db['web'],$m['ID'])===$m,'SUPPLEMENT_TARGET_MEMBER_CHANGED');
        // Same immutable-schema compatibility policy as the main graph.
        require_once dirname(__DIR__).'/migration-dev-graph/schema-compat.php';
        $comparison=DevHistoricalGraphSchemaCompatibility::compare($sourceSchema,$schema);
        foreach($g['rows'] as $node)self::need(DevHistoricalGraphSchemaCompatibility::compatible($comparison,$node['table'])&&!in_array($node['table'],$triggers,true),'SUPPLEMENT_TARGET_SCHEMA');
        $op=self::nodes($g,self::TABLES)['commercial_operation'][0];
        $found=DevHistoricalGraph::read($db['factures'],"SELECT UUID_OPERATION,IDEMPOTENCY_KEY FROM commercial_operation WHERE SOURCE_TYPE='LEGACY_INSCRIPCIO' AND SOURCE_ID=? LIMIT 2".($lock?' FOR UPDATE':''),[$m['ID']]);
        self::need(count($found)<=1&&(!$found||$found[0]['IDEMPOTENCY_KEY']===$op['IDEMPOTENCY_KEY']),'SUPPLEMENT_COMPETING_OPERATION');
        // Explicit alternative member guard above, not a bypass of the original
        // owner's date validation: this lane never contains documents or money
        // nodes; only the preserved historical snapshot can be inserted.
        $g['evidence']=['originals'=>[],'members'=>[]];
        $logicalChecks=DevHistoricalGraphSchemaCompatibility::logicalEdges($comparison,$schema,$g);
        return DevHistoricalGraphTarget::plan($db['factures'],$db['gestio'],$db['web'],$schema,$g,$lock,$write,$logicalChecks);
    }
    static function targetPair(array $a,array $db,string $root):array{
        $x=$a['entry'];$p=$a['pair'];$orig=$x['legacy_original_id'];$rect=$x['legacy_rectifier_id'];$out=['original'=>$orig,'rectifier'=>$rect,
            'charge'=>$p['charge'],'refund'=>$p['refund'],'apply_authorized'=>false,'missing_documents'=>[],'charge_proof_candidate'=>null,'refund_proof_candidate'=>null];
        foreach([$orig=>'original',$rect=>'rectifier'] as $id=>$kind)
            self::need(DevHistoricalGraph::original($db['gestio'],(string)$id)===$p[$kind],'SUPPLEMENT_PAIR_SOURCE_DRIFT');
        $d=$db['factures'];$cov=MigrationCoverageSupport::coverage($d,[$orig,$rect]);$uu=[];
        foreach([$orig=>'original',$rect=>'rectifier'] as $id=>$kind){
            $c=$cov[$id]??[];
            if(!$c){$out['missing_documents'][]=$id;continue;}
            self::need(MigrationCoverageSupport::goodCoverage($c,$id)&&MigrationCoverageSupport::fieldMatch($c[0],['NUM_VISIBLE'=>$p[$kind]['num'],'TOTAL'=>$p[$kind]['import'],'E_FACT'=>$p[$kind]['E_FACT']],['TOTAL']),'SUPPLEMENT_PAIR_DOCUMENT_DRIFT');
            $uu[$id]=$c[0]['UUID_FACTURA'];
        }
        if($out['missing_documents'])return $out+['route'=>'DOCUMENT_PLAN_REQUIRED'];
        self::need(count(DevHistoricalGraph::read($d,'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=? LIMIT 2',[$uu[$rect],$uu[$orig]]))===1,'SUPPLEMENT_PAIR_RELATION_REQUIRED');
        $out['documents']=$uu;
        // Exact duplicates/competing occupancy must be handled by the owner,
        // never by inserting a second receipt or by inventing allocations.
        $aliases=DevHistoricalGraph::receiptValues('DS_ORDER',$p['charge']['order']);
        self::need($aliases!==[],'SUPPLEMENT_RECEIPT_EMPTY');
        $found=DevHistoricalGraph::read($d,'SELECT UUID_PAYMENT,IDEMPOTENCY_KEY,IMPORT,TIPUS_MOVIMENT,DATA_MOVIMENT,ESTAT FROM payment_transaction WHERE DS_ORDER IN ('.implode(',',array_fill(0,count($aliases),'?')).') OR IDEMPOTENCY_KEY=? LIMIT 3',[...$aliases,$p['charge']['key']]);
        $out['receipt_matches']=count($found);$out['allocations']=[];$out['fund_counts']=[];
        foreach($uu as $id=>$u){
            $out['allocations'][$id]=count(DevHistoricalGraph::read($d,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 101',[$u]));
            $out['fund_counts'][$id]=count(DevHistoricalGraph::read($d,'SELECT ID FROM enrollment_fund_movement WHERE UUID_FACTURA=? LIMIT 101',[$u]));
        }
        $family=(int)$p['original']['factura_relacionada'];$sameFamily=$family>0&&$family===(int)$p['rectifier']['factura_relacionada'];
        $out['member']=null;
        if($sameFamily){
            $m=DevHistoricalGraph::read($db['gestio'],'SELECT ID,IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA=? LIMIT 2',[$family]);
            $n=DevHistoricalGraph::read($db['web'],'SELECT ID,IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA=? LIMIT 2',[$family]);
            if(count($m)===1&&$m===$n&&(int)$m[0]['IDPAG']>0)$out['member']=$m[0];
        }
        $route=$found||array_sum($out['allocations'])||array_sum($out['fund_counts'])?'PAIR_EXISTING_ECONOMY_RECONCILE':($out['member']===null?'PAIR_DOCUMENT_ONLY_OWNER_REQUIRED':'PAIR_CANONICAL_OWNER_READY');
        if($route==='PAIR_CANONICAL_OWNER_READY'){
            require_once dirname(__DIR__).'/migration-economics/runtime.php';
            require_once dirname(__DIR__).'/migration-economic-final/legacy-source.php';
            $src=DevHistoricalGraph::one(DevHistoricalGraph::read($db['gestio'],'SELECT * FROM factures WHERE id=? LIMIT 2',[$orig]),'SUPPLEMENT_ORIGINAL_MISSING');
            $dev=['kind'=>'CHARGE','amount'=>MigrationEconomic::money(MigrationEconomic::dbCents($p['charge']['amount'])),'date'=>EconomicLegacySource::date($p['charge']['date']),
                'idpag'=>(int)$out['member']['IDPAG'],'method'=>'REDSYS','order'=>$p['charge']['order'],'bank_ref'=>null,'num'=>$src['num'],'parts'=>[],'refund'=>null];
            try{
                $out['charge_proof_candidate']=EconomicLegacySource::candidate(['SIF'=>$d,'GESTIO'=>$db['gestio'],'WEB'=>$db['web']],$root,$src,$dev);
                $route=$out['charge_proof_candidate']===null?'PAIR_EXISTING_ECONOMY_RECONCILE':'PAIR_CHARGE_PROOF_PREPARED';
            }catch(DomainException $ex){$out['owner_hold']=devGraphError($ex);$route='PAIR_OWNER_REVIEW';}
        }
        $out['refund_stage']='WAIT_EXACT_CHARGE_ALLOCATION_AND_FUND';
        return $out+['route'=>$route];
    }
}
