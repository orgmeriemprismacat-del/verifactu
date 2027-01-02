<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/lots/document-plan.php';
require_once dirname(__DIR__,3).'/src/Service/HistoricalLegacyAliasPolicy.php';
use Prisma\Sif\Service\HistoricalLegacyAliasPolicy as D17;

function prodInvoice(array $s,array $a,array $members,bool $recordOnly=false):array {
    $id=(int)$s['id'];$family=(int)$s['factura_relacionada'];
    $alias=$a['legacy_alias']??null;
    if($alias!==null)guard($recordOnly&&D17::sourceMatches($s,$alias)&&$a['type']==='F1'&&empty($a['rectifies'])&&!isset($a['document']),'D17_ALIAS_SCOPE');
    guard($id>0&&($recordOnly||$s['generada'])&&$s['entitat']===$a['entity']
        &&!($s['any']==='2015'&&strtoupper($s['entitat'])==='SL')
        &&($alias!==null||((int)$s['ordre']>0&&$s['num']===$s['tipus'].$s['any'].'/'.(int)$s['ordre']&&substr($s['data'],0,4)===$s['any']))
        &&in_array($s['E_FACT'],['0','1'],true)
        &&in_array($a['before'],[0,1],true)&&(!$a['before']||$members),'LEGACY_INVOICE');
    guard($alias!==null||($s['tipus']==='A'&&$a['type']==='F1'&&empty($a['rectifies']))
        ||($s['tipus']==='R'&&preg_match('/^R[1-5]$/D',$a['type'])&&!empty($a['rectifies'])),'TYPE');
    $rel=[['source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>$id,'relation_type'=>'HISTORIC_LINK',
        'factura_relacionada'=>$family?:null,'visible_alumne'=>0]];
    guard(array_key_exists('member_policy',$a)===array_key_exists('historical_members',$a),'TRANSFER_HISTORICAL_MEMBER_POLICY');
    if(array_key_exists('member_policy',$a)){
        guard($recordOnly,'TRANSFER_HISTORICAL_LINK_SCOPE');
        array_push($rel,...MigrationDocumentPlan::historicalMemberRelations($a,$s,$members));
    }else foreach($members as $m){
        guard($family>0&&(int)$m['FACTURA_RELACIONADA']===$family,'FAMILY');
        $rel[]=['source_type'=>'INSCRIPCIO','source_id'=>(int)$m['ID'],'relation_type'=>'ORIGIN',
            'idpag'=>(int)$m['IDPAG']?:null,'factura_relacionada'=>$family,'visible_alumne'=>0];
    }
    if(array_key_exists('relation_references',$a)){
        guard($recordOnly&&is_array($a['relation_references']),'TRANSFER_RELATION_SCOPE');
        $rel=MigrationDocumentPlan::applyRelationReferences($rel,$a['relation_references'],$s,count($a['lines']));
    }
    $lines=[];$sum=0;
    foreach($a['lines'] as $line){
        $sum+=cents($line['total']);
        $lines[]=['source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>$id]+$line;
    }
    guard($lines&&$sum===cents($s['import'])&&$sum===cents($a['totals']['total']),'SUM');
    $p=['legacy_id'=>$id,'num_visible'=>$alias['target_number']??$s['num'],'type'=>$a['type'],'issue_date'=>$s['data'],
        'legacy_e_fact'=>(int)$s['E_FACT'],'emesa_abans_cobrament'=>$a['before'],'issuer'=>$a['issuer'],
        'billing'=>['nif'=>$s['cif'],'name'=>$s['rao'],'address'=>$s['adreca'],'city'=>$s['poblacio'],'cp'=>$s['cp'],'country'=>$a['country']],
        'totals'=>$a['totals'],'lines'=>$lines,'relations'=>$rel,'payment_status'=>'UNKNOWN','idempotency_key'=>'HISTORIC_WEB_FACTURES:'.$id];
    if($alias!==null)$p['legacy_alias']=$alias;
    if(array_key_exists('operation_description',$a)){
        guard($recordOnly&&MigrationDocumentPlan::historicalDescription($a['operation_description']),'TRANSFER_DESCRIPTION');
        $p['operation_description']=$a['operation_description'];
    }
    if(isset($a['document']))$p['document']=$a['document'];
    return $p;
}
function prodHistoricalPayload(array $p):array {
    $b=new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder();
    return isset($p['legacy_alias'])?$b->buildApprovedLegacyAlias($p):$b->build($p);
}
function prodEvent(array $a):void {
    $k=$a['kind'];
    guard(in_array($k,['CHARGE','REFUND','TRANSFER','EXIT','CREDIT','CHANGE'],true)
        &&preg_match('~^[a-zA-Z0-9._/-]{1,64}$~D',$a['ref']),'EVENT');
    if($k!=='CHARGE')guard((int)$a['origin']>0,'ORIGIN');
    if(in_array($k,['CHANGE','TRANSFER'],true))guard((int)$a['target']>0&&(int)$a['origin']!==(int)$a['target'],'TARGET');
    if($k==='CHANGE')return;
    $n=cents($a['amount']);guard($n>0,'AMOUNT');
    if(in_array($k,['CHARGE','REFUND'],true)){
        guard($a['settled']===true&&(in_array($a['method'],['TRANSFERENCIA','REDSYS'],true)||($a['method']==='MANUAL'&&($a['legacy_policy']??null)==='DEV_FIRST_INVOICE_SIGN_V1'&&$a['ref']==='LEGACY-INVOICE-'.($a['legacy_invoice']??0)))
            &&(int)$a['idpag']>0&&!in_array((int)$a['idpag'],[19680,23968,101224,183833],true)
            &&DateTimeImmutable::createFromFormat('Y-m-d H:i:s',$a['date'])?->format('Y-m-d H:i:s')===$a['date'],'SETTLEMENT');
        $sum=0;
        foreach($a['parts'] as $p){
            guard($p['line']>0&&cents($p['amount'])>0,'PART');
            $sum+=cents($p['amount']);
        }
        guard($n===$sum,'PART_SUM');
        if($k==='CHARGE')return;
        guard(count($a['parts'])===1&&$a['beneficiary']&&$a['parts'][0]['student']===$a['origin'],'REFUND');
    }
    if(in_array($k,['CREDIT','REFUND'],true))guard($a['original']>0&&$a['rectifier']>0,'RECTIFICATION');
    foreach($a['funds'] as $key=>$v)guard(preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$key)&&is_int($v)&&$v>0,'FUND');
    guard(array_sum($a['funds'])===$n,'FUNDS');
}
/** F1 and independent initial BRIDGE/PRICE entries share bounded homogeneous
 * windows. Rectifications and dependent economic events stay independent. */
