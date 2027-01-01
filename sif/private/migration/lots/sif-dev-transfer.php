<?php
declare(strict_types=1);
// Only the PAY-DEV reader loads this module. The output is a private review
// candidate, never an executable export of SIF tables.
if (!defined('PRISMA_MIGRATION_ANALYSIS')) exit(1);
require_once __DIR__.'/preparation.php';
require_once __DIR__.'/initial-evidence.php';
require_once dirname(__DIR__).'/incremental-dev/panell/base.php';
require_once dirname(__DIR__).'/produccio/jobs.php';
use Prisma\Sif\Service\HistoricalLegacyAliasPolicy as D17;

final class SifDevTransfer
{
    const FORMAT='SIF_DEV_TRANSFER_V1';
    const PAGE=200;
    const PHASES=['factura','payment_transaction','enrollment_fund_movement','credit_balance'];
    const MAX_GRAPH_ROWS=20000;
    static function check(bool $ok,string $why):void {MigrationInitialSource::check($ok,$why);}
    static function hash(mixed $v):string {return MigrationInitialSource::hash($v);}
    static function read(PDO $d,string $sql,array $args=[]):array {
        self::check($d->inTransaction(),'TRANSFER_READ_ONLY');
        return MigrationAnalysisDb::query($d,$sql,$args);
    }
    static function id(mixed $id):int {
        self::check((is_int($id)||is_string($id))&&preg_match('/^[1-9][0-9]{0,17}$/D',(string)$id)===1,'TRANSFER_ID');
        return (int)$id;
    }
    static function uuid(mixed $v):bool {
        return is_string($v)&&preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$v)===1;
    }
    static function group(array $rows,string $key):array {
        $out=[];foreach($rows as $r)$out[(string)$r[$key]][]=$r;return $out;
    }
    static function select(PDO $d,string $table,string $field,array $keys):array {
        if(!$keys)return [];
        self::check(preg_match('/^[a-zA-Z0-9_]+$/D',$table)===1&&preg_match('/^[a-zA-Z0-9_]+$/D',$field)===1,'TRANSFER_CATALOG');
        $keys=array_values(array_unique($keys));$out=[];
        foreach(array_chunk($keys,200) as $chunk){
            $q=implode(',',array_fill(0,count($chunk),'?'));
            $order=$table==='factures'?'id':'ID';
            $cols=in_array($table,['factura_registres','fiscal_queue'],true)?'ID,UUID_FACTURA':'*';
            array_push($out,...self::read($d,'SELECT '.$cols.' FROM '.ident($table).' WHERE '.ident($field).' IN ('.$q.') ORDER BY '.ident($order).' LIMIT '.(self::MAX_GRAPH_ROWS+1),$chunk));
            self::check(count($out)<=self::MAX_GRAPH_ROWS,'TRANSFER_GRAPH_TOO_LARGE');
        }
        return $out;
    }
    static function fields(array $row,array $map):array {
        $out=[];foreach($map as $to=>$from){self::check(array_key_exists($from,$row),'TRANSFER_SCHEMA');$out[$to]=$row[$from];}return $out;
    }
    static function equal(mixed $a,mixed $b):bool {
        if($a===null||$b===null)return $a===$b;
        return (string)$a===(string)$b;
    }
    static function originalMatch(array $source,array $f,bool $allowAlias=false):bool {
        // DATE vs DATETIME at exactly midnight is a representation difference,
        // never infer an offset or compare only calendar days for a real time.
        $copy=$source;$d=$source['data']??null;$v=$f['DATA_EMISSIO']??null;
        if($allowAlias){if(D17::metadata($source,$f)===null)return false;$copy['num']=$f['NUM_VISIBLE'];}
        if(MigrationPreparation::date($d)&&$v===$d.' 00:00:00')$copy['data']=$v;
        return MigrationInitialEvidence::devObservation($copy,[$f])==='DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED';
    }
    static function line(array $r,int $id,int $order):array {
        self::check((int)$r['ORDRE']===$order&&$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&(int)$r['SOURCE_ID']===$id,'TRANSFER_LINE_ORIGIN');
        return self::fields($r,[
            'concept'=>'CONCEPTE','detail'=>'DETALL','quantity'=>'QUANTITAT','unit_price'=>'PREU_UNITARI',
            'import_base'=>'IMPORT_BASE','discount_origin'=>'DESC_ORIGEN','discount_mode'=>'DESC_MODE','discount_id'=>'DESC_ID',
            'discount_code'=>'DESC_CODI_PROMO','discount_pct'=>'DESC_PCT','discount_amount'=>'DESC_IMPORT',
            'discount_text'=>'DESC_TEXT_VISIBLE','discount_internal_reason'=>'DESC_MOTIU_INTERN',
            'taxable_base'=>'BASE_IMPOSABLE','iva_regim'=>'IVA_REGIM','iva_pct'=>'IVA_PCT','iva_import'=>'IVA_IMPORT',
            'inversion_subjecte_passiu'=>'INVERSIO_SUBJECTE_PASSIU','exemption_reason'=>'CAUSA_EXEMPCIO_NO_SUBJECTA',
            'rec_equivalence_pct'=>'RECARREC_EQUIVALENCIA_PCT','rec_equivalence_import'=>'RECARREC_EQUIVALENCIA_IMPORT','total'=>'TOTAL'
        ]);
    }
    static function totals(array $f):array {
        return self::fields($f,['import_base'=>'IMPORT_BASE','discount'=>'DESC_IMPORT','taxable_base'=>'BASE_IMPOSABLE',
            'iva_regim'=>'IVA_REGIM','iva_pct'=>'IVA_PCT','iva_import'=>'IVA_IMPORT','inversion_subjecte_passiu'=>'INVERSIO_SUBJECTE_PASSIU',
            'exemption_reason'=>'CAUSA_EXEMPCIO_NO_SUBJECTA','rec_equivalence_pct'=>'RECARREC_EQUIVALENCIA_PCT',
            'rec_equivalence_import'=>'RECARREC_EQUIVALENCIA_IMPORT','total'=>'TOTAL']);
    }
    static function memberDigests(array $rows,array $columns):array {
        $out=[];foreach($rows as $r){$id=self::id($r['ID']);self::check(!isset($out[$id]),'TRANSFER_DUP_MEMBER');$out[$id]=MigrationInitialSource::digest($r,$columns);}
        ksort($out,SORT_NUMERIC);return $out;
    }
    static function invoice(array $f,array $g,?array $source,array $members,array $memberColumns,array $rectified,string $vault,bool $recordOnly=false,bool $preserveReferences=false,bool $preserveRemainder=false,bool $structuredRectification=false,bool $historicalLinks=false,array $linkedGestio=[],array $linkedWeb=[],bool $allowAlias=false):array {
        self::check(self::uuid($f['UUID_FACTURA']??null),'TRANSFER_UUID');
        self::check(($f['ESTAT_FACTURA']??null)==='HISTORICAL'&&($f['ESTAT_AEAT']??null)==='NO_VERIFACTU'
            &&($f['SOURCE_CHANNEL']??null)==='MIGRACIO','EXCLUDED_NATIVE_OR_TEST');
        self::check(count($g['claims'])===1&&$source!==null,'EXCLUDED_NO_ORIGINAL_CLAIM');
        $claim=$g['claims'][0];$id=self::id($claim['SOURCE_ID']);
        self::check($claim['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&$claim['UUID_FACTURA']===$f['UUID_FACTURA']
            &&$claim['IDEMPOTENCY_KEY']===$f['IDEMPOTENCY_KEY']&&(int)$source['id']===$id,'TRANSFER_COVERAGE');
        self::check(self::originalMatch($source,$f,$allowAlias),'TRANSFER_ORIGINAL_DIFFERS');
        if($allowAlias)self::check($recordOnly&&D17::metadata($source,$f)!==null&&!empty($g['alias_evidence']),'D17_EVIDENCE');
        self::check($recordOnly||MigrationPreparation::date($source['generada']??null),'TRANSFER_ORIGINAL_NOT_GENERATED');
        self::check(!$g['native_records']&&!$g['queue'],'EXCLUDED_NATIVE_FISCAL');
        // Fields not representable by the current canonical production importer
        // must never be silently discarded or guessed.
        self::check(!$preserveRemainder||($recordOnly&&$preserveReferences),'TRANSFER_REMAINDER_SCOPE');
        self::check(!$structuredRectification||$preserveRemainder,'TRANSFER_STRUCTURED_SCOPE');
        self::check(!$historicalLinks||$structuredRectification,'TRANSFER_HISTORICAL_LINK_SCOPE');
        foreach(['DATA_OPERACIO','BILLING_PROVINCIA','BILLING_EMAIL'] as $c)
            self::check(array_key_exists($c,$f)&&$f[$c]===null,'TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW');
        self::check(array_key_exists('DESCRIPCIO_OPERACIO',$f)&&($f['DESCRIPCIO_OPERACIO']===null
            ||($preserveRemainder&&MigrationDocumentPlan::historicalDescription($f['DESCRIPCIO_OPERACIO']))),'TRANSFER_EXTRA_FISCAL_FIELDS_REVIEW');
        self::check(in_array((string)$f['EMESA_ABANS_COBRAMENT'],['0','1'],true)
            &&is_string($f['EMISSOR_NIF'])&&$f['EMISSOR_NIF']!==''&&is_string($f['BILLING_PAIS'])&&preg_match('/^[A-Z]{2}$/D',$f['BILLING_PAIS'])===1,'TRANSFER_EXPLICIT_FISCAL');
        $family=(int)$source['factura_relacionada'];$byId=array_column($members,null,'ID');
        $students=[];$n=0;$references=[];$historicalMembers=[];$lineById=array_column($g['lines'],null,'ID');
        self::check(!$preserveReferences||$recordOnly,'TRANSFER_RELATION_SCOPE');
        foreach($g['links'] as $link){
            self::check(($preserveReferences||($link['ID_FACTURA_LINIA']===null&&$link['DS_ORDER']===null))&&(int)$link['VISIBLE_ALUMNE']===0
                &&($historicalLinks||((int)$link['FACTURA_RELACIONADA']===$family)),'TRANSFER_LINK_EXTRA');
            if($link['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'){
                self::check($link['RELATION_TYPE']==='HISTORIC_LINK'&&(int)$link['SOURCE_ID']===$id&&$link['IDPAG']===null
                    &&(int)$link['FACTURA_RELACIONADA']===$family,'TRANSFER_HISTORIC_LINK');$n++;
            }else{
                self::check(!$historicalLinks||$link['SOURCE_TYPE']==='INSCRIPCIO','TRANSFER_HISTORICAL_OTHER_LINK_REVIEW');
                $sid=self::id($link['SOURCE_ID']);$m=$historicalLinks?($linkedGestio[$sid]??null):($byId[$sid]??null);
                self::check($link['SOURCE_TYPE']==='INSCRIPCIO'&&$link['RELATION_TYPE']==='ORIGIN'&&$family>0&&$m!==null&&!isset($students[$sid])
                    &&($historicalLinks||((int)$m['FACTURA_RELACIONADA']===$family&&(int)$m['IDPAG']===(int)$link['IDPAG'])),'TRANSFER_MEMBER_LINK');
                if($historicalLinks){
                    self::check(isset($linkedWeb[$sid]),'TRANSFER_HISTORICAL_MEMBER_SOURCE_DIFFERS');
                    $historicalMembers[$sid]=MigrationDocumentPlan::historicalMember($link,$m,$linkedWeb[$sid],$memberColumns);
                }
                $students[$sid]=$m;
            }
            if($preserveReferences&&($link['ID_FACTURA_LINIA']!==null||$link['DS_ORDER']!==null)){
                $line=$link['ID_FACTURA_LINIA']!==null?($lineById[$link['ID_FACTURA_LINIA']]??null):null;
                self::check($link['ID_FACTURA_LINIA']===null||($line!==null&&$line['UUID_FACTURA']===$f['UUID_FACTURA']),'TRANSFER_RELATION_LINE_REFERENCE');
                self::check($link['DS_ORDER']===null||(is_string($link['DS_ORDER'])&&MigrationDocumentPlan::originalOrderMatches($source,$link['DS_ORDER'])),'TRANSFER_RELATION_ORDER_REFERENCE');
                $references[]=['source_type'=>$link['SOURCE_TYPE'],'source_id'=>self::id($link['SOURCE_ID']),
                    'line_order'=>$line===null?null:self::id($line['ORDRE']),'ds_order'=>$link['DS_ORDER']];
            }
        }
        self::check($n===1,'TRANSFER_HISTORIC_LINK');
        $lines=$g['lines'];usort($lines,fn($a,$b)=>(int)$a['ORDRE']<=>(int)$b['ORDRE']);
        $lines=array_map(fn($r,$i)=>self::line($r,$id,$i+1),$lines,array_keys($lines));
        self::check((bool)$lines,'TRANSFER_NO_LINES');
        $rect=[];
        foreach($g['rectifies'] as $r){
            $parent=$rectified[$r['UUID_FACTURA_RECTIFICADA']]??null;
            if($preserveRemainder){
                self::check($parent!==null&&$parent['source_id']!==$id&&$parent['historical']===true&&($parent['eligible']??false)
                    &&($parent['nif']??null)===$f['BILLING_NIF_CIF']&&($parent['issuer']??null)===$f['EMISSOR_NIF']
                    &&$r['UUID_FACTURA_RECTIFICATIVA']===$f['UUID_FACTURA']&&array_key_exists('DETAILS',$r),'TRANSFER_RECTIFICATION_PARENT');
                $x=['invoice'=>$parent['source_id'],'mode'=>$r['MODE_RECTIFICACIO'],'reason'=>$r['MOTIU'],
                    'details'=>$r['DETAILS'],'parent_source_digest'=>$parent['source_digest'],
                    'parent_number'=>$parent['number'],'parent_total'=>$parent['total']];
                if($structuredRectification&&is_string($x['details'])&&preg_match('/^\s*[{]/',$x['details'])){
                    $x['details_policy']=MigrationDocumentPlan::HISTORICAL_RECTIFICATION_DETAILS;
                    $x['rectifier_invoice']=$id;
                }
                self::check(MigrationDocumentPlan::historicalRectification($x),'TRANSFER_RECTIFICATION_METADATA');
                self::check(!in_array($x['invoice'],array_column($rect,'invoice'),true),'TRANSFER_RECTIFICATION_DUP_PARENT');
                $rect[]=$x;
            }else{
                self::check($parent!==null&&$parent['source_id']!==$id&&$parent['historical']===true&&in_array($r['MODE_RECTIFICACIO'],['I','S'],true)
                    &&is_string($r['MOTIU'])&&trim($r['MOTIU'])!==''&&($r['DETAILS']??null)===null,'TRANSFER_RECTIFICATION_REVIEW');
                $rect[]=['invoice'=>$parent['source_id'],'mode'=>$r['MODE_RECTIFICACIO'],'reason'=>$r['MOTIU']];
            }
        }
        self::check((bool)$rect===str_starts_with($f['TIPUS_FACTURA'],'R'),'TRANSFER_RECTIFICATION_REVIEW');
        $decision=['approved'=>false,'entity'=>$source['entitat'],'students'=>array_values(array_map('intval',array_keys($students))),
            'family_members'=>array_values(array_map('intval',array_keys($byId))),'before'=>(int)$f['EMESA_ABANS_COBRAMENT'],
            'type'=>$f['TIPUS_FACTURA'],'issuer'=>['nif'=>$f['EMISSOR_NIF'],'name'=>$f['EMISSOR_NOM']],
            'country'=>$f['BILLING_PAIS'],'totals'=>self::totals($f),'lines'=>$lines,'rectifies'=>$rect];
        if($allowAlias)$decision['legacy_alias']=D17::metadata($source,$f);
        sort($decision['students'],SORT_NUMERIC);sort($decision['family_members'],SORT_NUMERIC);
        if($references)$decision['relation_references']=$references;
        if($historicalLinks&&$historicalMembers){
            ksort($historicalMembers,SORT_NUMERIC);$decision['member_policy']=MigrationDocumentPlan::HISTORICAL_MEMBER_POLICY;
            $decision['historical_members']=array_values($historicalMembers);
            // Preserve a deterministic order for the pinned, exact edges.
            ksort($students,SORT_NUMERIC);
        }
        if($preserveRemainder&&$f['DESCRIPCIO_OPERACIO']!==null)$decision['operation_description']=$f['DESCRIPCIO_OPERACIO'];
        if(!$recordOnly)self::check(count($g['documents'])<=1,'TRANSFER_MULTIPLE_DOCUMENTS_REVIEW');
        if(!$recordOnly&&$g['documents']){
            $doc=$g['documents'][0];$root=realpath($vault);$path=$root?realpath($root.'/'.$doc['PATH_FITXER']):false;
            self::check($doc['ESTAT']==='ARCHIVED'&&MigrationInitialSource::hex($doc['HASH_FITXER'])&&$root&&$path
                &&str_starts_with($path,$root.'/')&&is_file($path)&&filesize($path)>0&&hash_equals($doc['HASH_FITXER'],hash_file('sha256',$path)),'TRANSFER_ARCHIVE_REVIEW');
            $decision['document']=['type'=>$doc['TIPUS'],'path'=>$doc['PATH_FITXER'],'hash'=>$doc['HASH_FITXER'],'status'=>'ARCHIVED'];
        }
        // Run exactly the canonical payload builder as a pure validation.
        $payload=prodInvoice($source,$decision,array_values($students),$recordOnly);
        $p=prodHistoricalPayload($payload);
        self::check($p['series']===$f['TIPUS_SERIE']&&$p['year']===(int)$f['ANY_FACT']&&$p['num_seq']===(int)$f['NUM_SEQ'],'TRANSFER_NUMBER');
        return ['kind'=>'INVOICE','invoice'=>$id,'source_digest'=>MigrationInitialSource::invoice($source),
            'member_digests'=>self::memberDigests($members,$memberColumns),'decision'=>$decision]+($recordOnly?['record_policy'=>MigrationDocumentPlan::RECORD_POLICY]:[]);
    }
    static function bridgeMethod(array $bridge,array $source,bool $preserveReferences):array{
        $method=$bridge['FORMA_PAGAMENT']??null;$fromOriginal=false;
        if($preserveReferences&&(!is_string($method)||$method==='')){
            $method=MigrationDocumentPlan::originalMethod($source);$fromOriginal=$method!==null;
        }
        return [$method,$fromOriginal];
    }
    // Private per-record review data. Never copy these observations to a
    // fiscal payload or print them in the aggregate report.
    static function remainderReview(array $f,?array $source,array $g,array $members,array $bridges,array $parents):array{
        $out=['dev_id'=>(int)$f['ID'],'source_id'=>isset($source['id'])?(int)$source['id']:null];
        if($source!==null){
            $out['original_fields']=[];
            foreach(['num'=>'NUM_VISIBLE','data'=>'DATA_EMISSIO','import'=>'TOTAL'] as $s=>$d){
                $a=$source[$s]??null;$b=$f[$d]??null;$equal=self::equal($a,$b);
                if($s==='data'&&MigrationPreparation::date($a)&&$b===$a.' 00:00:00')$equal=true;
                if($s==='import'&&preg_match('/^-?[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$a)
                    &&preg_match('/^-?[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$b))$equal=cents($a)===cents($b);
                if(!$equal)$out['original_fields'][$s]=['gestio'=>$a,'dev'=>$b];
            }
            $family=(int)$source['factura_relacionada'];$out['family']=$family;$out['members']=count($members);
            $out['different_links']=[];
            foreach($g['links'] as $l)if((int)$l['FACTURA_RELACIONADA']!==$family)$out['different_links'][]=[
                'source_type'=>$l['SOURCE_TYPE'],'source_id'=>$l['SOURCE_ID'],'family'=>$l['FACTURA_RELACIONADA'],'idpag'=>$l['IDPAG']];
            $out['bridges']=array_map(fn($b)=>['family'=>$b['FACTURA_RELACIONADA'],'method_present'=>is_string($b['FORMA_PAGAMENT'])&&$b['FORMA_PAGAMENT']!==''],$bridges);
        }
        $out['rectifications']=[];
        foreach($g['rectifies'] as $r){
            $details=$r['DETAILS']??null;$p=$parents[$r['UUID_FACTURA_RECTIFICADA']]??null;
            $out['rectifications'][]=['parent_source_id'=>$p['source_id']??null,'mode_canonical'=>in_array($r['MODE_RECTIFICACIO'],['DIFERENCIES','SUBSTITUCIO'],true),
                'detail_kind'=>$details===null?'ABSENT':(is_string($details)&&preg_match('/^\s*[\[{]/',$details)?'STRUCTURED':'TEXT'),
                'detail_bytes'=>is_string($details)?strlen($details):null,'detail_preservable'=>MigrationDocumentPlan::historicalRectificationDetail($details)];
        }
        return $out;
    }
    static function stepInvoices(PDO $dev,PDO $gest,PDO $web,array $page,array $memberColumns,string $vault,bool $recordOnly=false,bool $preserveReferences=false,bool $preserveRemainder=false,bool $structuredRectification=false,bool $historicalMembers=false):array {
        return self::stepInvoicesInternal($dev,$gest,$web,$page,$memberColumns,$vault,$recordOnly,$preserveReferences,$preserveRemainder,$structuredRectification,$historicalMembers,false);
    }
    static function stepAliasInvoices(PDO $dev,PDO $gest,PDO $web,array $page,array $memberColumns,string $vault):array {
        return self::stepInvoicesInternal($dev,$gest,$web,$page,$memberColumns,$vault,true,true,true,true,true,true);
    }
    private static function stepInvoicesInternal(PDO $dev,PDO $gest,PDO $web,array $page,array $memberColumns,string $vault,bool $recordOnly,bool $preserveReferences,bool $preserveRemainder,bool $structuredRectification,bool $historicalMembers,bool $allowAlias):array {
        $uuids=array_column($page,'UUID_FACTURA');$bridges=self::group(self::select($web,'fact_rels','SIF_UUID_FACTURA',$uuids),'SIF_UUID_FACTURA');$claims=self::group(self::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$uuids),'UUID_FACTURA');
        $sources=array_column(self::select($gest,'factures','id',array_column(array_merge(...array_values($claims?:[[]])),'SOURCE_ID')),null,'id');
        $historicalLinks=self::group(array_values(array_filter(self::select($dev,'fact_rels','SOURCE_ID',array_keys($sources)),fn($r)=>$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES')),'SOURCE_ID');
        $families=array_values(array_filter(array_unique(array_column($sources,'factura_relacionada')),fn($n)=>(int)$n>0));
        $members=self::group(self::select($gest,'inscripcions','FACTURA_RELACIONADA',$families),'FACTURA_RELACIONADA');
        $graphs=[];
        foreach(['lines'=>'factura_linia','links'=>'fact_rels','documents'=>'factura_documents','native_records'=>'factura_registres','queue'=>'fiscal_queue'] as $k=>$t)
            $graphs[$k]=self::group(self::select($dev,$t,'UUID_FACTURA',$uuids),'UUID_FACTURA');
        $linkedGestio=[];$linkedWeb=[];
        if($historicalMembers){
            $ids=[];foreach($graphs['links'] as $links)foreach($links as $l)if($l['SOURCE_TYPE']==='INSCRIPCIO'
                &&preg_match('/^[1-9][0-9]{0,17}$/D',(string)$l['SOURCE_ID'])===1)$ids[]=self::id($l['SOURCE_ID']);
            $linkedGestio=array_column(self::select($gest,'inscripcions','ID',$ids),null,'ID');
            $linkedWeb=array_column(self::select($web,'inscripcions','ID',$ids),null,'ID');
        }
        $rects=self::select($dev,'factura_rectificacio','UUID_FACTURA_RECTIFICATIVA',$uuids);
        $graphs['rectifies']=self::group($rects,'UUID_FACTURA_RECTIFICATIVA');
        $parents=array_unique(array_column($rects,'UUID_FACTURA_RECTIFICADA'));
        $pc=self::group(self::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$parents),'UUID_FACTURA');
        $pf=array_column(self::select($dev,'factura','UUID_FACTURA',$parents),null,'UUID_FACTURA');$pmap=[];
        $ps=array_column(self::select($gest,'factures','id',array_column(array_merge(...array_values($pc?:[[]])),'SOURCE_ID')),null,'id');
        foreach($pc as $uuid=>$c)if(count($c)===1&&isset($pf[$uuid],$ps[$c[0]['SOURCE_ID']])){
            $sf=$ps[$c[0]['SOURCE_ID']];$df=$pf[$uuid];
            $pmap[$uuid]=['source_id'=>(int)$c[0]['SOURCE_ID'],'historical'=>self::originalMatch($sf,$df)];
            if($preserveRemainder)$pmap[$uuid]+=['eligible'=>$c[0]['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'
                &&$c[0]['IDEMPOTENCY_KEY']===$df['IDEMPOTENCY_KEY']&&$df['ESTAT_FACTURA']==='HISTORICAL'
                &&$df['SOURCE_CHANNEL']==='MIGRACIO'&&$df['ESTAT_AEAT']==='NO_VERIFACTU',
                'nif'=>$df['BILLING_NIF_CIF'],'issuer'=>$df['EMISSOR_NIF'],'source_digest'=>MigrationInitialSource::invoice($sf),
                'number'=>$sf['num'],'total'=>(string)$sf['import']];
        }
        $out=[];
        foreach($page as $f){
            $uuid=$f['UUID_FACTURA'];$g=['claims'=>$claims[$uuid]??[]];
            foreach($graphs as $k=>$v)$g[$k]=$v[$uuid]??[];
            $source=count($g['claims'])===1?($sources[$g['claims'][0]['SOURCE_ID']]??null):null;
            $m=$members[$source['factura_relacionada']??'']??[];
            try{
                if($source!==null){$links=$historicalLinks[$source['id']]??[];self::check(count($links)===1&&$links[0]['UUID_FACTURA']===$uuid,'TRANSFER_AMBIGUOUS_ORIGINAL_LINK');}
                if($allowAlias){
                    // The original approved event must still exist in live DEV.
                    $g['alias_evidence']=self::read($dev,"SELECT * FROM operational_event WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? AND OPERATION_TYPE='HISTORICAL_ALIAS_IMPORT' AND REASON_CODE='APPROVED_LEGACY_ALIAS' ORDER BY ID",[$uuid,(string)($source['id']??'')]);
                    self::check(count($g['alias_evidence'])===1,'D17_EVIDENCE');
                }
                $entry=self::invoice($f,$g,$source,$m,$memberColumns,$pmap,$vault,$recordOnly,$preserveReferences,$preserveRemainder,$structuredRectification,$historicalMembers,$linkedGestio,$linkedWeb,$allowAlias);
                // The fingerprint covers the complete selected graph and the
                // original material, not only count, timestamp or invoice amount.
                $graph=$g;if($recordOnly)unset($graph['documents']);
                $digest=self::hash([$entry,$uuid,$f,$graph,$m,array_intersect_key($pmap,array_fill_keys(array_column($g['rectifies'],'UUID_FACTURA_RECTIFICADA'),true))]);
                $out[]=['key'=>'INVOICE:'.$entry['invoice'],'dev_digest'=>$digest,'source_digest'=>$entry['source_digest'],'entry'=>$entry,'status'=>'CANDIDATE_REVIEW'];
                // WEB uses the newly created PROD UUID, never the DEV one.
                $b=$bridges[$uuid]??[];
                [$method,$methodSource]=count($b)===1?self::bridgeMethod($b[0],$source,$preserveReferences):[null,false];
                $optional=$structuredRectification&&count($b)===1?MigrationDocumentPlan::optionalBridgeMethod($b[0],$source):null;
                $exact=count($b)===1&&(int)$source['factura_relacionada']>0&&(int)$b[0]['FACTURA_RELACIONADA']===(int)$source['factura_relacionada']
                    &&is_string($b[0]['TIPUS_DOCUMENT'])&&$b[0]['TIPUS_DOCUMENT']!=='';
                if($exact&&($structuredRectification?$optional!==null:($m&&is_string($method)&&$method!==''))){
                    $decision=['approved'=>false,'family'=>(int)$source['factura_relacionada'],'document'=>$b[0]['TIPUS_DOCUMENT']];
                    if($allowAlias)$decision['legacy_alias']=$entry['decision']['legacy_alias'];
                    if($structuredRectification)$decision+=$optional+['bridge_policy'=>MigrationDocumentPlan::HISTORICAL_BRIDGE_POLICY,'member_count'=>count($m),'member_ids'=>$entry['decision']['family_members']];
                    else $decision+=['method'=>$method]+($methodSource?['method_source'=>'GESTIO_FACTURES']:[]);
                    $be=['kind'=>'BRIDGE','invoice'=>$entry['invoice'],'source_digest'=>$entry['source_digest'],'member_digests'=>$entry['member_digests'],
                        'decision'=>$decision]+($recordOnly?['record_policy'=>MigrationDocumentPlan::RECORD_POLICY]:[]);
                    $out[]=['key'=>'BRIDGE:'.$entry['invoice'],'dev_digest'=>self::hash([$be,$digest,$b]),'source_digest'=>$be['source_digest'],'entry'=>$be,'status'=>'CANDIDATE_REVIEW'];
                }elseif($b)$out[]=['key'=>'DEV_BRIDGE:'.$f['ID'],'status'=>'TRANSFER_BRIDGE_REVIEW']
                    +($preserveRemainder?['review'=>self::remainderReview($f,$source,$g,$m,$b,$pmap)]:[]);

            }catch(DomainException|Prisma\Sif\Exception\SifException $e){
                $out[]=['key'=>'DEV_INVOICE:'.$f['ID'],'status'=>self::reason($e)]
                    +($preserveRemainder?['review'=>self::remainderReview($f,$source,$g,$m,$bridges[$uuid]??[],$pmap)]:[]);
            }
        }
        return $out;
    }
    static function reason(Throwable $e):string {
        return preg_match('/^[A-Z][A-Z0-9_]{2,100}$/D',$e->getMessage())===1?$e->getMessage():'TRANSFER_CANONICAL_VALIDATION_REVIEW';
    }
    /** A payment is never inferred from an invoice, E_FACT, status or a TEST
     * Redsys receipt. Only the canonical MIG3 charge with a unique original
     * reviewed evidence journal and complete external roots is a candidate. */
    static function charge(array $p,array $journal,array $alloc,array $roots,array $docs,array $lines,array $students,array $memberColumns):array {
        self::check(($p['SOURCE_CHANNEL']??null)==='MIGRATION'&&($p['TIPUS_MOVIMENT']??null)==='CHARGE'
            &&($p['ESTAT']??null)==='CONFIRMED'&&preg_match('~^MIG3\|CHARGE\|([a-zA-Z0-9._/-]{1,64})$~D',(string)$p['IDEMPOTENCY_KEY'],$m)===1,'EXCLUDED_NON_HISTORICAL_PAYMENT');
        $ref=$m[1];$key=hash('sha256','CHARGE|'.$ref);
        self::check(count($journal)===1&&$journal[0]['job_key']===$key&&$journal[0]['job_type']==='CHARGE'
            &&MigrationInitialSource::hex($journal[0]['evidence']??null)&&$p['NOTES']==='Historical evidence '.$journal[0]['evidence'],'TRANSFER_PAYMENT_EVIDENCE');
        $idpag=self::id($p['IDPAG']);$method=$p['METODE'];
        self::check(($method==='REDSYS'&&$p['DS_ORDER']===$ref)||($method==='TRANSFERENCIA'&&$p['REFERENCIA_BANCARIA']===$ref),'TRANSFER_PAYMENT_REFERENCE');
        $amount=cents($p['IMPORT']);self::check($amount>0,'TRANSFER_PAYMENT_AMOUNT');
        $allocs=[];foreach($alloc as $a){
            $u=$a['UUID_FACTURA'];$d=$docs[$u]??null;
            self::check($d!==null&&$d['historical']===true&&$a['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'&&!isset($allocs[$u])&&cents($a['IMPORT_ASSIGNAT'])>0,'TRANSFER_PAYMENT_ALLOCATION');
            $allocs[$u]=cents($a['IMPORT_ASSIGNAT']);
        }
        $parts=[];$tot=[];$used=[];
        usort($roots,fn($a,$b)=>strcmp($a['IDEMPOTENCY_KEY'],$b['IDEMPOTENCY_KEY']));
        foreach($roots as $r){
            $u=$r['UUID_FACTURA'];$d=$docs[$u]??null;$l=$lines[$r['ID_FACTURA_LINIA']]??null;$s=$students[$r['ID_INSC_DESTI']]??null;
            self::check($r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['UUID_PAYMENT']===$p['UUID_PAYMENT']
                &&$r['CURRENCY']==='EUR'&&$d!==null&&$l!==null&&$l['UUID_FACTURA']===$u&&$s!==null
                &&(int)$s['IDPAG']===$idpag&&(int)$s['FACTURA_RELACIONADA']===$d['family']
                &&str_starts_with($r['IDEMPOTENCY_KEY'],$p['IDEMPOTENCY_KEY'].'|ROOT|')&&cents($r['IMPORT'])>0,'TRANSFER_PAYMENT_ROOT');
            $tot[$u]=($tot[$u]??0)+cents($r['IMPORT']);$used[$s['ID']]=$s;
            $parts[]=['invoice'=>$d['source_id'],'line'=>(int)$l['ORDRE'],'student'=>(int)$s['ID'],'amount'=>$r['IMPORT']];
        }
        // Root order determines stable idempotency keys at the destination.
        usort($roots,fn($a,$b)=>(int)substr(strrchr($a['IDEMPOTENCY_KEY'],'|'),1)<=>(int)substr(strrchr($b['IDEMPOTENCY_KEY'],'|'),1));
        $by=[];foreach($parts as $i=>$part)$by[$part['invoice'].'|'.$part['line'].'|'.$part['student'].'|'.$part['amount']][]=$part;
        $parts=[];
        foreach($roots as $i=>$r){
            self::check($r['IDEMPOTENCY_KEY']===$p['IDEMPOTENCY_KEY'].'|ROOT|'.$i,'TRANSFER_PAYMENT_ROOT_ORDER');
            $d=$docs[$r['UUID_FACTURA']];$l=$lines[$r['ID_FACTURA_LINIA']];$k=$d['source_id'].'|'.$l['ORDRE'].'|'.$r['ID_INSC_DESTI'].'|'.$r['IMPORT'];
            self::check(!empty($by[$k]),'TRANSFER_PAYMENT_ROOT');$parts[]=array_shift($by[$k]);
        }
        ksort($tot);ksort($allocs);
        self::check($parts&&$tot===$allocs&&array_sum($tot)===$amount,'TRANSFER_PAYMENT_TOTAL');
        $decision=['kind'=>'CHARGE','ref'=>$ref,'approved'=>false,'method'=>$method,'settled'=>true,'amount'=>$p['IMPORT'],
            'date'=>$p['DATA_MOVIMENT'],'idpag'=>$idpag,'parts'=>$parts];
        if(isset($decision['date'])){$date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$decision['date']);self::check($date!==false&&$date->format('Y-m-d H:i:s')===$decision['date'],'TRANSFER_PAYMENT_DATE');}
        prodEvent($decision);
        return ['kind'=>'EVENT','member_digests'=>self::memberDigests(array_values($used),$memberColumns),
            'invoice_digests'=>array_column(array_values(array_intersect_key($docs,$allocs)),'source_digest','source_id'),'decision'=>$decision,
            'original_evidence'=>$journal[0]['evidence']];
    }
    static function stepPayments(PDO $dev,PDO $gest,array $page,array $memberColumns):array {
        $uuids=array_column($page,'UUID_PAYMENT');
        $keys=[];foreach($page as $p)if(str_starts_with((string)$p['IDEMPOTENCY_KEY'],'MIG3|CHARGE|'))$keys[]=hash('sha256',substr($p['IDEMPOTENCY_KEY'],5));
        $journal=self::group(self::readKeys($dev,'prisma_migration_v3','job_key',$keys),'job_key');
        $alloc=self::group(self::select($dev,'payment_allocation','UUID_PAYMENT',$uuids),'UUID_PAYMENT');
        $roots=self::group(self::select($dev,'enrollment_fund_movement','UUID_PAYMENT',$uuids),'UUID_PAYMENT');
        $allAlloc=array_merge(...array_values($alloc?:[[]]));$allRoots=array_merge(...array_values($roots?:[[]]));
        $docUuids=array_unique(array_column($allAlloc,'UUID_FACTURA'));
        $claims=self::group(self::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$docUuids),'UUID_FACTURA');
        $f=array_column(self::select($dev,'factura','UUID_FACTURA',$docUuids),null,'UUID_FACTURA');
        $src=array_column(self::select($gest,'factures','id',array_column(array_merge(...array_values($claims?:[[]])),'SOURCE_ID')),null,'id');
        $docs=[];
        foreach($claims as $u=>$c)if(count($c)===1&&isset($src[$c[0]['SOURCE_ID']],$f[$u])){
            $s=$src[$c[0]['SOURCE_ID']];$docs[$u]=['source_id'=>(int)$s['id'],'family'=>(int)$s['factura_relacionada'],
                'source_digest'=>MigrationInitialSource::invoice($s),'historical'=>self::originalMatch($s,$f[$u])];
        }
        $ls=array_column(self::select($dev,'factura_linia','ID',array_column($allRoots,'ID_FACTURA_LINIA')),null,'ID');
        $students=array_column(self::select($gest,'inscripcions','ID',array_column($allRoots,'ID_INSC_DESTI')),null,'ID');
        $out=[];
        foreach($page as $p){
            try{
                $u=$p['UUID_PAYMENT'];$j=$journal[hash('sha256',substr((string)$p['IDEMPOTENCY_KEY'],5))]??[];$a=$alloc[$u]??[];$r=$roots[$u]??[];
                $entry=self::charge($p,$j,$a,$r,$docs,$ls,$students,$memberColumns);
                $finger=self::hash([$entry,$p,$j,$a,$r,array_intersect_key($docs,array_fill_keys(array_column($a,'UUID_FACTURA'),true)),array_intersect_key($ls,array_fill_keys(array_column($r,'ID_FACTURA_LINIA'),true))]);
                $out[]=['key'=>'EVENT:CHARGE:'.$entry['decision']['ref'],'source_digest'=>self::hash([$entry['member_digests'],$entry['invoice_digests']]),
                    'dev_digest'=>$finger,'entry'=>$entry,'status'=>'CANDIDATE_REVIEW'];
            }catch(DomainException|Prisma\Sif\Exception\SifException $e){$out[]=['key'=>'DEV_PAYMENT:'.$p['ID'],'status'=>self::reason($e)];}
        }
        return $out;
    }
    static function fund(array $r,array $journal,array $provenance,array $sources,array $students,array $memberColumns,array $documents,array $credits,array $payments,array $allocations,array $rectifications,array $invoiceLines):array {
        self::check(preg_match('~^MIG3\|(TRANSFER|EXIT|CREDIT|REFUND)\|([a-zA-Z0-9._/-]{1,64})\|FUND$~D',(string)$r['IDEMPOTENCY_KEY'],$m)===1,'ECONOMIC_SPECIALIST_REVIEW');
        [, $kind,$ref]=$m;$key=hash('sha256',$kind.'|'.$ref);
        self::check(count($journal)===1&&$journal[0]['job_key']===$key&&$journal[0]['job_type']===$kind&&MigrationInitialSource::hex($journal[0]['evidence']??null),'TRANSFER_FUND_EVIDENCE');
        $types=['TRANSFER'=>'INTERNAL_TRANSFER','EXIT'=>'NON_RETURN_EXIT','CREDIT'=>'CREDIT_CREATE','REFUND'=>'REFUND_EXIT'];
        self::check($r['MOVEMENT_TYPE']===$types[$kind]&&$r['CURRENCY']==='EUR'&&$r['CORRELATION_ID']==='MIG3-'.substr(hash('sha256','MIG3|'.$kind.'|'.$ref),0,40),'TRANSFER_FUND_ORIGIN');
        $origin=self::id($r['ID_INSC_ORIGEN']);$s=$students[$origin]??null;
        self::check($s!==null&&cents($r['IMPORT'])>0,'TRANSFER_FUND_MEMBER');
        $used=[$origin=>$s];$funds=[];$fundKeys=[];$originalEvidence=$journal[0]['evidence'];
        foreach($provenance as $v){
            $u=$v['UUID_SOURCE_MOVEMENT'];$p=$sources[$u]??null;
            self::check($p!==null&&$v['RELATION_TYPE']==='CONSUMES'&&(int)$p['ID_INSC_DESTI']===$origin&&$p['CURRENCY']==='EUR'
                &&in_array($p['MOVEMENT_TYPE'],['EXTERNAL_ALLOCATION','INTERNAL_TRANSFER'],true)
                &&preg_match('~^MIG3\|(?:CHARGE\|[a-zA-Z0-9._/-]{1,64}\|ROOT\|[0-9]+|TRANSFER\|[a-zA-Z0-9._/-]{1,64}\|FUND)$~D',$p['IDEMPOTENCY_KEY'])===1
                &&MigrationInitialSource::hex($p['parent_evidence']??null)&&(int)$p['ID']<(int)$r['ID']&&!isset($funds[$u])&&cents($v['IMPORT'])>0&&cents($v['IMPORT'])<=cents($p['IMPORT']),'TRANSFER_FUND_PROVENANCE');
            $funds[$u]=cents($v['IMPORT']);$fundKeys[$u]=['key'=>$p['IDEMPOTENCY_KEY'],'amount_cents'=>cents($p['IMPORT']),
                'type'=>$p['MOVEMENT_TYPE'],'student'=>$origin,'evidence'=>$p['parent_evidence']];
        }
        self::check(array_sum($funds)===cents($r['IMPORT'])&&$funds,'TRANSFER_FUND_TOTAL');
        $decision=['kind'=>$kind,'ref'=>$ref,'approved'=>false,'origin'=>$origin,'amount'=>$r['IMPORT'],'funds'=>$funds];
        $invoiceDigests=[];
        $doc=static function(?string $u)use($documents,&$invoiceDigests):array{
            $d=$documents[$u??'']??null;self::check($d!==null&&$d['historical']===true,'TRANSFER_FUND_DOCUMENT');
            $invoiceDigests[$d['source_id']]=$d['source_digest'];return $d;
        };
        if($kind==='TRANSFER'){
            $target=self::id($r['ID_INSC_DESTI']);$t=$students[$target]??null;
            self::check($t!==null&&$s['DNI']!==''&&$s['DNI']===$t['DNI']&&$target!==$origin,'TRANSFER_FUND_MEMBER');
            $decision['target']=$target;$used[$target]=$t;
        }elseif($kind==='CREDIT'){
            $c=$credits[$r['UUID_CREDIT']]??null;
            self::check($c!==null&&$c['SOURCE_TYPE']==='INSCRIPCIO'&&(int)$c['SOURCE_ID']===$origin&&cents($c['IMPORT_ORIGINAL'])===cents($r['IMPORT'])
                &&cents($c['IMPORT_DISPONIBLE'])===cents($c['IMPORT_ORIGINAL'])&&$c['ESTAT']==='ACTIVE','TRANSFER_CREDIT_CONSUMED_REVIEW');
            $orig=$doc($c['UUID_FACTURA_ORIGEN']);$rect=$doc($c['UUID_FACTURA_RECTIFICATIVA']);
            self::check($orig['family']===(int)$s['FACTURA_RELACIONADA']&&$c['HOLDER_NIF_CIF']===$orig['nif']&&$r['UUID_FACTURA']===$c['UUID_FACTURA_ORIGEN'],'TRANSFER_CREDIT_OWNER');
            $decision+=['original'=>$orig['source_id'],'rectifier'=>$rect['source_id'],'holder'=>self::fields($c,['holder_name'=>'HOLDER_NOM_RAO','holder_type'=>'HOLDER_TYPE','holder_nif_cif'=>'HOLDER_NIF_CIF','holder_id'=>'HOLDER_ID'])];
        }elseif($kind==='REFUND'){
            $p=$payments[$r['UUID_PAYMENT']]??null;$a=$allocations[$r['UUID_PAYMENT']]??[];$rect=$doc($r['UUID_FACTURA']);
            $rr=$rectifications[$r['UUID_FACTURA']]??[];$ll=$invoiceLines[$r['UUID_FACTURA']]??[];
            self::check($p!==null&&$p['SOURCE_CHANNEL']==='MIGRATION'&&$p['TIPUS_MOVIMENT']==='REFUND'&&$p['ESTAT']==='CONFIRMED'
                &&$p['IDEMPOTENCY_KEY']==='MIG3|REFUND|'.$ref&&$p['NOTES']==='Historical evidence '.$originalEvidence
                &&cents($p['IMPORT'])===cents($r['IMPORT'])&&(int)$p['IDPAG']===(int)$s['IDPAG']
                &&count($a)===1&&$a[0]['UUID_FACTURA']===$r['UUID_FACTURA']&&$a[0]['TIPUS_ASSIGNACIO']==='REFUND'
                &&cents($a[0]['IMPORT_ASSIGNAT'])===cents($r['IMPORT'])&&count($rr)===1&&count($ll)===1,'TRANSFER_REFUND_SPECIALIST_REVIEW');
            $orig=$doc($rr[0]['UUID_FACTURA_RECTIFICADA']);
            self::check($orig['family']===(int)$s['FACTURA_RELACIONADA']&&$orig['nif']===$rect['nif']
                &&(($p['METODE']==='REDSYS'&&$p['DS_ORDER']===$ref)||($p['METODE']==='TRANSFERENCIA'&&$p['REFERENCIA_BANCARIA']===$ref)),'TRANSFER_REFUND_OWNER');
            $decision+=['original'=>$orig['source_id'],'rectifier'=>$rect['source_id'],'beneficiary'=>$orig['nif'],'method'=>$p['METODE'],
                'settled'=>true,'date'=>$p['DATA_MOVIMENT'],'idpag'=>(int)$p['IDPAG'],
                'parts'=>[['invoice'=>$rect['source_id'],'line'=>(int)$ll[0]['ORDRE'],'student'=>$origin,'amount'=>$r['IMPORT']]]];
        }
        if(isset($decision['date'])){$date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$decision['date']);self::check($date!==false&&$date->format('Y-m-d H:i:s')===$decision['date'],'TRANSFER_PAYMENT_DATE');}
        prodEvent($decision);
        return ['kind'=>'EVENT','member_digests'=>self::memberDigests(array_values($used),$memberColumns),'invoice_digests'=>$invoiceDigests,
            'decision'=>$decision,'fund_keys'=>$fundKeys,'original_evidence'=>$originalEvidence];
    }
    static function stepFunds(PDO $dev,PDO $gest,array $page,array $memberColumns):array {
        $candidates=array_values(array_filter($page,fn($r)=>preg_match('~^MIG3\|(TRANSFER|EXIT|CREDIT|REFUND)\|[a-zA-Z0-9._/-]{1,64}\|FUND$~D',(string)$r['IDEMPOTENCY_KEY'])===1));
        $ids=array_column($candidates,'UUID_MOVEMENT');
        $prov=self::group(self::select($dev,'enrollment_fund_movement_provenance','UUID_MOVEMENT',$ids),'UUID_MOVEMENT');
        $sources=array_column(self::select($dev,'enrollment_fund_movement','UUID_MOVEMENT',array_column(array_merge(...array_values($prov?:[[]])),'UUID_SOURCE_MOVEMENT')),null,'UUID_MOVEMENT');
        $parentKeys=[];
        foreach($sources as $u=>$p)if(preg_match('~^MIG3\|(CHARGE|TRANSFER)\|([a-zA-Z0-9._/-]{1,64})\|(?:ROOT\|[0-9]+|FUND)$~D',$p['IDEMPOTENCY_KEY'],$m)===1)
            $parentKeys[$u]=['key'=>hash('sha256',$m[1].'|'.$m[2]),'kind'=>$m[1]];
        $parentLedger=self::group(self::readKeys($dev,'prisma_migration_v3','job_key',array_column($parentKeys,'key')),'job_key');
        foreach($parentKeys as $u=>$k){$rows=$parentLedger[$k['key']]??[];if(count($rows)===1&&$rows[0]['job_type']===$k['kind'])$sources[$u]['parent_evidence']=$rows[0]['evidence'];}

        $keys=[];foreach($candidates as $r)$keys[]=hash('sha256',substr($r['IDEMPOTENCY_KEY'],5,-5));
        $ledger=self::group(self::readKeys($dev,'prisma_migration_v3','job_key',$keys),'job_key');
        $students=array_column(self::select($gest,'inscripcions','ID',array_filter([...array_column($candidates,'ID_INSC_ORIGEN'),...array_column($candidates,'ID_INSC_DESTI')])),null,'ID');
        $credits=array_column(self::select($dev,'credit_balance','UUID_CREDIT',array_filter(array_column($candidates,'UUID_CREDIT'))),null,'UUID_CREDIT');
        $payments=array_column(self::select($dev,'payment_transaction','UUID_PAYMENT',array_filter(array_column($candidates,'UUID_PAYMENT'))),null,'UUID_PAYMENT');
        $alloc=self::group(self::select($dev,'payment_allocation','UUID_PAYMENT',array_keys($payments)),'UUID_PAYMENT');
        $rects=self::group(self::select($dev,'factura_rectificacio','UUID_FACTURA_RECTIFICATIVA',array_filter(array_column($candidates,'UUID_FACTURA'))),'UUID_FACTURA_RECTIFICATIVA');
        $uuids=array_filter([...array_column($candidates,'UUID_FACTURA'),...array_column($credits,'UUID_FACTURA_ORIGEN'),...array_column($credits,'UUID_FACTURA_RECTIFICATIVA'),
            ...array_column(array_merge(...array_values($rects?:[[]])),'UUID_FACTURA_RECTIFICADA')]);
        $claims=self::group(self::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',$uuids),'UUID_FACTURA');
        $f=array_column(self::select($dev,'factura','UUID_FACTURA',$uuids),null,'UUID_FACTURA');
        $source=array_column(self::select($gest,'factures','id',array_column(array_merge(...array_values($claims?:[[]])),'SOURCE_ID')),null,'id');
        $docs=[];
        foreach($claims as $u=>$c)if(count($c)===1&&isset($source[$c[0]['SOURCE_ID']],$f[$u])){
            $s=$source[$c[0]['SOURCE_ID']];$docs[$u]=['source_id'=>(int)$s['id'],'family'=>(int)$s['factura_relacionada'],'nif'=>$s['cif'],
                'source_digest'=>MigrationInitialSource::invoice($s),'historical'=>self::originalMatch($s,$f[$u])];
        }
        $lines=self::group(self::select($dev,'factura_linia','UUID_FACTURA',array_filter(array_column($candidates,'UUID_FACTURA'))),'UUID_FACTURA');
        $out=[];
        foreach($page as $r){
            try{
                if($r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&str_starts_with((string)$r['IDEMPOTENCY_KEY'],'MIG3|CHARGE|')){
                    $out[]=['key'=>'DEV_FUND:'.$r['ID'],'status'=>'DEPENDENT_CHARGE_ROOT'];continue;
                }
                $j=$ledger[hash('sha256',substr((string)$r['IDEMPOTENCY_KEY'],5,-5))]??[];$v=$prov[$r['UUID_MOVEMENT']]??[];
                $entry=self::fund($r,$j,$v,$sources,$students,$memberColumns,$docs,$credits,$payments,$alloc,$rects,$lines);
                $finger=self::hash([$entry,$r,$j,$v,array_intersect_key($sources,array_fill_keys(array_column($v,'UUID_SOURCE_MOVEMENT'),true)),
                    $credits[$r['UUID_CREDIT']??'']??null,$payments[$r['UUID_PAYMENT']??'']??null,$alloc[$r['UUID_PAYMENT']??'']??[], $rects[$r['UUID_FACTURA']??'']??[], $lines[$r['UUID_FACTURA']??'']??[]]);
                $out[]=['key'=>'EVENT:'.$entry['decision']['kind'].':'.$entry['decision']['ref'],
                    'source_digest'=>self::hash([$entry['member_digests'],$entry['invoice_digests']]),'dev_digest'=>$finger,'entry'=>$entry,'status'=>'CANDIDATE_REVIEW'];
            }catch(DomainException|Prisma\Sif\Exception\SifException $e){$out[]=['key'=>'DEV_FUND:'.$r['ID'],'status'=>self::reason($e)];}
        }
        return $out;
    }
    // A ledger has no numeric ID; keys are explicitly selected, never interpolated.
    static function readKeys(PDO $d,string $table,string $field,array $keys):array {
        self::check($table==='prisma_migration_v3'&&$field==='job_key','TRANSFER_CATALOG');
        $out=[];foreach(array_chunk(array_values(array_unique($keys)),200) as $chunk){
            array_push($out,...self::read($d,'SELECT * FROM prisma_migration_v3 WHERE job_key IN ('.implode(',',array_fill(0,count($chunk),'?')).') ORDER BY job_key',$chunk));
        }return $out;
    }
    static function delta(?array $old,?array $new):string {
        if($new===null)return 'REMOVED_REVIEW';
        if($old===null)return 'NEW';
        return hash_equals($old['dev_digest'],$new['dev_digest'])&&hash_equals($old['source_digest'],$new['source_digest'])?'UNCHANGED':'CHANGED_REVIEW';
    }
    /** Only sealed, canonical record candidates; the resulting proof records
     * the graph validation, not PDF existence or a new fiscal issuance. */
    static function recordEntry(array $candidate):array {
        self::check(($candidate['status']??null)==='CANDIDATE_REVIEW','TRANSFER_RECORD_CANDIDATE');
        $entry=$candidate['entry'];
        self::check(($entry['decision']['approved']??null)===false&&!isset($entry['decision']['proof']),'TRANSFER_RECORD_CANDIDATE');
        $entry['decision']['approved']=true;
        $entry['dev_transfer']=['key'=>$candidate['key'],'dev_digest'=>$candidate['dev_digest'],'source_digest'=>$candidate['source_digest']];
        MigrationDocumentPlan::recordEvidence($entry);
        return $entry;
    }
    static function approve(array $candidate,array $a,string $evidence):array {
        self::check($candidate['status']==='CANDIDATE_REVIEW'&&($a['approved']??null)===true
            &&($a['key']??null)===$candidate['key']&&($a['dev_digest']??null)===$candidate['dev_digest']
            &&($a['source_digest']??null)===$candidate['source_digest']&&MigrationInitialSource::hex($a['proof']??null),'TRANSFER_APPROVAL_MISMATCH');
        $entry=$candidate['entry'];
        if(isset($entry['original_evidence']))self::check($entry['original_evidence']===$a['proof'],'TRANSFER_PAYMENT_EVIDENCE');
        $path=$evidence.'/'.$a['proof'];MigrationLiveAnalysis::sourceConfigPrivate($path);
        self::check(filesize($path)>0&&hash_equals($a['proof'],hash_file('sha256',$path)),'TRANSFER_PROOF_BYTES');
        $entry['decision']['approved']=true;$entry['decision']['proof']=$a['proof'];
        $entry['dev_transfer']=['key'=>$candidate['key'],'dev_digest'=>$candidate['dev_digest'],'source_digest'=>$candidate['source_digest']];
        return $entry;
    }
    static function stage(array $e):int {
        return $e['kind']==='INVOICE'?($e['decision']['type']==='F1'?0:1):($e['kind']==='BRIDGE'?2:(($e['decision']['kind']??null)==='CHARGE'?3:4));
    }
}
