<?php
declare(strict_types=1);
// Independent observer. Do not include an apply engine or call an import service.
require_once dirname(__DIR__).'/incremental-dev/panell/base.php';
require_once __DIR__.'/document-plan.php';
require_once dirname(__DIR__).'/produccio/jobs.php'; // pure manifest/payload validators only
use Prisma\Sif\Service\HistoricalLegacyAliasPolicy as D17;

final class FinalSifAudit
{
    const FORMAT='PROD_SIF_FINAL_RECONCILIATION_V1';
    const VERSION='20270101-D17-02';
    const PLAN_COUNT=7;
    const PAGE=250;
    const MAX_KEYS=200000;
    const KINDS=['INVOICE','BRIDGE','PENDING_ISSUE','PRICE','CHARGE','REFUND','TRANSFER','EXIT','CREDIT','CHANGE'];
    const MAP_SHA='15f6107b0a13402bf1204538756500d546f25256c34dfa635dd3b767417a507e';
    static function check(bool $ok,string $why):void{MigrationInitialSource::check($ok,$why);}
    static function hash(mixed $v):string{return MigrationInitialSource::hash($v);}
    static function read(PDO $d,string $sql,array $args=[]):array{
        self::check($d->inTransaction(),'AUDIT_TRANSACTION');
        // Strict existing observation policy, including no locking/file reads.
        MigrationLiveAnalysis::readSql($sql);
        $q=$d->prepare($sql);$q->execute($args);$r=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $r;
    }
    static function table(PDO $d,string $name):bool{
        return count(self::read($d,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'',[$name]))===1;
    }
    static function map(string $bytes):array{
        $map=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        self::check(is_array($map)&&self::hash($map)===self::MAP_SHA&&($map['inscripcions']['pk']??null)===['ID'],'AUDIT_MAP');
        return $map['inscripcions'];
    }
    static function artifact(string $dir,string $h,int $max=16777216,bool $json=true):array|string{
        self::check(MigrationInitialSource::hex($h),'AUDIT_ARTIFACT_HASH');
        $p=$dir.'/'.$h;
        self::check(is_file($p)&&!is_link($p)&&realpath($p)===$p
            &&filesize($p)>0&&filesize($p)<=$max,'AUDIT_ARTIFACT_MISSING');
        $bytes=file_get_contents($p);
        self::check(is_string($bytes)&&hash_equals($h,hash('sha256',$bytes)),'AUDIT_ARTIFACT_CHANGED');
        if(!$json)return $bytes;
        $a=json_decode($bytes,true,128,JSON_THROW_ON_ERROR);self::check(is_array($a),'AUDIT_ARTIFACT_JSON');return $a;
    }
    /** The currently agreed seven-plan chain. A prefix is useful as an interim
     * observation, never a final reconciliation. No plan is edited here. */
    static function plans(string $dir,array $hashes,string $snapshot,string $server):array{
        self::check(array_is_list($hashes)&&count($hashes)>=1&&count($hashes)<=self::PLAN_COUNT
            &&count(array_unique($hashes))===count($hashes),'AUDIT_PLANS');
        $out=[];$manifests=[];$previous=['supplement_of','supplement_previous','supplement_remainder','supplement_structured','supplement_historical','supplement_aliases_of'];
        foreach($hashes as $i=>$h){
            $p=self::artifact($dir,$h);MigrationDocumentPlan::validate($p,$snapshot,$server);
            self::check(($p['baseline']??null)===($i?$hashes[0]:null),'AUDIT_PLAN_BASELINE');
            foreach($previous as $n=>$field)self::check(($p[$field]??null)===($i>$n?$hashes[$n]:null),'AUDIT_PLAN_CHAIN');
            self::check(is_array($p['counts']??null)&&array_is_list($p['counts'])&&count($p['counts'])===6
                &&!array_filter($p['counts'],fn($n)=>!is_int($n)||$n<0),'AUDIT_PLAN_COUNTS');
            foreach($p['manifests'] as $m){
                self::check(!isset($manifests[$m]),'AUDIT_MANIFEST_OVERLAP');$manifests[$m]=true;
                $out[]=['plan'=>$i,'hash'=>$m];
            }
            $plans[$i]=['hash'=>$h,'count'=>array_sum($p['counts']),'counts'=>$p['counts'],'manifests'=>count($p['manifests'])];
        }
        self::check(count($out)>0&&count($out)<=self::MAX_KEYS&&array_sum(array_column($plans,'count'))<=self::MAX_KEYS,'AUDIT_PLAN_CAPACITY');
        return [$plans,$out];
    }
    static function ledgerIdentity(array $e):array{
        $a=$e['decision'];$kind=$e['kind'];
        $type=$kind==='EVENT'?$a['kind']:$kind;
        self::check(in_array($type,self::KINDS,true),'AUDIT_JOB_TYPE');
        $role=in_array($type,['BRIDGE','PRICE','CHANGE'],true)?'web':'factures';
        $key=$kind==='EVENT'?hash('sha256',$type.'|'.$a['ref']):self::hash(['production',$kind,$e['invoice']??$a['idpag']??$a['ref']]);
        $proof=isset($e['record_policy'])?MigrationDocumentPlan::recordEvidence($e)['entry_digest']:($kind==='EVENT'?$a['proof']:null);
        return [$role,$key,$type,$proof];
    }
    static function ledgerMatches(array $rows,string $type,?string $proof):bool{
        return count($rows)===1&&$rows[0]['job_type']===$type&&MigrationInitialSource::hex($rows[0]['body_hash']??null)
            &&MigrationInitialSource::hex($rows[0]['plan_hash']??null)&&($rows[0]['evidence']??null)===$proof;
    }
    static function groups(array $rows,string $col):array{
        $out=[];foreach($rows as $r)$out[(string)$r[$col]][]=$r;return $out;
    }
    static function in(PDO $d,string $prefix,array $ids,string $suffix='',array $first=[]):array{
        $ids=array_values(array_unique($ids));$out=[];
        foreach(array_chunk($ids,500) as $set){
            $q=implode(',',array_fill(0,count($set),'?'));
            array_push($out,...self::read($d,$prefix.' ('.$q.')'.$suffix,[...$first,...$set]));
        }
        return $out;
    }
    static function page(PDO $d,string $table,string $field,string $after,string $cols='*'):array{
        // Call sites below are fixed internal literals, not config or SQL input.
        return self::read($d,'SELECT '.$cols.' FROM '.ident($table).' WHERE '.ident($field).'>? ORDER BY '.ident($field).' LIMIT '.self::PAGE,[$after]);
    }
    static function same(mixed $actual,mixed $expected):bool{
        return $actual===null||$expected===null?$actual===$expected:(string)$actual===(string)$expected;
    }
    static function money(mixed $a,mixed $b):bool{
        try{return $a!==null&&$b!==null&&cents($a)===cents($b);}catch(DomainException){return false;}
    }
    static function fieldMatch(array $row,array $expect,array $money=[]):bool{
        foreach($expect as $k=>$v)if(!array_key_exists($k,$row)||!(in_array($k,$money,true)?($v===null?$row[$k]===null:self::money($row[$k],$v)):self::same($row[$k],$v)))return false;
        return true;
    }
    static function finding(array &$find,string $code,string|int $ref):void{
        // Only internal identifiers / hashes, never PII, SQL, proof contents or credentials.
        $ref=(string)$ref;
        self::check(preg_match('~^[A-Za-z0-9._:/|+-]{1,180}$~D',$ref)===1,'AUDIT_REFERENCE');
        $find[]=['code'=>$code,'ref'=>$ref];
    }
    static function coverage(PDO $d,array $ids):array{
        return self::groups(self::in($d,"SELECT h.SOURCE_ID AS AUDIT_SOURCE_ID,h.UUID_FACTURA AS CLAIM_UUID,h.IDEMPOTENCY_KEY AS CLAIM_KEY,f.* FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.SOURCE_ID IN",$ids,' ORDER BY h.SOURCE_ID,h.UUID_FACTURA'),'AUDIT_SOURCE_ID');
    }
    static function goodCoverage(array $rows,int $id):bool{
        return count($rows)===1&&($rows[0]['UUID_FACTURA']??null)!==null&&$rows[0]['CLAIM_UUID']===$rows[0]['UUID_FACTURA']
            &&$rows[0]['CLAIM_KEY']==='HISTORIC_WEB_FACTURES:'.$id&&$rows[0]['IDEMPOTENCY_KEY']===$rows[0]['CLAIM_KEY']
            &&$rows[0]['ESTAT_FACTURA']==='HISTORICAL'&&$rows[0]['ESTAT_AEAT']==='NO_VERIFACTU'&&$rows[0]['SOURCE_CHANNEL']==='MIGRACIO';
    }
    static function lineSum(array $lines):?int{
        if(!$lines)return null;
        try{$sum=0;foreach($lines as $l)$sum+=cents($l['TOTAL']);return $sum;}catch(DomainException){return null;}
    }
    static function headerMatches(array $f,array $p):bool{
        $b=$p['billing'];$t=$p['totals'];$i=$p['issuer']??[];
        return self::fieldMatch($f,['NUM_VISIBLE'=>$p['num_visible'],'TIPUS_SERIE'=>$p['series'],'ANY_FACT'=>$p['year'],'NUM_SEQ'=>$p['num_seq'],
            'TIPUS_FACTURA'=>$p['type'],'DATA_EMISSIO'=>$p['issue_date'],'DATA_OPERACIO'=>$p['operation_date'],
            'EMESA_ABANS_COBRAMENT'=>$p['emesa_abans_cobrament'],'E_FACT'=>$p['legacy_e_fact'],
            'EMISSOR_NIF'=>$i['nif']??null,'EMISSOR_NOM'=>$i['name']??null,'BILLING_NOM_RAO'=>$b['name'],'BILLING_NIF_CIF'=>$b['nif'],
            'BILLING_ADRECA'=>$b['address']??null,'BILLING_CP'=>$b['cp']??null,'BILLING_POBLACIO'=>$b['city']??null,
            'BILLING_PROVINCIA'=>$b['province']??null,'BILLING_PAIS'=>$b['country']??'ES','BILLING_EMAIL'=>$b['email']??null,
            'DESCRIPCIO_OPERACIO'=>$p['operation_description'],'IMPORT_BASE'=>$t['import_base'],'DESC_IMPORT'=>$t['discount']??'0.00',
            'BASE_IMPOSABLE'=>$t['taxable_base'],'IVA_REGIM'=>$t['iva_regim']??'EXEMPT','IVA_PCT'=>$t['iva_pct']??'0.00',
            'IVA_IMPORT'=>$t['iva_import']??'0.00','INVERSIO_SUBJECTE_PASSIU'=>$t['inversion_subjecte_passiu']??0,
            'CAUSA_EXEMPCIO_NO_SUBJECTA'=>$t['exemption_reason']??null,'RECARREC_EQUIVALENCIA_PCT'=>$t['rec_equivalence_pct']??null,
            'RECARREC_EQUIVALENCIA_IMPORT'=>$t['rec_equivalence_import']??null,'TOTAL'=>$t['total']],
            ['IMPORT_BASE','DESC_IMPORT','BASE_IMPOSABLE','IVA_PCT','IVA_IMPORT','RECARREC_EQUIVALENCIA_PCT','RECARREC_EQUIVALENCIA_IMPORT','TOTAL']);
        // Payment status/date are mutable projections; reconciled separately.
    }
    static function linesMatch(array $lines,array $expected):bool{
        if(count($lines)!==count($expected))return false;
        foreach($expected as $i=>$l){
            $r=$lines[$i];if(!self::fieldMatch($r,['ORDRE'=>$i+1,'CONCEPTE'=>$l['concept'],'DETALL'=>$l['detail']??null,
                'QUANTITAT'=>$l['quantity'],'PREU_UNITARI'=>$l['unit_price'],'IMPORT_BASE'=>$l['import_base']??$l['base'],
                'DESC_ORIGEN'=>$l['discount_origin']??null,'DESC_MODE'=>$l['discount_mode']??null,'DESC_ID'=>$l['discount_id']??null,
                'DESC_CODI_PROMO'=>$l['discount_code']??null,'DESC_PCT'=>$l['discount_pct']??null,'DESC_IMPORT'=>$l['discount_amount']??'0.00',
                'DESC_TEXT_VISIBLE'=>$l['discount_text']??null,'DESC_MOTIU_INTERN'=>$l['discount_internal_reason']??null,
                'BASE_IMPOSABLE'=>$l['taxable_base']??$l['base'],'IVA_REGIM'=>$l['iva_regim']??'EXEMPT','IVA_PCT'=>$l['iva_pct']??'0.00',
                'IVA_IMPORT'=>$l['iva_import']??'0.00','INVERSIO_SUBJECTE_PASSIU'=>$l['inversion_subjecte_passiu']??0,
                'CAUSA_EXEMPCIO_NO_SUBJECTA'=>$l['exemption_reason']??null,'RECARREC_EQUIVALENCIA_PCT'=>$l['rec_equivalence_pct']??null,
                'RECARREC_EQUIVALENCIA_IMPORT'=>$l['rec_equivalence_import']??null,'TOTAL'=>$l['total'],
                'SOURCE_TYPE'=>$l['source_type']??null,'SOURCE_ID'=>$l['source_id']??null],
                ['QUANTITAT','PREU_UNITARI','IMPORT_BASE','DESC_PCT','DESC_IMPORT','BASE_IMPOSABLE','IVA_PCT','IVA_IMPORT','RECARREC_EQUIVALENCIA_PCT','RECARREC_EQUIVALENCIA_IMPORT','TOTAL']))return false;
        }
        return true;
    }
    static function relationsMatch(array $actual,array $expected,array $lines):bool{
        if(count($actual)!==count($expected))return false;
        $byOrder=array_column($lines,'ID','ORDRE');
        foreach($expected as $r){
            $expect=['SOURCE_TYPE'=>$r['source_type'],'SOURCE_ID'=>$r['source_id']??null,'RELATION_TYPE'=>$r['relation_type']??'HISTORIC_LINK',
                'FACTURA_RELACIONADA'=>$r['factura_relacionada']??null,'IDPAG'=>$r['idpag']??null,'DS_ORDER'=>$r['ds_order']??null,
                'VISIBLE_ALUMNE'=>$r['visible_alumne']??0,'ID_FACTURA_LINIA'=>isset($r['line_order'])?($byOrder[$r['line_order']]??'MISSING'):null];
            $idx=null;foreach($actual as $k=>$a)if(self::fieldMatch($a,$expect)){$idx=$k;break;}
            if($idx===null)return false;unset($actual[$idx]);
        }
        return !$actual;
    }
    static function rectificationsMatch(array $actual,array $expected,array $coverage):bool{
        if(count($actual)!==count($expected))return false;
        foreach($expected as $r){
            $id=$r['invoice'];$parent=$coverage[$id]??[];
            if(!self::goodCoverage($parent,$id))return false;
            $expect=['UUID_FACTURA_RECTIFICADA'=>$parent[0]['UUID_FACTURA'],'MOTIU'=>$r['reason'],'MODE_RECTIFICACIO'=>$r['mode']];
            if(array_key_exists('details',$r))$expect['DETAILS']=$r['details'];
            $idx=null;foreach($actual as $k=>$a)if(self::fieldMatch($a,$expect)){$idx=$k;break;}
            if($idx===null)return false;unset($actual[$idx]);
        }
        return !$actual;
    }
    /** Plan material: exact original digest, canonical header/lines/relations,
     * rectification owner, bridge fields, pending register and economic proof.
     * Each chunk is bounded; never invoke prodJob(), doc() or verifyCommitted()
     * because those functions also use locking reads. */
    static function manifest(PDO $gest,PDO $web,PDO $sif,array $m,array $spec,string $dir,string $vault,array &$s,int $plan,bool $pendingTable):array{
        $find=[];$counts=[];$hashes=[];$ids=[];$students=[];$families=[];$ledger=['web'=>[],'factures'=>[]];$proofCache=[];$proofProblems=[];
        foreach($m['entries'] as $e){
            $a=$e['decision'];$key=MigrationDocumentPlan::key($e);
            self::check(!isset($s['documents'][$key])&&count($s['documents'])<self::MAX_KEYS,'AUDIT_DUPLICATE_DOCUMENT');
            MigrationDocumentPlan::pendingDisjoint($s['documents'],[$key=>true]);$s['documents'][$key]=true;
            $stage=MigrationDocumentPlan::stage($e);$s['plan_counts'][$plan][$stage]++;
            [$role,$job,$type,$proof]=self::ledgerIdentity($e);
            self::check(!isset($s['jobs'][$role][$job]),'AUDIT_DUPLICATE_JOB');$s['jobs'][$role][$job]=$type;
            $ledger[$role][]=$job;
            if(isset($e['invoice']))$ids[]=$e['invoice'];
            if(isset($a['owner_source_id']))$ids[]=$a['owner_source_id'];
            foreach($a['rectifies']??[] as $r)$ids[]=$r['invoice'];
            if($e['kind']==='EVENT'){
                foreach($a['parts']??[] as $p)$ids[]=$p['invoice'];
                foreach(['original','rectifier'] as $k)if(isset($a[$k]))$ids[]=$a[$k];
                foreach(['origin','target'] as $k)if(isset($a[$k]))$students[]=$a[$k];
                array_push($students,...array_column($a['parts']??[],'student'));
            }
            if($e['kind']==='PRICE')array_push($students,...array_column($a['members'],'student'));
            if($e['kind']==='PENDING_ISSUE')array_push($students,...array_column($a['members'],'id'));
            array_push($students,...($a['students']??[]),...($a['family_members']??[]),...array_keys($e['member_digests']??[]));
            // Verify content-addressed evidence, including direct imported proofs.
            $h=$a['proof'];
            try{
                if(!isset($proofCache[$h])){
                    $bytes=self::artifact($dir,$h,67108864,false);
                    $proofCache[$h]=isset($e['record_policy'])?json_decode($bytes,true,64,JSON_THROW_ON_ERROR):true;
                }
                if(isset($e['record_policy'])){
                    self::check(is_array($proofCache[$h]),'AUDIT_RECORD_PROOF');
                    MigrationDocumentPlan::recordProof($proofCache[$h],MigrationDocumentPlan::recordEvidence($e));
                }
            }catch(DomainException|JsonException $ex){$proofProblems[$key]=true;}
        }
        $original=self::groups(self::in($gest,'SELECT * FROM factures WHERE id IN',$ids,' ORDER BY id'),'id');
        foreach($original as $group)if((int)$group[0]['factura_relacionada']>0)$families[]=$group[0]['factura_relacionada'];
        $byFamily=self::groups(self::in($gest,'SELECT * FROM inscripcions WHERE FACTURA_RELACIONADA IN',$families,' ORDER BY ID'),'FACTURA_RELACIONADA');
        $member=self::groups(self::in($gest,'SELECT * FROM inscripcions WHERE ID IN',$students,' ORDER BY ID'),'ID');
        $webMember=self::groups(self::in($web,'SELECT * FROM inscripcions WHERE ID IN',$students,' ORDER BY ID'),'ID');
        $coverage=self::coverage($sif,$ids);$uuids=[];
        foreach($coverage as $group)foreach($group as $r)if($r['UUID_FACTURA']!==null)$uuids[]=$r['UUID_FACTURA'];
        $lines=self::groups(self::in($sif,'SELECT * FROM factura_linia WHERE UUID_FACTURA IN',$uuids,' ORDER BY UUID_FACTURA,ORDRE'),'UUID_FACTURA');
        $links=self::groups(self::in($sif,'SELECT * FROM fact_rels WHERE UUID_FACTURA IN',$uuids,' ORDER BY UUID_FACTURA,ID'),'UUID_FACTURA');
        $rects=self::groups(self::in($sif,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA IN',$uuids,' ORDER BY UUID_FACTURA_RECTIFICATIVA,ID'),'UUID_FACTURA_RECTIFICATIVA');
        $bridges=self::groups(self::in($web,'SELECT * FROM fact_rels WHERE SIF_UUID_FACTURA IN',$uuids,' ORDER BY SIF_UUID_FACTURA,ID'),'SIF_UUID_FACTURA');
        $pending=$pendingTable?self::groups(self::in($sif,'SELECT * FROM historical_pending_issue WHERE source_id IN',$ids,' ORDER BY source_id'),'source_id'):[];
        $journals=[];foreach(['web'=>$web,'factures'=>$sif] as $role=>$d)
            $journals[$role]=self::groups(self::in($d,'SELECT job_key,job_type,body_hash,plan_hash,evidence FROM prisma_migration_v3 WHERE job_key IN',$ledger[$role],' ORDER BY job_key'),'job_key');
        foreach($m['entries'] as $e){
            $a=$e['decision'];$key=MigrationDocumentPlan::key($e);$kind=$e['kind'];$start=count($find);
            if(isset($proofProblems[$key]))self::finding($find,'PLAN_PROOF_MISSING_OR_CHANGED',$key);
            [$role,$job,$type,$proof]=self::ledgerIdentity($e);$j=$journals[$role][$job]??[];
            if(!self::ledgerMatches($j,$type,$proof))self::finding($find,$j?'JOURNAL_MATERIAL_MISMATCH':'PLAN_JOB_NOT_COMMITTED',$key);
            $src=null;$id=$e['invoice']??null;$f=null;$uuid=null;$family=[];
            if($id!==null){
                $src=$original[$id][0]??null;
                if($src===null||count($original[$id]??[])!==1||MigrationInitialSource::invoice($src)!==$e['source_digest'])
                    self::finding($find,'PLAN_ORIGINAL_CHANGED',$key);
                $family=$src===null?[]:($byFamily[$src['factura_relacionada']]??[]);
                if($kind!=='PENDING_ISSUE'){
                    $cov=$coverage[$id]??[];
                    if(!self::goodCoverage($cov,$id))self::finding($find,'PLAN_COVERAGE_MISMATCH',$key);
                    else{$f=$cov[0];$uuid=$f['UUID_FACTURA'];}
                }
            }
            foreach($e['member_digests']??[] as $mid=>$digest){
                $r=$member[$mid][0]??null;
                if($r===null||MigrationInitialSource::digest($r,$spec['cols'])!==$digest)
                    self::finding($find,'PLAN_MEMBER_SOURCE_CHANGED',$key.':'.$mid);
            }
            foreach($e['invoice_digests']??[] as $iid=>$digest){
                $r=$original[$iid][0]??null;
                if($r===null||MigrationInitialSource::invoice($r)!==$digest)self::finding($find,'PLAN_EVENT_INVOICE_CHANGED',$key.':'.$iid);
            }
            if($kind==='INVOICE'&&$f!==null&&$src!==null){
                $actualFamily=array_map('intval',array_column($family,'ID'));$declared=$a['family_members'];sort($actualFamily);sort($declared);
                if($actualFamily!==$declared)self::finding($find,'PLAN_FAMILY_CHANGED',$key);
                $members=[];foreach($a['students'] as $mid){
                    $r=$member[$mid][0]??null;$w=$webMember[$mid][0]??null;
                    if($r===null||$w===null||MigrationInitialSource::digest($r,$spec['cols'])!==MigrationInitialSource::digest($w,$spec['cols']))
                        self::finding($find,'PLAN_MEMBER_WEB_CHANGED',$key.':'.$mid);
                    if($r!==null)$members[]=$r;
                }
                try{
                    $payload=prodInvoice($src,$a,$members,isset($e['record_policy']));
                    $ready=prodHistoricalPayload($payload);
                    if(!self::headerMatches($f,$ready))self::finding($find,'PLAN_INVOICE_HEADER_CHANGED',$key);
                    if(!self::linesMatch($lines[$uuid]??[],$ready['lines']))self::finding($find,'PLAN_INVOICE_LINES_CHANGED',$key);
                    if(!self::relationsMatch($links[$uuid]??[],$ready['relations'],$lines[$uuid]??[]))self::finding($find,'PLAN_INVOICE_RELATIONS_CHANGED',$key);
                    if(!self::rectificationsMatch($rects[$uuid]??[],$a['rectifies']??[],$coverage))self::finding($find,'PLAN_RECTIFICATIONS_CHANGED',$key);
                    if(isset($ready['document'])){
                        $docs=self::read($sif,'SELECT TIPUS,PATH_FITXER,HASH_FITXER,ESTAT FROM factura_documents WHERE UUID_FACTURA=? ORDER BY ID',[$uuid]);
                        $doc=$ready['document'];$ok=false;
                        foreach($docs as $r)if($r['HASH_FITXER']===$doc['hash']&&$r['PATH_FITXER']===$doc['path']&&$r['TIPUS']===$doc['type']&&$r['ESTAT']===$doc['status'])$ok=true;
                        if(!$ok)self::finding($find,'PLAN_ARCHIVE_METADATA_CHANGED',$key);
                        $p=realpath($vault.'/'.$doc['path']);
                        if(!$p||!str_starts_with($p,$vault.'/')||!is_file($p)||!is_readable($p)||hash_file('sha256',$p)!==$doc['hash'])
                            self::finding($find,'PLAN_ARCHIVE_BYTES_MISSING_OR_CHANGED',$key);
                        $hashes[]=$docs;
                    }
                    // Exact body hash for invoices. Same canonical material as
                    // production, not a reconstruction of accounting evidence.
                    $jobData=['kind'=>'INVOICE','proof'=>$a['proof'],'source'=>$src,'students'=>$members,'payload'=>$payload,'rectifies'=>$a['rectifies']??[],
                        'id'=>self::hash(['production','INVOICE',$id])];
                    if(isset($e['record_policy']))$jobData['record_evidence']=MigrationDocumentPlan::recordEvidence($e);
                    if(isset($a['member_policy']))$jobData['member_policy']=$a['member_policy'];
                    foreach($a['rectifies']??[] as $r)if(array_key_exists('parent_source_digest',$r)||array_key_exists('details',$r)){
                        $parent=$original[$r['invoice']][0]??null;
                        if($parent===null||MigrationInitialSource::invoice($parent)!==($r['parent_source_digest']??null)){
                            self::finding($find,'PLAN_RECTIFIED_ORIGINAL_CHANGED',$key);continue;
                        }
                        $jobData['sources'][]=$parent;
                    }
                    $body=MigrationDocumentPlan::canonical($jobData);if(isset($body['record_evidence']))unset($body['proof']);
                    if(count($j)===1&&hash('sha256',serialize($body))!==$j[0]['body_hash'])self::finding($find,'PLAN_INVOICE_JOURNAL_BODY_CHANGED',$key);
                }catch(DomainException|Prisma\Sif\Exception\SifException $ex){self::finding($find,'PLAN_INVOICE_MATERIAL_REVIEW',$key);}
            }elseif($kind==='BRIDGE'&&$f!==null&&$src!==null){
                $b=$bridges[$uuid]??[];
                if(count($b)!==1||!self::fieldMatch($b[0],['FACTURA_RELACIONADA'=>$a['family'],'TIPUS_DOCUMENT'=>$a['document'],'FORMA_PAGAMENT'=>$a['method']]))
                    self::finding($find,'PLAN_WEB_BRIDGE_CHANGED',$key);
                $jobData=['kind'=>'BRIDGE','proof'=>$a['proof'],'source'=>$src,'uuid'=>$uuid,'document'=>$a['document'],'method'=>$a['method'],'students'=>[],'id'=>$job];
                if(isset($e['record_policy']))$jobData['record_evidence']=MigrationDocumentPlan::recordEvidence($e);
                if(isset($a['bridge_policy']))foreach(['bridge_policy','member_count','member_ids','method_source'] as $k)$jobData[$k]=$a[$k];
                $body=MigrationDocumentPlan::canonical($jobData);if(isset($body['record_evidence']))unset($body['proof']);
                if(count($j)===1&&hash('sha256',serialize($body))!==$j[0]['body_hash'])self::finding($find,'PLAN_BRIDGE_JOURNAL_BODY_CHANGED',$key);
            }elseif($kind==='PENDING_ISSUE'){
                $p=$pending[$id]??[];$owner=$coverage[$a['owner_source_id']]??[];$ownerSource=$original[$a['owner_source_id']][0]??null;
                if($src===null||$ownerSource===null||!self::goodCoverage($owner,$a['owner_source_id'])||!empty($coverage[$id])
                    ||MigrationInitialSource::invoice($ownerSource)!==$a['owner_source_digest']){
                    self::finding($find,'PLAN_PENDING_ORIGIN_CHANGED',$key);
                }else{
                    try{
                        MigrationPendingIssue::source($a,$src,$ownerSource);
                        MigrationPendingIssue::members($a,$family);
                        $wm=[];foreach($a['members'] as $r)if(isset($webMember[$r['id']][0]))$wm[]=$webMember[$r['id']][0];
                        MigrationPendingIssue::members($a,$wm);
                        $decision=$a;unset($decision['approved'],$decision['proof']);
                        $jobData=MigrationDocumentPlan::canonical(['kind'=>$kind,'proof'=>$a['proof'],'record_evidence'=>MigrationDocumentPlan::recordEvidence($e),
                            'pending_issue'=>$decision,'pending_evidence'=>['source_digest'=>$e['source_digest'],'member_digests'=>$e['member_digests']],'id'=>$job]);
                        $expect=MigrationPendingIssue::row($jobData,$owner[0]);unset($jobData['proof']);
                        if(count($p)!==1||!self::fieldMatch($p[0],$expect,['original_amount']))self::finding($find,'PLAN_PENDING_REGISTER_CHANGED',$key);
                        if(count($j)===1&&hash('sha256',serialize($jobData))!==$j[0]['body_hash'])self::finding($find,'PLAN_PENDING_JOURNAL_BODY_CHANGED',$key);
                    }catch(DomainException $ex){self::finding($find,'PLAN_PENDING_MATERIAL_REVIEW',$key);}
                }
            }elseif($kind==='PRICE'){
                foreach($a['members'] as $r){
                    $t=isset($r['affiliate'])?'usoc_affiliate_enrollment_price_snapshot':'course_enrollment_pricing_snapshot';
                    $p=self::read($web,'SELECT * FROM '.ident($t).' WHERE ID_INSC=? AND IDPAG=?',[$r['student'],$a['idpag']]);
                    if(count($p)!==1||cents($p[0]['NET_AMOUNT'])!==cents($r['base'])-cents($r['discount']))self::finding($find,'PLAN_PRICE_CHANGED',$key.':'.$r['student']);
                    $hashes[]=$p;
                }
                $members=[];foreach(array_unique(array_column($a['members'],'student')) as $mid)if(isset($member[$mid][0]))$members[]=$member[$mid][0];
                $jobData=MigrationDocumentPlan::canonical(['kind'=>'PRICE','proof'=>$a['proof'],'pricing'=>$a,'pricing_catalog'=>'curs','students'=>$members,'id'=>$job]);
                if(count($j)===1&&hash('sha256',serialize($jobData))!==$j[0]['body_hash'])self::finding($find,'PLAN_PRICE_JOURNAL_BODY_CHANGED',$key);
            }elseif($kind==='EVENT'){
                self::event($web,$sif,$e,$coverage,$find,$hashes);
                try{
                    // Existing pure read resolver (fixed SELECTs, no locks)
                    // translates DEV fund references into actual PROD roots.
                    $event=isset($e['dev_transfer'])?prodDevTransferEvent($e,$sif):$a;
                    $mids=array_column($a['parts']??[],'student');$dids=array_column($a['parts']??[],'invoice');
                    foreach(['target','origin'] as $k)if(isset($a[$k]))$mids[]=$a[$k];
                    foreach(['original','rectifier'] as $k)if(isset($a[$k]))$dids[]=$a[$k];
                    $members=[];$sources=[];
                    foreach(array_unique($mids) as $mid)if(isset($member[$mid][0]))$members[]=$member[$mid][0];
                    foreach(array_unique($dids) as $iid)if(isset($original[$iid][0]))$sources[]=$original[$iid][0];
                    $eventId=self::hash(['production','EVENT',$a['ref']]);
                    $jobData=MigrationDocumentPlan::canonical(['kind'=>'EVENT','proof'=>$a['proof'],'event'=>$event,'students'=>$members,'sources'=>$sources,'id'=>$eventId]);
                    if(count($j)===1&&hash('sha256',serialize($jobData))!==$j[0]['body_hash'])self::finding($find,'PLAN_EVENT_JOURNAL_BODY_CHANGED',$key);
                }catch(DomainException $ex){self::finding($find,'PLAN_EVENT_ROOT_RESOLUTION_REVIEW',$key);}
            }
            $counts[$type]=($counts[$type]??0)+1;
            if(count($find)===$start)$counts['exact_'.$type]=($counts['exact_'.$type]??0)+1;
        }
        return [$find,$counts,self::hash([$original,$member,$webMember,$byFamily,$coverage,$lines,$links,$rects,$bridges,$pending,$journals,$hashes,$proofProblems])];
    }
    static function event(PDO $web,PDO $sif,array $e,array $coverage,array &$find,array &$hashes):void{
        $a=$e['decision'];$kind=$a['kind'];$key=MigrationDocumentPlan::key($e);$idem='MIG3|'.$kind.'|'.$a['ref'];
        if($kind==='CHANGE'){
            $r=self::read($web,'SELECT * FROM historical_course_change_evidence WHERE SOURCE_ENROLLMENT_ID=? AND TARGET_ENROLLMENT_ID=? ORDER BY ID',[$a['origin'],$a['target']]);
            if(count($r)!==1)self::finding($find,'PLAN_CHANGE_EVIDENCE_CHANGED',$key);$hashes[]=$r;return;
        }
        if(in_array($kind,['CHARGE','REFUND'],true)){
            $p=self::read($sif,'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY=?',[$idem]);$hashes[]=$p;
            if(count($p)!==1||!self::fieldMatch($p[0],['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>$kind,'IMPORT'=>$a['amount'],'IDPAG'=>$a['idpag'],'METODE'=>$a['method'],'SOURCE_CHANNEL'=>'MIGRATION','DATA_MOVIMENT'=>$a['date']],['IMPORT'])){
                self::finding($find,'PLAN_PAYMENT_CHANGED',$key);return;
            }
            $uuid=$p[0]['UUID_PAYMENT'];
            $alloc=self::read($sif,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY ID',[$uuid]);
            $fund=self::read($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE=? ORDER BY ID',[$uuid,$kind==='REFUND'?'REFUND_EXIT':'EXTERNAL_ALLOCATION']);
            $actual=[];$expected=[];
            foreach($alloc as $r)$actual[$r['UUID_FACTURA']]=($actual[$r['UUID_FACTURA']]??0)+cents($r['IMPORT_ASSIGNAT']);
            foreach($a['parts'] as $r){
                $f=$coverage[$r['invoice']]??[];
                if(!self::goodCoverage($f,$r['invoice'])){self::finding($find,'PLAN_PAYMENT_INVOICE_UNRESOLVED',$key);continue;}
                $u=$f[0]['UUID_FACTURA'];$expected[$u]=($expected[$u]??0)+cents($r['amount']);
            }
            ksort($actual);ksort($expected);
            if($actual!==$expected||array_sum($actual)!==cents($a['amount']))self::finding($find,'PLAN_PAYMENT_ALLOCATION_CHANGED',$key);
            if(array_sum(array_map(fn($r)=>cents($r['IMPORT']),$fund))!==cents($a['amount']))self::finding($find,'PLAN_PAYMENT_FUNDS_CHANGED',$key);
            $hashes[]=[$alloc,$fund];
            if($kind==='CHARGE')return;
            // Refunds also consume roots with immutable provenance.
        }
        $r=self::read($sif,'SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=?',[$idem.'|FUND']);
        if(count($r)!==1||!self::money($r[0]['IMPORT']??null,$a['amount']))self::finding($find,'PLAN_FUND_CHANGED',$key);
        else{
            $roots=self::read($sif,'SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=? ORDER BY UUID_SOURCE_MOVEMENT',[$r[0]['UUID_MOVEMENT']]);
            $actual=[];foreach($roots as $v)$actual[$v['UUID_SOURCE_MOVEMENT']]=($actual[$v['UUID_SOURCE_MOVEMENT']]??0)+cents($v['IMPORT']);
            if(array_sum($actual)!==cents($a['amount']))self::finding($find,'PLAN_FUND_PROVENANCE_CHANGED',$key);
            // DEV transfer resolves root UUIDs to PROD at application time.
            if(!isset($e['dev_transfer'])){$expected=$a['funds'];ksort($expected);ksort($actual);if($expected!==$actual)self::finding($find,'PLAN_FUND_ROOTS_CHANGED',$key);}
            $hashes[]=$roots;
            if($kind==='CREDIT'){
                $credit=self::read($sif,'SELECT * FROM credit_balance WHERE IDEMPOTENCY_KEY=?',[$idem]);
                if(count($credit)!==1||!self::money($credit[0]['IMPORT_ORIGINAL']??null,$a['amount']))self::finding($find,'PLAN_CREDIT_CHANGED',$key);
                $hashes[]=$credit;
            }
        }
        $hashes[]=$r;
    }
    static function sourcePage(PDO $gest,PDO $sif,array &$s,bool $pendingTable):array{
        $page=self::page($gest,'factures','id',$s['cursor']);$ids=array_column($page,'id');
        $cov=self::coverage($sif,$ids);
        $pending=$pendingTable?self::groups(self::in($sif,'SELECT * FROM historical_pending_issue WHERE source_id IN',$ids,' ORDER BY source_id'),'source_id'):[];
        $find=[];$counts=[];
        foreach($page as $r){
            $id=(int)$r['id'];$f=$cov[$id]??[];$p=$pending[$id]??[];
            $alias=count($f)===1&&self::goodCoverage($f,$id)?D17::metadata($r,$f[0]):null;
            if($alias!==null){$counts['D17_APPROVED_ALIAS']=($counts['D17_APPROVED_ALIAS']??0)+1;
                if(D17::sourceState($id,$r['num'])!=='RENAMED')self::finding($find,'D17_SOURCE_NOT_RENUMBERED',$id);
                $events=self::read($sif,"SELECT UUID_FACTURA FROM operational_event WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? AND OPERATION_TYPE='HISTORICAL_ALIAS_IMPORT' AND REASON_CODE='APPROVED_LEGACY_ALIAS'",[$f[0]['UUID_FACTURA'],(string)$id]);
                if(!$events)self::finding($find,'D17_ARCHIVE_AUDIT_EVIDENCE',$id);
            }
            elseif(D17::known($id)&&!D17::pending($id))self::finding($find,'D17_UNRESOLVED_OR_WRONG_ALIAS',$id);
            if(($alias===null||D17::sourceState($id,$r['num'])==='ORIGINAL')&&preg_match('/^[A-Z]$/D',(string)$r['tipus'])&&preg_match('/^[0-9]{4}$/D',(string)$r['any'])
                &&preg_match('/^[0-9]{1,10}$/D',(string)$r['ordre'])&&(int)$r['ordre']>0){
                $k=$r['tipus'].':'.$r['any'];$s['legacy_max'][$k]=max($s['legacy_max'][$k]??0,(int)$r['ordre']);
                if($alias===null&&$r['num']!==$r['tipus'].$r['any'].'/'.(int)$r['ordre'])self::finding($find,'LEGACY_VISIBLE_NUMBER_REVIEW',$id);
            }elseif($alias===null)self::finding($find,'LEGACY_NUMBER_COMPONENT_REVIEW',$id);
            if($f&&$p){self::finding($find,'SOURCE_BOTH_FISCAL_AND_PENDING',$id);$class='CONFLICT';}
            elseif($f){
                $class='COVERED';
                if(!self::goodCoverage($f,$id)||!self::fieldMatch($f[0],['NUM_VISIBLE'=>$alias['target_number']??$r['num'],'TOTAL'=>$r['import'],'E_FACT'=>$r['E_FACT']],['TOTAL'])){
                    self::finding($find,'SOURCE_COVERAGE_MISMATCH',$id);$class='CONFLICT';
                }
                if(!isset($s['documents']['INVOICE:'.$id]))self::finding($find,'SOURCE_COVERED_OUTSIDE_PLANS',$id);
            }elseif($p){
                $class='PENDING_ISSUE';
                if(count($p)!==1||!isset($s['documents']['PENDING_ISSUE:'.$id])
                    ||!self::fieldMatch($p[0],['source_id'=>$id,'original_reference'=>$r['num'],'family_id'=>$r['factura_relacionada'],
                        'original_amount'=>$r['import'],'status'=>'PENDING_ISSUE'],['original_amount'])){
                    self::finding($find,'SOURCE_PENDING_MISMATCH',$id);$class='CONFLICT';
                }
            }else{
                $class=array_key_exists('generada',$r)&&$r['generada']===null&&(string)$r['E_FACT']==='0'?'UNCOVERED_NOT_GENERATED':'UNCOVERED_ISSUED_OR_UNKNOWN';
                self::finding($find,'SOURCE_'.$class,$id);
            }
            $counts[$class]=($counts[$class]??0)+1;
        }
        $counts['rows']=count($page);if($page)$s['cursor']=(string)end($page)['id'];
        return [$find,$counts,self::hash([$page,$cov,$pending]),count($page)<self::PAGE];
    }
    static function invoicePage(PDO $sif,array &$s):array{
        $page=self::page($sif,'factura','ID',$s['cursor']);$uuids=array_column($page,'UUID_FACTURA');
        $claims=self::groups(self::in($sif,'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY FROM historical_invoice_legacy_coverage WHERE UUID_FACTURA IN',$uuids,' ORDER BY UUID_FACTURA,SOURCE_TYPE,SOURCE_ID'),'UUID_FACTURA');
        $lines=self::groups(self::in($sif,'SELECT * FROM factura_linia WHERE UUID_FACTURA IN',$uuids,' ORDER BY UUID_FACTURA,ORDRE'),'UUID_FACTURA');
        $links=self::groups(self::in($sif,"SELECT UUID_FACTURA,SOURCE_ID,FACTURA_RELACIONADA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND RELATION_TYPE='HISTORIC_LINK' AND UUID_FACTURA IN",$uuids,' ORDER BY UUID_FACTURA,SOURCE_ID'),'UUID_FACTURA');
        $find=[];$counts=['rows'=>count($page),'historical'=>0,'native_or_review'=>0];
        foreach($page as $f){
            $id=(int)$f['ID'];$u=$f['UUID_FACTURA'];$key=$f['TIPUS_SERIE'].':'.$f['ANY_FACT'];
            $claim=$claims[$u]??[];
            $archive=($f['TIPUS_SERIE']==='D'&&count($claim)===1&&D17::target((int)$claim[0]['SOURCE_ID'],$f['NUM_VISIBLE'])
                &&$claim[0]['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&$claim[0]['IDEMPOTENCY_KEY']===$f['IDEMPOTENCY_KEY']
                &&$f['IDEMPOTENCY_KEY']==='HISTORIC_WEB_FACTURES:'.$claim[0]['SOURCE_ID']&&$f['TIPUS_FACTURA']==='F1'
                &&$f['ESTAT_FACTURA']==='HISTORICAL'&&$f['ESTAT_AEAT']==='NO_VERIFACTU'&&$f['SOURCE_CHANNEL']==='MIGRACIO');
            if(!$archive)$s['sif_max'][$key]=max($s['sif_max'][$key]??0,(int)$f['NUM_SEQ']);
            if($f['TIPUS_SERIE']==='D'&&!$archive)self::finding($find,'D17_UNKNOWN_ARCHIVE',$id);
            if(!preg_match('~^([A-Z])([0-9]{4})/([0-9]+)$~D',(string)$f['NUM_VISIBLE'],$m)||$m[1]!==$f['TIPUS_SERIE']||(int)$m[2]!==(int)$f['ANY_FACT']||(int)$m[3]!==(int)$f['NUM_SEQ']||(int)$f['NUM_SEQ']<=0)
                self::finding($find,'SIF_VISIBLE_NUMBER_REVIEW',$id);
            $sum=self::lineSum($lines[$u]??[]);
            if($sum===null||$sum!==cents($f['TOTAL']))
                self::finding($find,'SIF_LINE_TOTAL_MISMATCH',$id);
            if($f['ESTAT_FACTURA']==='HISTORICAL'||$f['ESTAT_AEAT']==='NO_VERIFACTU'||$f['SOURCE_CHANNEL']==='MIGRACIO'){
                $counts['historical']++;
                $c=$claims[$u]??[];$l=$links[$u]??[];
                if($f['ESTAT_FACTURA']!=='HISTORICAL'||$f['ESTAT_AEAT']!=='NO_VERIFACTU'||$f['SOURCE_CHANNEL']!=='MIGRACIO')
                    self::finding($find,'SIF_HISTORICAL_CLASSIFICATION',$id);
                if(count($c)!==1||$c[0]['SOURCE_TYPE']!=='HISTORIC_WEB_FACTURES'
                    ||$c[0]['IDEMPOTENCY_KEY']!==$f['IDEMPOTENCY_KEY']
                    ||$f['IDEMPOTENCY_KEY']!=='HISTORIC_WEB_FACTURES:'.$c[0]['SOURCE_ID']){
                    self::finding($find,'SIF_ORIGIN_COVERAGE_MISMATCH',$id);
                }else{
                    $legacy=(int)$c[0]['SOURCE_ID'];
                    if(!isset($s['documents']['INVOICE:'.$legacy]))self::finding($find,'SIF_HISTORICAL_OUTSIDE_PLANS',$id);
                    if(count($l)!==1||(int)$l[0]['SOURCE_ID']!==$legacy)self::finding($find,'SIF_LEGACY_LINK_MISMATCH',$id);
                }
            }else{$counts['native_or_review']++;self::finding($find,'SIF_NATIVE_OR_TEST_REVIEW',$id);}
        }
        if($page)$s['cursor']=(string)end($page)['ID'];
        return [$find,$counts,self::hash([$page,$claims,$lines,$links]),count($page)<self::PAGE];
    }
    static function pendingPage(PDO $sif,array &$s,bool $present):array{
        $p=$present?self::page($sif,'historical_pending_issue','source_id',$s['cursor']):[];
        $find=[];foreach($p as $r){
            $id=(int)$r['source_id'];if(!isset($s['documents']['PENDING_ISSUE:'.$id]))self::finding($find,'PENDING_OUTSIDE_PLANS',$id);
        }
        if($p)$s['cursor']=(string)end($p)['source_id'];
        return [$find,['rows'=>count($p)],self::hash($p),count($p)<self::PAGE];
    }
    static function webPage(PDO $gest,PDO $web,array $spec,array &$s,bool $reverse):array{
        $base=$reverse?$web:$gest;$counter=$reverse?$gest:$web;
        static $timestampCols=null;$timestampCols??=new WeakMap();
        foreach([$base,$counter] as $d)if(!isset($timestampCols[$d])){
            $timestampCols[$d]=array_column(self::read($d,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND DATA_TYPE='timestamp' ORDER BY COLUMN_NAME"),'COLUMN_NAME');
        }
        $epochs=array_values(array_intersect($timestampCols[$base],$timestampCols[$counter],$spec['cols']));
        $cols='*';foreach($epochs as $i=>$column)$cols.=',UNIX_TIMESTAMP('.ident($column).') AS '.ident('__audit_epoch_'.$i);
        $page=self::page($base,'inscripcions','ID',$s['cursor'],$cols);$ids=array_column($page,'ID');
        $other=self::groups(self::in($counter,'SELECT '.$cols.' FROM inscripcions WHERE ID IN',$ids,' ORDER BY ID'),'ID');
        $keys=[];foreach($page as $r)$keys[]=self::hash([(string)$r['ID']]);
        $claims=self::groups(self::in($web,"SELECT key_hash,row_hash,batch_hash FROM prisma_web_origin WHERE table_name='inscripcions' AND key_hash IN",$keys,' ORDER BY key_hash'),'key_hash');
        $find=[];$counts=['rows'=>count($page),'matched'=>0,'owner_seen'=>0];
        foreach($page as $r){
            $id=(int)$r['ID'];$otherRows=$other[$id]??[];$key=self::hash([(string)$r['ID']]);$ownerRows=$claims[$key]??[];
            if($reverse){
                if(count($otherRows)!==1)self::finding($find,'WEB_EXTRA_ENROLLMENT',$id);
                if(count($ownerRows)!==1)self::finding($find,'WEB_ENROLLMENT_NO_OWNER',$id);
                else $counts['owner_seen']++;
                if($otherRows)$counts['matched']++;
            }else{
                if(count($otherRows)!==1){self::finding($find,'WEB_ENROLLMENT_MISSING',$id);continue;}
                $counts['matched']++;
                $a=MigrationInitialSource::digest($r,$spec['cols']);$b=MigrationInitialSource::digest($otherRows[0],$spec['cols']);
                if($a!==$b)self::finding($find,'WEB_ENROLLMENT_SOURCE_DIFFERENT',$id);
                foreach($epochs as $i=>$column)if(!self::same($r['__audit_epoch_'.$i],$otherRows[0]['__audit_epoch_'.$i])){
                    self::finding($find,'WEB_ENROLLMENT_TIMESTAMP_INSTANT_DIFFERENT',$id);break;
                }
                if(count($ownerRows)!==1||$ownerRows[0]['row_hash']!==$b||!MigrationInitialSource::hex($ownerRows[0]['batch_hash']))
                    self::finding($find,'WEB_ENROLLMENT_OWNER_CHANGED',$id);
                else $counts['owner_seen']++;
            }
        }
        if($page)$s['cursor']=(string)end($page)['ID'];
        return [$find,$counts,self::hash([$page,$other,$claims]),count($page)<self::PAGE];
    }
    static function journalPage(PDO $d,string $role,array &$s):array{
        $p=self::page($d,'prisma_migration_v3','job_key',$s['cursor'],'job_key,job_type,body_hash,plan_hash,evidence');
        $find=[];$counts=['rows'=>count($p),'document_jobs'=>0,'other_jobs'=>0];
        foreach($p as $r){
            $key=$r['job_key'];$type=$r['job_type'];
            if(in_array($type,self::KINDS,true)){
                $counts['document_jobs']++;
                if(($s['jobs'][$role][$key]??null)!==$type)self::finding($find,'UNPLANNED_DOCUMENT_JOURNAL',$key);
            }else $counts['other_jobs']++;
        }
        if($p)$s['cursor']=(string)end($p)['job_key'];
        return [$find,$counts,self::hash($p),count($p)<self::PAGE];
    }
    static function webBridgePage(PDO $web,PDO $sif,array &$s):array{
        $p=self::page($web,'fact_rels','ID',$s['cursor']);$uuids=[];
        foreach($p as $r)if($r['SIF_UUID_FACTURA']!==null&&$r['SIF_UUID_FACTURA']!=='')$uuids[]=$r['SIF_UUID_FACTURA'];
        $owners=self::groups(self::in($sif,"SELECT h.UUID_FACTURA,h.SOURCE_ID,f.ID AS FISCAL_ID,r.FACTURA_RELACIONADA FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA LEFT JOIN fact_rels r ON r.UUID_FACTURA=h.UUID_FACTURA AND r.SOURCE_TYPE=h.SOURCE_TYPE AND r.SOURCE_ID=h.SOURCE_ID AND r.RELATION_TYPE='HISTORIC_LINK' WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.UUID_FACTURA IN",$uuids,' ORDER BY h.UUID_FACTURA,h.SOURCE_ID'),'UUID_FACTURA');
        $find=[];foreach($p as $r){
            $id=(int)$r['ID'];$u=$r['SIF_UUID_FACTURA'];$o=$owners[$u??'']??[];
            if(count($o)!==1||$o[0]['FISCAL_ID']===null||!self::same($o[0]['FACTURA_RELACIONADA'],$r['FACTURA_RELACIONADA']))
                self::finding($find,'WEB_BRIDGE_OWNER_REVIEW',$id);
            elseif(!isset($s['documents']['BRIDGE:'.$o[0]['SOURCE_ID']]))self::finding($find,'WEB_BRIDGE_OUTSIDE_PLANS',$id);
        }
        if($p)$s['cursor']=(string)end($p)['ID'];return [$find,['rows'=>count($p)],self::hash([$p,$owners]),count($p)<self::PAGE];
    }
    static function relationPage(PDO $gest,PDO $web,PDO $sif,array &$s):array{
        $p=self::page($sif,'fact_rels','ID',$s['cursor']);$ids=[];
        foreach($p as $r)if($r['SOURCE_TYPE']==='INSCRIPCIO')$ids[]=$r['SOURCE_ID'];
        $g=self::groups(self::in($gest,'SELECT ID,IDPAG,FACTURA_RELACIONADA FROM inscripcions WHERE ID IN',$ids,' ORDER BY ID'),'ID');
        $w=self::groups(self::in($web,'SELECT ID,IDPAG,FACTURA_RELACIONADA FROM inscripcions WHERE ID IN',$ids,' ORDER BY ID'),'ID');
        $find=[];foreach($p as $r)if($r['SOURCE_TYPE']==='INSCRIPCIO'){
            // Historical IDPAG/family can intentionally differ; the immutable
            // plan relation comparison is authoritative for those fields.
            if(count($g[$r['SOURCE_ID']]??[])!==1||count($w[$r['SOURCE_ID']]??[])!==1)self::finding($find,'SIF_RELATION_MEMBER_MISSING',(int)$r['ID']);
        }
        if($p)$s['cursor']=(string)end($p)['ID'];return [$find,['rows'=>count($p)],self::hash([$p,$g,$w]),count($p)<self::PAGE];
    }
    static function economicPage(PDO $sif,array &$s,string $table):array{
        self::check(in_array($table,['payment_transaction','enrollment_fund_movement','credit_balance'],true),'AUDIT_ECONOMIC_TABLE');
        $p=self::page($sif,$table,'ID',$s['cursor']);$find=[];
        foreach($p as $r){
            $id=(int)$r['ID'];$key=$r['IDEMPOTENCY_KEY']??'';
            if(!preg_match('~^MIG3\|(CHARGE|REFUND|TRANSFER|EXIT|CREDIT)\|([a-zA-Z0-9._/-]{1,64})(?:\|ROOT\|[0-9]+|\|FUND)?$~D',$key,$m)){
                self::finding($find,'ECONOMIC_OUTSIDE_MIGRATION_REVIEW',$table.':'.$id);continue;
            }
            $h=hash('sha256',$m[1].'|'.$m[2]);
            if(($s['jobs']['factures'][$h]??null)!==$m[1])self::finding($find,'ECONOMIC_OUTSIDE_PLANS',$table.':'.$id);
        }
        if($p)$s['cursor']=(string)end($p)['ID'];return [$find,['rows'=>count($p)],self::hash($p),count($p)<self::PAGE];
    }
    /** Fixed independent aggregate integrity checks, each on one role. No
     * reconstruction of payments from legacy forma_pagament, or assumption
     * that every historical invoice must have a PDF or fiscal record. */
    static function checks(bool $pending):array{
        $s=[
            'SOURCE_INVOICE_ROWS'=>['gestio','SELECT COUNT(*) n FROM factures',false],
            'SOURCE_ENROLLMENT_ROWS'=>['gestio','SELECT COUNT(*) n FROM inscripcions',false],
            'SIF_INVOICE_ROWS'=>['factures','SELECT COUNT(*) n FROM factura',false],
            'WEB_ENROLLMENT_ROWS'=>['web','SELECT COUNT(*) n FROM inscripcions',false],
            'WEB_ENROLLMENT_OWNER_ROWS'=>['web',"SELECT COUNT(*) n FROM prisma_web_origin WHERE table_name='inscripcions'",false],
            'SIF_JOURNAL_ROWS'=>['factures','SELECT COUNT(*) n FROM prisma_migration_v3',false],
            'WEB_JOURNAL_ROWS'=>['web','SELECT COUNT(*) n FROM prisma_migration_v3',false],
            'SIF_RELATION_ROWS'=>['factures','SELECT COUNT(*) n FROM fact_rels',false],
            'WEB_BRIDGE_ROWS'=>['web','SELECT COUNT(*) n FROM fact_rels',false],
            'PAYMENT_ROWS'=>['factures','SELECT COUNT(*) n FROM payment_transaction',false],
            'FUND_ROWS'=>['factures','SELECT COUNT(*) n FROM enrollment_fund_movement',false],
            'CREDIT_ROWS'=>['factures','SELECT COUNT(*) n FROM credit_balance',false],
            'SOURCE_DUPLICATE_NUMBERS'=>['gestio',"SELECT COUNT(*) n FROM (SELECT tipus,`any`,CAST(ordre AS UNSIGNED) num FROM factures WHERE ordre REGEXP '^[0-9]+$' GROUP BY tipus,`any`,CAST(ordre AS UNSIGNED) HAVING COUNT(*)>1) d",false],
            'SOURCE_INVALID_PK'=>['gestio','SELECT COUNT(*) n FROM factures WHERE id<=0',true],
            'SIF_COVERAGE_ORPHAN'=>['factures','SELECT COUNT(*) n FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE f.ID IS NULL',true],
            'SIF_COVERAGE_DUPLICATE_SOURCE'=>['factures','SELECT COUNT(*) n FROM (SELECT SOURCE_TYPE,SOURCE_ID FROM historical_invoice_legacy_coverage GROUP BY SOURCE_TYPE,SOURCE_ID HAVING COUNT(*)>1) d',true],
            'SIF_COVERAGE_DUPLICATE_INVOICE'=>['factures','SELECT COUNT(*) n FROM (SELECT UUID_FACTURA FROM historical_invoice_legacy_coverage GROUP BY UUID_FACTURA HAVING COUNT(*)>1) d',true],
            'SIF_DUPLICATE_NUMBER'=>['factures','SELECT COUNT(*) n FROM (SELECT NUM_VISIBLE FROM factura GROUP BY NUM_VISIBLE HAVING COUNT(*)>1) d',true],
            'SIF_DUPLICATE_SEQUENCE'=>['factures','SELECT COUNT(*) n FROM (SELECT TIPUS_SERIE,ANY_FACT,NUM_SEQ FROM factura GROUP BY TIPUS_SERIE,ANY_FACT,NUM_SEQ HAVING COUNT(*)>1) d',true],
            'SIF_RELATION_ORPHAN'=>['factures','SELECT COUNT(*) n FROM fact_rels r LEFT JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA WHERE f.ID IS NULL',true],
            'SIF_RELATION_LINE_MISMATCH'=>['factures','SELECT COUNT(*) n FROM fact_rels r LEFT JOIN factura_linia l ON l.ID=r.ID_FACTURA_LINIA AND l.UUID_FACTURA=r.UUID_FACTURA WHERE r.ID_FACTURA_LINIA IS NOT NULL AND l.ID IS NULL',true],
            'SIF_LINE_ORPHAN'=>['factures','SELECT COUNT(*) n FROM factura_linia l LEFT JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA WHERE f.ID IS NULL',true],
            'SIF_RECTIFICATION_ORPHAN_OR_SELF'=>['factures','SELECT COUNT(*) n FROM factura_rectificacio r LEFT JOIN factura a ON a.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA LEFT JOIN factura b ON b.UUID_FACTURA=r.UUID_FACTURA_RECTIFICADA WHERE a.ID IS NULL OR b.ID IS NULL OR a.ID=b.ID',true],
            'SIF_RECTIFIER_WITHOUT_PARENT'=>['factures',"SELECT COUNT(*) n FROM factura f WHERE f.TIPUS_SERIE='R' AND NOT EXISTS (SELECT 1 FROM factura_rectificacio r WHERE r.UUID_FACTURA_RECTIFICATIVA=f.UUID_FACTURA)",true],
            'SIF_DOCUMENT_ORPHAN'=>['factures','SELECT COUNT(*) n FROM factura_documents d LEFT JOIN factura f ON f.UUID_FACTURA=d.UUID_FACTURA WHERE f.ID IS NULL',true],
            'SIF_HISTORICAL_HAS_FISCAL_RECORD'=>['factures',"SELECT COUNT(*) n FROM factura_registres r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA WHERE f.ESTAT_FACTURA='HISTORICAL'",true],
            'SIF_HISTORICAL_HAS_FISCAL_QUEUE'=>['factures',"SELECT COUNT(*) n FROM fiscal_queue q JOIN factura f ON f.UUID_FACTURA=q.UUID_FACTURA WHERE f.ESTAT_FACTURA='HISTORICAL'",true],
            'SIF_FISCAL_RECORD_ORPHAN'=>['factures','SELECT COUNT(*) n FROM factura_registres r LEFT JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA WHERE f.ID IS NULL',true],
            'SIF_FISCAL_PREVIOUS_LINK'=>['factures','SELECT COUNT(*) n FROM factura_registres r LEFT JOIN factura_registres p ON p.FISCAL_ORDER=r.FISCAL_ORDER-1 WHERE r.FISCAL_ORDER<=0 OR (r.FISCAL_ORDER=1 AND r.HASH_FACT_ANT IS NOT NULL) OR (r.FISCAL_ORDER>1 AND (p.ID IS NULL OR NOT (BINARY r.HASH_FACT_ANT <=> BINARY p.HASH_FACT)))',true],
            'SIF_FISCAL_PAYLOAD_INVALID'=>['factures',"SELECT COUNT(*) n FROM factura_registres WHERE NOT JSON_VALID(PAYLOAD_JSON) OR HASH_FACT NOT REGEXP '^[0-9A-Fa-f]{64}$'",true],
            'SIF_QUEUE_ORPHAN'=>['factures','SELECT COUNT(*) n FROM fiscal_queue q LEFT JOIN factura f ON f.UUID_FACTURA=q.UUID_FACTURA WHERE f.ID IS NULL',true],
            'SIF_QUEUE_WITHOUT_RECORD'=>['factures','SELECT COUNT(*) n FROM fiscal_queue q WHERE NOT EXISTS (SELECT 1 FROM factura_registres r WHERE r.UUID_FACTURA=q.UUID_FACTURA)',true],
            'PAYMENT_ALLOCATION_ORPHAN'=>['factures','SELECT COUNT(*) n FROM payment_allocation a LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT LEFT JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA WHERE p.ID IS NULL OR f.ID IS NULL',true],
            'PAYMENT_ALLOCATION_OVER_TOTAL_REVIEW'=>['factures',"SELECT COUNT(*) n FROM (SELECT p.UUID_PAYMENT FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT IN ('CHARGE','REFUND') GROUP BY p.UUID_PAYMENT,p.IMPORT HAVING ABS(SUM(a.IMPORT_ASSIGNAT))>ABS(p.IMPORT)) d",true],
            'PAYMENT_DUPLICATE_CONFIRMED_ORDER'=>['factures',"SELECT COUNT(*) n FROM (SELECT DS_ORDER FROM payment_transaction WHERE DS_ORDER IS NOT NULL AND DS_ORDER<>'' AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE' GROUP BY DS_ORDER HAVING COUNT(*)>1) d",true],
            'PAYMENT_NON_MIGRATION_REVIEW'=>['factures',"SELECT COUNT(*) n FROM payment_transaction WHERE IDEMPOTENCY_KEY NOT LIKE 'MIG3|%'",true],
            'FUND_ORPHAN'=>['factures','SELECT COUNT(*) n FROM enrollment_fund_movement m LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT LEFT JOIN factura f ON f.UUID_FACTURA=m.UUID_FACTURA LEFT JOIN factura_linia l ON l.ID=m.ID_FACTURA_LINIA WHERE (m.UUID_PAYMENT IS NOT NULL AND p.ID IS NULL) OR (m.UUID_FACTURA IS NOT NULL AND f.ID IS NULL) OR (m.ID_FACTURA_LINIA IS NOT NULL AND (l.ID IS NULL OR (m.UUID_FACTURA IS NOT NULL AND l.UUID_FACTURA<>m.UUID_FACTURA)))',true],
            'FUND_PROVENANCE_ORPHAN'=>['factures','SELECT COUNT(*) n FROM enrollment_fund_movement_provenance p LEFT JOIN enrollment_fund_movement a ON a.UUID_MOVEMENT=p.UUID_MOVEMENT LEFT JOIN enrollment_fund_movement b ON b.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT WHERE a.ID IS NULL OR b.ID IS NULL',true],
            'FUND_AMOUNT_REVIEW'=>['factures',"SELECT COUNT(*) n FROM enrollment_fund_movement WHERE IMPORT<=0 OR CURRENCY<>'EUR'",true],
            'CREDIT_BALANCE_REVIEW'=>['factures','SELECT COUNT(*) n FROM credit_balance WHERE IMPORT_DISPONIBLE<0 OR IMPORT_DISPONIBLE>IMPORT_ORIGINAL',true],
            'REDSYS_INTENTS_OBSERVED'=>['factures','SELECT COUNT(*) n FROM redsys_payment_intent',true],
            'REDSYS_NOTIFICATIONS_OBSERVED'=>['factures','SELECT COUNT(*) n FROM redsys_notifications',true],
            'NOTIFICATION_OUTBOX_OBSERVED'=>['factures','SELECT COUNT(*) n FROM notification_outbox',true],
        ];
        if($pending)$s['PENDING_ROWS']=['factures','SELECT COUNT(*) n FROM historical_pending_issue',false];
        if($pending)$s['PENDING_HAS_FISCAL_IDENTITY']=['factures',"SELECT COUNT(*) n FROM historical_pending_issue p WHERE EXISTS (SELECT 1 FROM historical_invoice_legacy_coverage h WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.SOURCE_ID=p.source_id) OR EXISTS (SELECT 1 FROM fact_rels r WHERE r.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND r.SOURCE_ID=p.source_id) OR EXISTS (SELECT 1 FROM factura f WHERE f.IDEMPOTENCY_KEY=CONCAT('HISTORIC_WEB_FACTURES:',p.source_id))",true];
        return $s;
    }
    static function sequence(PDO $sif,array $s,array $activeYears):array{
        $rows=self::read($sif,'SELECT TIPUS_SERIE,ANY_FACT,LAST_NUM FROM fiscal_sequence ORDER BY TIPUS_SERIE,ANY_FACT');
        $groups=[];foreach($rows as $r)$groups[$r['TIPUS_SERIE'].':'.$r['ANY_FACT']][]=$r;
        $keys=array_values(array_unique([...array_keys($groups),...array_keys($s['legacy_max']),...array_keys($s['sif_max'])]));sort($keys);
        $find=[];$report=[];
        foreach($keys as $k){
            [$series,$year]=explode(':',$k,2);$source=$s['legacy_max'][$k]??0;$target=$s['sif_max'][$k]??0;$n=max($source,$target);$seq=$groups[$k]??[];
            $last=count($seq)===1?(int)$seq[0]['LAST_NUM']:null;
            $active=in_array((int)$year,$activeYears,true);
            if(count($seq)>1)self::finding($find,'SEQUENCE_DUPLICATE',$k);
            elseif($last===null&&$n>0&&$active)self::finding($find,'ACTIVE_SEQUENCE_MISSING',$k);
            elseif($last!==null&&($last<0||$last<$n))self::finding($find,'SEQUENCE_BELOW_KNOWN_MAX',$k);
            elseif($last!==null&&$last>$n)self::finding($find,'SEQUENCE_AHEAD_REVIEW',$k);
            $report[$k]=['source_max'=>$source,'sif_max'=>$target,'last_num'=>$last,'active_year'=>$active];
        }
        $records=self::read($sif,'SELECT COUNT(*) n,COUNT(DISTINCT FISCAL_ORDER) distinct_orders,COALESCE(MAX(FISCAL_ORDER),0) max_order,COALESCE(MIN(FISCAL_ORDER),0) min_order FROM factura_registres')[0];
        $head=self::read($sif,'SELECT ID,LAST_FISCAL_ORDER,LAST_HASH FROM fiscal_chain_state ORDER BY ID');
        $n=(int)$records['n'];$max=(int)$records['max_order'];$lastRecord=$max?self::read($sif,'SELECT HASH_FACT FROM factura_registres WHERE FISCAL_ORDER=?',[$max]):[];
        if($n===0){
            if($head&&(count($head)!==1||(int)$head[0]['ID']!==1||(int)$head[0]['LAST_FISCAL_ORDER']!==0||$head[0]['LAST_HASH']!==null))
                self::finding($find,'FISCAL_CHAIN_NONEMPTY_HEAD_WITHOUT_RECORDS','chain');
        }else{
            // Structural link audit is NOT canonical AEAT hash verification.
            self::finding($find,'FISCAL_NATIVE_RECORDS_REQUIRE_HASH_AUDIT','chain');
            if((int)$records['distinct_orders']!==$n||$max!==$n||(int)$records['min_order']!==1)self::finding($find,'FISCAL_ORDER_GAP_OR_DUPLICATE','chain');
            if(count($head)!==1||(int)$head[0]['ID']!==1||(int)$head[0]['LAST_FISCAL_ORDER']!==$max
                ||count($lastRecord)!==1||$head[0]['LAST_HASH']!==$lastRecord[0]['HASH_FACT'])self::finding($find,'FISCAL_CHAIN_HEAD_MISMATCH','chain');
        }
        return [$find,$report,['records'=>$n,'max_order'=>$max,'head_rows'=>count($head),'canonical_hash_verified'=>false],self::hash([$rows,$records,$head,$lastRecord])];
    }
}

final class FinalSifAuditCron
{
    const PHASES=['PLAN','SOURCE','INVOICE','PENDING','WEB_SOURCE','WEB_TARGET','WEB_BRIDGE','SIF_RELATION','PAYMENT','FUND','CREDIT','JOURNAL_SIF','JOURNAL_WEB','CHECKS','SEQUENCE','END'];
    static function fresh(int $pass,int $plans):array{
        return ['pass'=>$pass,'phase'=>'PLAN','cursor'=>'0','manifest'=>0,'check'=>0,'step'=>0,'chain'=>str_repeat('0',64),
            'plan_counts'=>array_fill(0,$plans,array_fill(0,6,0)),'documents'=>[],'jobs'=>['factures'=>[],'web'=>[]],
            'counts'=>[],'findings'=>[],'samples'=>[],'details'=>[],'legacy_max'=>[],'sif_max'=>[],'checks'=>[],'sequences'=>[],'fiscal_chain'=>[]];
    }
    static function config(array $c):void{
        FinalSifAudit::check(MigrationLiveAnalysis::validRun($c['run']??null)&&MigrationInitialSource::hex($c['document_snapshot']??null)
            &&is_array($c['plans']??null)&&array_is_list($c['plans'])&&count($c['plans'])>0&&count($c['plans'])<=FinalSifAudit::PLAN_COUNT
            &&!array_filter($c['plans'],fn($h)=>!MigrationInitialSource::hex($h))
            &&is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=3&&$c['budget_seconds']<=20
            &&is_array($c['sequence_years']??null)&&array_is_list($c['sequence_years'])&&count($c['sequence_years'])>=1&&count($c['sequence_years'])<=5
            &&!array_filter($c['sequence_years'],fn($y)=>!is_int($y)||$y<2000||$y>9999),'AUDIT_CONFIG');
    }
    static function movement(array &$s,string $phase):void{
        $i=array_search($phase,self::PHASES,true);
        FinalSifAudit::check($i!==false&&isset(self::PHASES[$i+1]),'AUDIT_PHASE');
        $s['phase']=self::PHASES[$i+1];$s['cursor']=in_array($s['phase'],['JOURNAL_SIF','JOURNAL_WEB'],true)?'':'0';
    }
    static function manifest(string $dir,array $descriptor,string $snapshot,string $server):array{
        $m=FinalSifAudit::artifact($dir,$descriptor['hash']);
        // Pure validation only; prodInitialDocumentManifest does not open a DB.
        prodInitialDocumentManifest($m,['snapshot'=>$snapshot,'pins'=>['gestio'=>['server'=>$server]]]);
        return $m;
    }
    static function clock(array $s,?array $manifest):string{
        if($s['phase']==='PLAN')return isset($manifest['dev_transfer_manifest'])?'UTC':'LEGACY';
        // WEB owner hashes were committed by the original legacy-clock bulk.
        if(in_array($s['phase'],['WEB_SOURCE','WEB_TARGET'],true))return 'LEGACY';
        return 'UTC';
    }
    static function connect(array $engine,array $runtime,array $opts,string $clock):array{
        FinalSifAudit::check(($runtime['env']??null)==='production'&&getenv('SIF_ENV')==='production','AUDIT_PROD_ONLY');
        $db=[];$pins=[];
        foreach(['gestio','web','factures'] as $name){
            $pin=$engine['pins'][$name]??null;
            FinalSifAudit::check(is_array($pin)&&is_string($pin['server']??null)&&preg_match('/^[a-f0-9-]{36}$/D',$pin['server'])===1
                &&is_string($pin['account']??null)&&$pin['account']!=='','AUDIT_PIN');
            $schema=$pin['schema']??$name;
            FinalSifAudit::check(in_array($schema,$name==='web'?['web','web_prisma']:[$name],true),'AUDIT_SCHEMA');
            $raw=$name==='factures'?($runtime['db']??[]):($engine['connections'][$name]??[]);
            FinalSifAudit::check(is_array($raw),'AUDIT_CONNECTION');
            // Same real pinned credentials; new connection, no engine/pool and
            // no caller-supplied PDO options. TLS is verified by the observer.
            $bundle=array_intersect_key($raw,array_flip(['dsn','user','password']));
            $ca=$opts['ca'][$name]??'';
            FinalSifAudit::check(is_string($ca),'AUDIT_TLS_CONFIG');
            $d=MigrationAnalysisDb::connect($bundle,$schema,$ca,$name!=='gestio');$db[$name]=$d;
            MigrationAnalysisDb::prepareRead($d,$schema,$name!=='gestio');
            MigrationInitialSource::prepareSession($d);
            FinalSifAudit::check($d->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ')!==false,'AUDIT_TRANSACTION');
            if($clock==='UTC')FinalSifAudit::check($d->exec("SET SESSION time_zone='+00:00'")!==false,'AUDIT_CLOCK');
            FinalSifAudit::check($d->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')!==false&&$d->inTransaction(),'AUDIT_TRANSACTION');
            $actual=FinalSifAudit::read($d,'SELECT DATABASE() db,@@server_uuid AS server,CURRENT_USER() AS account,@@session.time_zone AS clock')[0];
            FinalSifAudit::check($actual['db']===$schema&&$actual['server']===$pin['server']&&$actual['account']===$pin['account']
                &&($clock!=='UTC'||$actual['clock']==='+00:00'),'AUDIT_PIN_CHANGED');
            // Fingerprint only, not account values/DSN, in checkpoint.
            $pins[$name]=FinalSifAudit::hash([$schema,$actual['server'],$actual['account']]);
        }
        return [$db,$pins];
    }
    static function record(array &$s,string $phase,array $find,array $counts,string $digest,string $dir):void{
        foreach($counts as $k=>$n)$s['counts'][$phase][$k]=($s['counts'][$phase][$k]??0)+$n;
        foreach($find as $r){
            $code=$r['code'];$s['findings'][$code]=($s['findings'][$code]??0)+($r['count']??1);
            if(count($s['samples'][$code]??[])<5)$s['samples'][$code][]=$r['ref'];
        }
        $s['chain']=FinalSifAudit::hash([$s['chain'],$phase,$digest,$counts,$find]);
        if($find){
            $file=sprintf('issues-%07d.json',$s['step']);$path=$dir.'/'.$file;
            MigrationLiveAnalysis::atomic($path,['phase'=>$phase,'findings'=>$find]);
            $s['details'][]=['file'=>$file,'sha256'=>hash_file('sha256',$path),'findings'=>count($find)];
        }
        $s['step']++;
    }
    static function countsReview(array $s):array{
        $map=['SOURCE_INVOICE_ROWS'=>['SOURCE','rows'],'SIF_INVOICE_ROWS'=>['INVOICE','rows'],
            'SOURCE_ENROLLMENT_ROWS'=>['WEB_SOURCE','rows'],'WEB_ENROLLMENT_ROWS'=>['WEB_TARGET','rows'],
            'WEB_ENROLLMENT_OWNER_ROWS'=>['WEB_TARGET','owner_seen'],'SIF_JOURNAL_ROWS'=>['JOURNAL_SIF','rows'],
            'WEB_JOURNAL_ROWS'=>['JOURNAL_WEB','rows'],'SIF_RELATION_ROWS'=>['SIF_RELATION','rows'],
            'WEB_BRIDGE_ROWS'=>['WEB_BRIDGE','rows'],'PAYMENT_ROWS'=>['PAYMENT','rows'],'FUND_ROWS'=>['FUND','rows'],'CREDIT_ROWS'=>['CREDIT','rows'],
            'PENDING_ROWS'=>['PENDING','rows']];
        $f=[];
        foreach($map as $metric=>[$phase,$field]){
            if($metric==='PENDING_ROWS'&&!isset($s['checks'][$metric]))continue;
            if(($s['counts'][$phase][$field]??0)!==($s['checks'][$metric]??null))FinalSifAudit::finding($f,'AUDIT_INVENTORY_COUNT_CHANGED',$metric);
        }
        return $f;
    }
    static function summary(array $s):array{
        return array_intersect_key($s,array_flip(['pass','chain','plan_counts','counts','findings','samples','details','checks','sequences','fiscal_chain','step']));
    }
    static function report(array $state,array $plans,string $status,?string $code=null):array{
        $s=$state['work'];$first=$state['first']??null;$complete=count($plans)===FinalSifAudit::PLAN_COUNT;
        $finished=$status==='FINISHED';$stable=$finished&&is_array($first)&&$first['chain']===$s['chain'];
        $assessment=!$finished?'INCOMPLETE':(!$stable?'DRIFT_REVIEW':(!$complete?'PARTIAL_PLAN_PREFIX':($s['findings']?'REVIEW_REQUIRED':'RECONCILED_OBSERVATION')));
        return ['format'=>FinalSifAudit::FORMAT,'version'=>FinalSifAudit::VERSION,'run'=>$state['run'],'status'=>$status,'assessment'=>$assessment,
            'code'=>$code,'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated'=>gmdate('c'),
            'plans'=>$plans,'expected_plans'=>FinalSifAudit::PLAN_COUNT,'plan_chain_complete'=>$complete,
            'pass'=>$s['pass'],'phase'=>$s['phase'],'manifest_done'=>$s['manifest'],'manifest_total'=>array_sum(array_column($plans,'manifests')),
            'observations'=>self::summary($s),'first_pass'=>$first,'stable_two_passes'=>$stable,
            'snapshot_semantics'=>'READ_ONLY_PER_TICK_NOT_GLOBAL_SNAPSHOT','external_writer_freeze_verified'=>false,'operational_authorization'=>false];
    }
}