function prodDocumentWindows(array $entries,bool $web,bool $initial=false):array {
    if($web)return array_map(fn($i)=>[$i],array_keys($entries));
    $out=[];$window=[];$class=null;
    foreach($entries as $i=>$entry){
        $kind=$entry['kind']??null;
        $next=match(true){
            $kind==='INVOICE'&&($entry['decision']['type']??null)==='F1'&&empty($entry['decision']['rectifies'])=>'F1',
            $initial&&in_array($kind,['BRIDGE','PRICE'],true)=>$kind,
            default=>null
        };
        if($next===null||$next!==$class||count($window)===20){if($window){$out[]=$window;$window=[];}}
        if($next!==null)$window[]=$i;else $out[]=[$i];
        $class=$next;
    }
    if($window)$out[]=$window;
    return $out;
}
function prodLookupSource(PDO $d,string $t,string $key,array $ids):array {
    guard(($t==='factures'&&$key==='id')||($t==='inscripcions'&&$key==='ID'),'BATCH_SOURCE_SCOPE');
    $wanted=[];foreach($ids as $id){guard(is_int($id)&&$id>0,'BATCH_SOURCE_ID');$wanted[$id]=true;}
    $out=[];
    foreach(array_chunk(array_keys($wanted),500) as $chunk){
        [$where,$args]=prodBulkFilter([$key],array_map(fn($id)=>[$id],$chunk));
        foreach(rows($d,'SELECT * FROM '.ident($t).' WHERE '.$where,$args) as $r){
            $id=(int)$r[$key];guard(isset($wanted[$id])&&!isset($out[$id]),'BATCH_SOURCE_ID');$out[$id]=$r;
        }
    }
    guard(count($out)===count($wanted),'BATCH_SOURCE_MISSING');
    return $out;
}
function prodJobWindow(array $db,array $entries,bool $initial=false):array {
    if(count($entries)===1)return [prodJob($db,$entries[0],null,$initial)];
    guard(count($entries)<=20,'DOCUMENT_WINDOW');
    $ids=[];$invoices=[];$kind=$entries[0]['kind']??null;
    foreach($entries as $e){
        guard(($e['kind']??null)===$kind,'DOCUMENT_WINDOW');
        if($kind==='INVOICE'){
            guard(($e['decision']['type']??null)==='F1'&&empty($e['decision']['rectifies']),'DOCUMENT_WINDOW');
            $invoices[]=$e['invoice'];array_push($ids,...$e['decision']['students']);
        }elseif($initial&&$kind==='BRIDGE')$invoices[]=$e['invoice'];
        elseif($initial&&$kind==='PRICE')array_push($ids,...array_column($e['decision']['members'],'student'));
        else throw new DomainException('DOCUMENT_WINDOW');
    }
    guard(count($invoices)===count(array_unique($invoices)),'DUPLICATE_DOCUMENT');
    $cache=['factures'=>prodLookupSource($db['gestio'],'factures','id',$invoices),
        'inscripcions'=>prodLookupSource($db['gestio'],'inscripcions','ID',$ids)];
    // The owning migrationUnit independently re-pins each source and WEB student,
    // validates each decision and records each durable job in the same window.
    return array_map(fn($e)=>prodJob($db,$e,$cache,$initial),$entries);
}
/** The original family is the membership fence, not proof that each
 * document in that family covers every enrollment. Fractional and shared
 * documents can have different explicitly reviewed recipients. */
function prodInitialFamily(array $actual,array $declared,array $students):void{
    foreach([$actual,$declared,$students] as $list)guard(array_is_list($list)&&!array_filter($list,fn($id)=>!is_int($id)||$id<1)
        &&count($list)===count(array_unique($list)),'INITIAL_DOCUMENT_MEMBERS');
    sort($actual,SORT_NUMERIC);sort($declared,SORT_NUMERIC);
    guard($actual===$declared&&!array_diff($students,$actual),'INITIAL_DOCUMENT_MEMBERS');
}
function prodInitialMemberProof(array $entry,array $students):void{
    $expected=$entry['member_digests']??null;
    guard(is_array($expected)&&count($expected)===count($students),'INITIAL_MEMBER_EVIDENCE');
    $spec=prodMap()['inscripcions'];
    foreach($students as $r){
        $id=(int)$r['ID'];
        guard(MigrationInitialSource::hex($expected[$id]??null)&&hash_equals($expected[$id],MigrationInitialSource::digest($r,$spec['cols'])),'INITIAL_MEMBER_SOURCE_CHANGED');
    }
}
/** Only sealed, explicitly reviewed DEV transfer manifests can supply
 * provenance keys. Resolve them on PROD; never persist a DEV UUID as a fund
 * reference. The canonical economic service re-locks the target and checks
 * availability before consuming it. */
function prodDevTransferEvent(array $entry,PDO $sif):array{
    $a=$entry['decision'];$funds=$a['funds']??[];
    $keys=$entry['fund_keys']??[];
    guard(is_array($funds)&&is_array($keys)&&count($keys)===count($funds),'DEV_TRANSFER_FUND_KEYS');
    if(!$funds)return $a;
    $out=[];
    foreach($funds as $old=>$amount){
        $k=$keys[$old]??null;
        guard(is_array($k)&&is_int($k['amount_cents']??null)&&is_int($k['student']??null)
            &&$k['student']===(int)$a['origin']&&is_int($amount)&&$amount>0&&$amount<=$k['amount_cents']
            &&preg_match('~^MIG3\|(?:CHARGE\|[a-zA-Z0-9._/-]{1,64}\|ROOT\|[0-9]+|TRANSFER\|[a-zA-Z0-9._/-]{1,64}\|FUND)$~D',$k['key']??'')===1
            &&in_array($k['type']??null,['EXTERNAL_ALLOCATION','INTERNAL_TRANSFER'],true),'DEV_TRANSFER_FUND_KEY');
        guard(MigrationInitialSource::hex($k['evidence']??null)&&preg_match('~^MIG3\|(CHARGE|TRANSFER)\|([a-zA-Z0-9._/-]{1,64})\|(?:ROOT\|[0-9]+|FUND)$~D',$k['key'],$m)===1,'DEV_TRANSFER_PARENT_EVIDENCE');
        $parent=single($sif,'SELECT job_type,evidence FROM prisma_migration_v3 WHERE job_key=?',[hash('sha256',$m[1].'|'.$m[2])]);
        guard($parent['job_type']===$m[1]&&$parent['evidence']===$k['evidence'],'DEV_TRANSFER_PARENT_EVIDENCE');
        $r=single($sif,'SELECT UUID_MOVEMENT,MOVEMENT_TYPE,ID_INSC_DESTI,IMPORT,CURRENCY FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=?',[$k['key']]);
        guard($r['MOVEMENT_TYPE']===$k['type']&&(int)$r['ID_INSC_DESTI']===$k['student']&&$r['CURRENCY']==='EUR'
            &&cents($r['IMPORT'])===$k['amount_cents']&&!isset($out[$r['UUID_MOVEMENT']]),'DEV_TRANSFER_FUND_TARGET');
        $out[$r['UUID_MOVEMENT']]=$amount;
    }
    $a['funds']=$out;return $a;
}
function prodDevTransferDocuments(array $entry,array $sources):void{
    $expected=$entry['invoice_digests']??null;
    guard(is_array($expected)&&count($expected)===count($sources),'DEV_TRANSFER_DOCUMENT_DIGESTS');
    foreach($sources as $s){
        $id=(int)$s['id'];guard(MigrationInitialSource::hex($expected[$id]??null)
            &&hash_equals($expected[$id],MigrationInitialSource::invoice($s)),'DEV_TRANSFER_DOCUMENT_DRIFT');
    }
}
function prodDevTransferEntry(array $e):void{
    $t=$e['dev_transfer']??null;$d=$e['decision']??null;
    guard(is_array($t)&&is_array($d)&&MigrationInitialSource::hex($t['dev_digest']??null)&&MigrationInitialSource::hex($t['source_digest']??null),'DEV_TRANSFER_ENTRY');
    if(isset($e['record_policy']))MigrationDocumentPlan::recordEvidence($e);
    if(in_array($e['kind'],['INVOICE','BRIDGE','PENDING_ISSUE'],true)){
        guard($t['key']===$e['kind'].':'.$e['invoice']&&$t['source_digest']===$e['source_digest']&&is_array($e['member_digests']??null),'DEV_TRANSFER_ENTRY');
    }else{
        guard($e['kind']==='EVENT'&&in_array($d['kind']??null,['CHARGE','REFUND','TRANSFER','EXIT','CREDIT'],true)
            &&$t['key']==='EVENT:'.$d['kind'].':'.$d['ref']&&($e['original_evidence']??null)===$d['proof']
            &&is_array($e['member_digests']??null)&&is_array($e['invoice_digests']??null)
            &&hash_equals($t['source_digest'],MigrationInitialSource::hash([$e['member_digests'],$e['invoice_digests']])),'DEV_TRANSFER_EVENT_ENTRY');
    }
}
function prodJob(array $db,array $entry,?array $cache=null,bool $initial=false):array {
    $kind=$entry['kind'];$a=$entry['decision'];
    $devTransfer=$initial&&isset($entry['dev_transfer']);
    if($devTransfer){prodDevTransferEntry($entry);if($kind==='EVENT')$a=prodDevTransferEvent($entry,$db['factures']);}
    guard($a['approved']===true&&!isset($entry['source'])&&!isset($entry['payload']),'APPROVAL');
    $recordOnly=array_key_exists('record_policy',$entry);
    guard(!$recordOnly||$devTransfer,'TRANSFER_RECORD_SCOPE');
    if($kind==='PENDING_ISSUE'){
        guard($initial&&$devTransfer&&$recordOnly&&$cache===null,'PENDING_ISSUE_SCOPE');
        MigrationPendingIssue::proof($entry);
        $evidence=['source_digest'=>$entry['source_digest'],'member_digests'=>$entry['member_digests']];
        MigrationPendingIssue::recheck($db['gestio'],$db['web'],$a,$evidence,prodMap()['inscripcions']['cols']);
        unset($a['proof'],$a['approved']);
        return MigrationDocumentPlan::canonical(['kind'=>$kind,'proof'=>$entry['decision']['proof'],
            'record_evidence'=>MigrationDocumentPlan::recordEvidence($entry),'pending_issue'=>$a,'pending_evidence'=>$evidence,
            'id'=>prodHash(['production',$kind,$entry['invoice']])]);
    }
    $j=['kind'=>$kind,'proof'=>$a['proof']];$ids=[];$docs=[];
    if($recordOnly)$j['record_evidence']=MigrationDocumentPlan::recordEvidence($entry);
    $src=static function($id)use($db,$cache){
        guard(is_int($id)&&$id>0,'DOCUMENT_ID');
        if($cache!==null){guard(isset($cache['factures'][$id]),'BATCH_SOURCE_MISSING');return $cache['factures'][$id];}
        return single($db['gestio'],'SELECT * FROM factures WHERE id=?',[$id]);
    };
    switch($kind){
        case 'PRICE':
            $ids=array_column($a['members'],'student');$j['pricing']=$a;
            if($initial)$j['pricing_catalog']='curs';
            break;
        case 'EVENT':
            prodEvent($a);$j['event']=$a;
            $ids=array_column($a['parts']??[],'student');$docs=array_column($a['parts']??[],'invoice');
            foreach(['target','origin'] as $k)if(isset($a[$k]))$ids[]=$a[$k];
            foreach(['original','rectifier'] as $k)if(isset($a[$k]))$docs[]=$a[$k];
            $j['sources']=array_map($src,array_values(array_unique($docs)));
            if(($a['legacy_policy']??null)==='DEV_FIRST_INVOICE_SIGN_V1'){
                $source=$src($a['legacy_invoice']);guard(MigrationInitialSource::invoice($source)===$a['legacy_source_digest'],'LEGACY_SOURCE_DRIFT');
            }
            if($devTransfer)prodDevTransferDocuments($entry,$j['sources']);break;
        case 'INVOICE':
            $j['source']=$src($entry['invoice']);$ids=$a['students'];
            guard(count($ids)===count(array_unique($ids)),'DUPLICATE_MEMBER');break;
        case 'BRIDGE':
            $j['source']=$src($entry['invoice']);
            $f=doc($db['factures'],$entry['invoice']);
            $alias=$a['legacy_alias']??null;
            if($alias!==null)guard($recordOnly&&$devTransfer&&D17::sourceMatches($j['source'],$alias)&&D17::sourceState((int)$j['source']['id'],$j['source']['num'])==='RENAMED'&&D17::metadata($j['source'],$f)===$alias,'D17_BRIDGE_SCOPE');
            guard((int)$j['source']['factura_relacionada']===$a['family']&&$f['NUM_VISIBLE']===($alias['target_number']??$j['source']['num']),'BRIDGE_FAMILY');
            if(array_key_exists('bridge_policy',$a)){
                guard($recordOnly&&MigrationDocumentPlan::optionalBridgeDecision($a,$j['source']),'TRANSFER_BRIDGE_OPTIONAL');
                $j['bridge_policy']=$a['bridge_policy'];$j['member_count']=$a['member_count'];$j['member_ids']=$a['member_ids'];$j['method_source']=$a['method_source'];
            }elseif(array_key_exists('method_source',$a))
                guard($recordOnly&&$a['method_source']==='GESTIO_FACTURES'&&is_string($a['method'])
                    &&$a['method']===MigrationDocumentPlan::originalMethod($j['source']),'TRANSFER_BRIDGE_METHOD_SOURCE');
            $j+=['uuid'=>$f['UUID_FACTURA'],'document'=>$a['document'],'method'=>$a['method']];break;
        default:throw new DomainException('PROD_JOB');
    }
    if($initial&&in_array($kind,['INVOICE','BRIDGE'],true)){
        guard(MigrationInitialSource::hex($entry['source_digest']??null)&&hash_equals($entry['source_digest'],MigrationInitialSource::invoice($j['source'])),'INITIAL_DOCUMENT_SOURCE_CHANGED');
        if($devTransfer&&$kind==='BRIDGE'){
            $family=(int)$j['source']['factura_relacionada'];
            guard($family>0,'DEV_TRANSFER_BRIDGE_FAMILY');
            $members=rows($db['gestio'],'SELECT * FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID',[$family]);
            prodInitialMemberProof($entry,$members);
            if(isset($j['bridge_policy']))guard(array_map('intval',array_column($members,'ID'))===$j['member_ids'],'TRANSFER_BRIDGE_MEMBER_IDS');
        }
        if($kind==='INVOICE'){
            $family=(int)$j['source']['factura_relacionada'];
            $members=$family>0?array_map('intval',array_column(rows($db['gestio'],'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID',[$family]),'ID')):[];
            guard(is_array($a['family_members']??null)&&array_is_list($a['family_members']),'INITIAL_DOCUMENT_MEMBERS');
            $historicalMembers=array_key_exists('member_policy',$a);
            guard(!$historicalMembers||($recordOnly&&$devTransfer&&($a['member_policy']??null)===MigrationDocumentPlan::HISTORICAL_MEMBER_POLICY),'TRANSFER_HISTORICAL_LINK_SCOPE');
            prodInitialFamily($members,$a['family_members'],$historicalMembers?[]:$ids);
            if($devTransfer)prodInitialMemberProof($entry,array_values(prodLookupSource($db['gestio'],'inscripcions','ID',$members)));
            if(!$recordOnly){
                $generation=$j['source']['generada']??null;
                $date=is_string($generation)?DateTimeImmutable::createFromFormat('!Y-m-d',$generation):false;
                guard($date instanceof DateTimeImmutable&&$date->format('Y-m-d')===$generation,'INITIAL_DOCUMENT_GENERATION_REVIEW');
            }
        }
    }
    $j['students']=[];
    foreach(array_unique($ids) as $id){
        guard(is_int($id)&&$id>0,'STUDENT_ID');
        if($cache!==null){guard(isset($cache['inscripcions'][$id]),'BATCH_SOURCE_MISSING');$student=$cache['inscripcions'][$id];}
        else $student=single($db['gestio'],'SELECT * FROM inscripcions WHERE ID=?',[$id]);
        pinned($db['web'],'inscripcions','ID',$student);
        $j['students'][]=$student;
    }
    if($initial&&in_array($kind,['PRICE','EVENT'],true))prodInitialMemberProof($entry,$j['students']);
    if($initial&&$kind==='PRICE'){
        $sourceById=array_column($j['students'],null,'ID');
        foreach($a['members'] as $member){
            $r=$sourceById[$member['student']]??null;guard($r!==null,'INITIAL_PRICE_MEMBER');
            if(isset($member['affiliate']))guard((int)$r['TIPUS_DESC']===4&&is_int($member['affiliate'])&&$member['affiliate']>0,'INITIAL_PRICE_USOC');
            else guard((int)$r['TIPUS_DESC']>=11&&(int)$r['TIPUS_DESC']<=99
                &&is_int($member['promotion']??null)&&$member['promotion']>0
                &&in_array($member['kind']??null,['UNIQUE','MEETING'],true)
                &&in_array($member['mode']??null,['PERCENT','AMOUNT','FIXED'],true)
                &&is_string($member['code']??null)&&$member['code']!=='','INITIAL_PRICE_PROMOTION_ONLY');
        }
    }
    if($kind==='INVOICE'){
        guard(!isset($a['legacy_alias'])||($initial&&$devTransfer&&$recordOnly&&D17::sourceState((int)$j['source']['id'],$j['source']['num'])==='RENAMED'),'D17_ALIAS_SCOPE');
        $j['payload']=prodInvoice($j['source'],$a,$j['students'],$recordOnly);
        if(array_key_exists('member_policy',$a)){
            guard($devTransfer&&$recordOnly,'TRANSFER_HISTORICAL_LINK_SCOPE');
            $memberProof=[];foreach($a['historical_members'] as $m)$memberProof[$m['source_id']]=$m['source_digest'];
            prodInitialMemberProof(['member_digests'=>$memberProof],$j['students']);
            $j['member_policy']=$a['member_policy'];
        }
        $j['rectifies']=$a['rectifies']??[];
        foreach($j['rectifies'] as $r)if(array_key_exists('parent_source_digest',$r)||array_key_exists('details',$r)){
            guard($recordOnly&&MigrationDocumentPlan::historicalRectification($r)&&$r['invoice']!==$entry['invoice']
                &&(!isset($r['details_policy'])||$r['rectifier_invoice']===$entry['invoice']),'TRANSFER_RECTIFICATION_METADATA');
            $parent=$src($r['invoice']);
            guard(MigrationInitialSource::invoice($parent)===$r['parent_source_digest']&&$parent['num']===$r['parent_number']
                &&cents($parent['import'])===cents($r['parent_total']),'TRANSFER_RECTIFICATION_SOURCE_CHANGED');
            $j['sources'][]=$parent;
        }
    }
    $j['id']=prodHash(['production',$kind,$entry['invoice']??$a['idpag']??$a['ref']]);
    // Stable associative-map order for all coordinated initial jobs. List
    // order (lines, family, allocations) remains material. Thus the same
    // reviewed decision from either compiler gets the same journal body.
    return $initial?MigrationDocumentPlan::canonical($j):$j;
}

/** Explicit reviewed evidence, not the source-only review queue. Never generate
 * approved decisions from legacy E_FACT, dates, invoices or DEV data. */
function prodInitialDocumentManifest(array $m,array $c):void{
    guard(($m['format']??null)==='GESTIO_INITIAL_DOCUMENTS_V1'&&($m['source']??null)==='gestio'
        &&($m['source_server']??null)===$c['pins']['gestio']['server']
        &&($m['environment']??null)==='production'&&($m['snapshot']??null)===$c['snapshot']&&($m['approved']??null)===true
        &&is_array($m['entries']??null)&&array_is_list($m['entries'])&&$m['entries']&&count($m['entries'])<=500,'INITIAL_DOCUMENT_MANIFEST');
    if(isset($m['dev_transfer_manifest']))guard(MigrationInitialSource::hex($m['dev_transfer_manifest']),'DEV_TRANSFER_MANIFEST');
    $seen=[];
    foreach($m['entries'] as $e){
        $key=MigrationDocumentPlan::key($e);guard(!isset($seen[$key]),'INITIAL_DOCUMENT_DUPLICATE');$seen[$key]=true;
        guard(in_array($e['kind']??null,['INVOICE','BRIDGE','EVENT','PRICE','PENDING_ISSUE'],true)&&($e['decision']['approved']??null)===true&&MigrationInitialSource::hex($e['decision']['proof']??null),'INITIAL_DOCUMENT_EVIDENCE');
        guard(isset($e['dev_transfer'])===isset($m['dev_transfer_manifest']),'DEV_TRANSFER_MANIFEST');
        if($e['kind']==='PENDING_ISSUE')guard(isset($e['record_policy'],$e['dev_transfer']),'PENDING_ISSUE_SCOPE');
        guard(!isset($e['record_policy'])||isset($m['dev_transfer_manifest']),'TRANSFER_RECORD_SCOPE');
        if(isset($m['dev_transfer_manifest']))prodDevTransferEntry($e);
        if(in_array($e['kind'],['INVOICE','BRIDGE','PENDING_ISSUE'],true))
            guard(is_int($e['invoice']??null)&&$e['invoice']>0&&MigrationInitialSource::hex($e['source_digest']??null),'INITIAL_DOCUMENT_SOURCE');
    }
}
function prodInitialDocumentOrder(array $entry):int{
    return MigrationDocumentPlan::stage($entry);
}

/** Both the controller and standalone production engine require the same
 * content-addressed, ordered coordination result before any initial job. */
function prodCoordinatedDocumentPlan(array $c,string $hash):array{
    $p=prodEvidence($c['private'],$hash);
    MigrationDocumentPlan::validate($p,$c['snapshot'],$c['pins']['gestio']['server']);
    return $p;
}

