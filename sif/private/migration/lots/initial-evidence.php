<?php
declare(strict_types=1);
// Evidence drafts only. Never accepted by initial-documents-compile or apply.
require_once __DIR__.'/initial-source.php';
final class MigrationInitialEvidence
{
    const FORMAT='GESTIO_INITIAL_EVIDENCE_DRAFT_V1';
    const RENDERER='original/intranet/Intranet.php@b4b3ee742c705d823f79533bdf295a61484daf4b:generaFactura';
    const SHARDS=16;
    public static function check(bool $ok,string $code):void{MigrationInitialSource::check($ok,$code);}
    public static function hash(mixed $v):string{return MigrationInitialSource::hash($v);}
    public static function cols(array $m):string{return implode(',',array_map([MigrationLiveAnalysis::class,'id'],$m['cols']));}
    public static function page(PDO $db,string $t,array $m,array $p):array{
        [$where,$args]=MigrationLiveAnalysis::after($m['pk'],$p['after']?:null);
        $rows=MigrationAnalysisDb::query($db,'SELECT '.self::cols($m).' FROM '.MigrationLiveAnalysis::id($t).$where.
            ' ORDER BY '.self::cols(['cols'=>$m['pk']]).' LIMIT '.MigrationInitialSource::PAGE,$args);
        self::check(count($rows)===$p['n']&&MigrationInitialSource::key(end($rows),$m['pk'])===$p['end']
            &&hash_equals($p['digest'],MigrationInitialSource::page($rows,$m)),'EVIDENCE_SOURCE_DRIFT');
        return $rows;
    }
    public static function catalogs(PDO $db,array $manifest,array $map):array{
        $courses=[];$prices=[];
        foreach(['cursos','preu'] as $t){
            self::check((int)MigrationAnalysisDb::query($db,'SELECT COUNT(*) n FROM '.MigrationLiveAnalysis::id($t))[0]['n']===$manifest['tables'][$t]['count'],'EVIDENCE_SOURCE_COUNT');
            foreach($manifest['tables'][$t]['pages'] as $p)foreach(self::page($db,$t,$map[$t],$p) as $r){
                if($t==='preu'){$prices[$r['ID']]=['amount'=>(int)$r['IMPORT']*100,'from'=>$r['DATAI'],'to'=>$r['DATAF']];continue;}
                $key=MigrationLiveAnalysis::key($r,['ANY','MES','CURS']);
                if(isset($courses[$key])){$courses[$key]['n']=(string)((int)$courses[$key]['n']+1);continue;}
                $courses[$key]=['n'=>'1','end'=>$r['DATA FIN'],'price'=>MigrationPreparation::cents($r['PREU']),'price_id'=>$r['ID_PREU']];
            }
        }
        return [$courses,$prices];
    }
    public static function validTime(mixed $d):bool{
        return is_string($d)&&strlen($d)===19&&MigrationPreparation::date(substr($d,0,10))&&preg_match('/^\d{4}-\d{2}-\d{2} (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D',$d)===1;
    }
    public static function member(array $r,array $m,?array $course,array $prices,string $asOf):array{
        $p=MigrationPreparation::priority($r,$course,$asOf);
        $net=MigrationPreparation::cents($r['A_PAGAR']);$paid=MigrationPreparation::cents($r['PAGAMENT']);
        $id=(int)$r['ID'];$pay=MigrationPreparation::positive($r['IDPAG'])?(int)$r['IDPAG']:null;
        $family=MigrationPreparation::positive($r['FACTURA_RELACIONADA'])?(int)$r['FACTURA_RELACIONADA']:null;
        $price=$course?$prices[$course['price_id']]??null:null;$date=$r['DATA_INSC'];
        $match=$r['TIPUS_INSC']==='I'&&$p['evidence']==='ORIGINAL_PRICE_EVIDENCE_NOT_NECESSARILY_SNAPSHOT'
            &&$course&&$course['n']==='1'&&$price&&$net!==null&&$net>0&&$net===$course['price']&&$net===$price['amount']
            &&self::validTime($date)&&self::validTime($price['from'])&&$date>=$price['from']
            &&self::validTime($price['to'])&&$date<=$price['to'];
        return ['id'=>$id,'group'=>$pay?'P:'.$pay:'I:'.$id,'family'=>$family,'source_digest'=>MigrationInitialSource::digest($r,$m['cols']),
            'lane'=>MigrationProductionCheck::lane($p),'reasons'=>$p['reasons'],'terms'=>$p['evidence'],'type'=>$r['TIPUS_INSC'],
            'net_observed_cents'=>$net,'paid_observed_cents'=>$paid,'price_evidence'=>$match?'DATED_PRICE_MATCH_CANDIDATE':'TERMS_REVIEW',
            'price_id_candidate'=>$match?(int)$course['price_id']:null];
    }
    public static function shard(string $key):int{return hexdec(substr(hash('sha256',$key),0,2))%self::SHARDS;}
    public static function group(array $members):array{
        self::check((bool)$members,'EVIDENCE_GROUP');
        $lanes=MigrationProductionCheck::LANES;$rank=2;$reasons=[];$terms=[];$ids=[];$families=[];$net=0;$paid=0;$known=true;$match=true;
        foreach($members as $m){
            self::check($m['group']===$members[0]['group']&&!isset($ids[$m['id']]),'EVIDENCE_GROUP');
            $ids[$m['id']]=true;$r=array_search($m['lane'],$lanes,true);self::check($r!==false,'EVIDENCE_LANE');$rank=min($rank,$r);
            foreach($m['reasons'] as $v)$reasons[$v]=true;$terms[$m['terms']]=true;
            if($m['family']!==null)$families[$m['family']]=true;
            if($m['net_observed_cents']===null||$m['paid_observed_cents']===null)$known=false;
            else{$net+=$m['net_observed_cents'];$paid+=$m['paid_observed_cents'];}
            $match=$match&&$m['price_evidence']==='DATED_PRICE_MATCH_CANDIDATE';
        }
        if(count($families)>1){$reasons['MULTIPLE_FISCAL_FAMILIES_REVIEW']=true;$rank=min($rank,1);}
        return ['group'=>$members[0]['group'],'lane'=>$lanes[$rank],'reasons'=>array_keys($reasons),'terms'=>array_keys($terms),
            'member_count'=>count($members),'families'=>array_keys($families),'members'=>$members,
            'observed_net_cents'=>$known?$net:null,'observed_paid_cents'=>$known?$paid:null,
            // Equal legacy amounts are not a quote, proof of no discount, owner or settlement.
            'price_profile'=>$match&&count($members)===1?'DATED_SINGLE_PRICE_CANDIDATE':'ORIGINAL_TERMS_REQUIRED',
            'approved'=>false,'settlement'=>null];
    }
    public static function identity(array $r,bool $relation=false):string{
        $v=[];foreach(['tipus','any','ordre','entitat'] as $k)$v[]=strtoupper(trim((string)($r[$relation?strtoupper($k):$k]??'')));
        return self::hash($v);
    }
    public static function fiscal(array $r,string $digest,array $relations,int $identityCount):array{
        $family=(int)$r['factura_relacionada'];$reasons=[];$relationDigest=null;$state=null;
        if($identityCount!==1)$reasons[]='DUPLICATE_OR_AMBIGUOUS_INVOICE_IDENTITY';
        if(!$relations)$reasons[]='RELATION_NOT_FOUND';
        else{
            // Same fiscal identity may have several distinct legacy relation
            // IDs. Coherent members are not duplicates; mixed states are.
            usort($relations,fn($a,$b)=>strcmp(self::hash($a),self::hash($b)));
            $relationDigest=self::hash($relations);$ids=[];$states=[];
            foreach($relations as $rel){
                foreach(['tipus','any','ordre','entitat','forma_pagament','factura_relacionada'] as $k)
                    if((string)$r[$k]!== (string)$rel[strtoupper($k)]){$reasons[]='RELATION_MISMATCH';break;}
                if((string)$r['E_FACT']!==(string)$rel['E_FACT'])$reasons[]='RELATION_E_FACT_MISMATCH';
                if(!MigrationPreparation::positive($rel['ID'])||isset($ids[$rel['ID']]))$reasons[]='DUPLICATE_OR_INVALID_RELATION_ID';
                $ids[$rel['ID']]=true;$states[(string)$rel['ESTAT']]=true;
            }
            if(count($states)!==1)$reasons[]='MIXED_RELATION_STATES';
            if(!$reasons)$state=(string)array_key_first($states);
            if($state!=='generada')$reasons[]=$state==='verifactu'?'EXISTING_VERIFACTU_REVIEW':'RELATION_NOT_CONFIRMED_GENERATED';
        }
        if(!MigrationPreparation::date($r['generada']))$reasons[]='GENERATION_DATE_MISSING';
        if(!self::validTime($r['data'])||substr((string)$r['data'],0,4)!==(string)$r['any']
            ||!MigrationPreparation::positive($r['ordre'])||$r['num']!==$r['tipus'].$r['any'].'/'.(int)$r['ordre'])$reasons[]='INVOICE_NUMBER_OR_DATE_REVIEW';
        if($family<=0)$reasons[]='FAMILY_NOT_IDENTIFIED';
        if(!in_array((string)$r['E_FACT'],['0','1'],true))$reasons[]='E_FACT_REVIEW';
        // The original renderer displays one aggregate amount, not independent
        // line totals. Its text does not establish historical issuer/IVA coverage.
        $amount=null;
        if(preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$r['import'],$m))$amount=($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
        if($r['tipus']!=='A')$reasons[]='RECTIFICATION_OR_TYPE_PROOF_REQUIRED';
        if($r['entitat']!=='Asso')$reasons[]='ISSUER_PROFILE_OTHER';
        if($amount===null||$amount<=0)$reasons[]='AMOUNT_REVIEW';
        $concept=trim((string)$r['concepte1'].' '.(string)$r['concepte2']);
        if($concept===''||strlen($concept)>180||str_contains($concept,'<')||str_contains($concept,'>'))$reasons[]='CONCEPT_REVIEW';
        foreach(['rao','cif','adreca','cp','poblacio'] as $k)if(trim((string)$r[$k])===''){$reasons[]='BILLING_FIELDS_REVIEW';break;}
        $candidate=!$reasons;
        // A no_generada relation + absent generation date is a source reference
        // requiring preservation/review, not an instruction to issue a document.
        $notGenerated=$state==='no_generada'&&in_array($r['generada'],[null,'','0000-00-00'],true);
        $documentState=match(true){
            $notGenerated=>'REFERENCE_NOT_GENERATED_CANDIDATE',
            $state==='generada'&&MigrationPreparation::date($r['generada'])=>'GENERATED_NON_VERIFACTU_OBSERVED',
            $state==='verifactu'=>'VERIFACTU_REVIEW',
            default=>'DOCUMENT_STATE_REVIEW',
        };
        return ['invoice'=>(int)$r['id'],'family'=>$family?:null,'source_digest'=>$digest,'relation_digest'=>$relationDigest,
            'document_state'=>$documentState,'profile'=>$notGenerated?'REFERENCE_ONLY_REVIEW':($candidate?'ASSO_ORDINARY_RENDERER_CANDIDATE':'EXCEPTION_REVIEW'),'renderer'=>$candidate?self::RENDERER:null,
            'observed_total_cents'=>$amount,'printed_exemption_candidate'=>$candidate?'20.1.9':null,
            'reasons'=>array_values(array_unique($reasons)),'still_required'=>$notGenerated?['REFERENCE_DISPOSITION_AND_SEQUENCE_RECONCILIATION','ECONOMIC_EVIDENCE_SEPARATE']:['ORIGINAL_ISSUER_AND_RENDERER_SCOPE','FISCAL_LINES_AND_COUNTRY','ISSUE_BEFORE_PAYMENT_EVIDENCE','EXACT_FAMILY_AND_BRIDGE_PROOF'],
            'approved'=>false,'country'=>null,'before'=>null,'settlement'=>null];
    }
    // DEV reconstruction is a comparison only. Never copy a DEV UUID,
    // PDF, payment, invoice, fiscal field or approval to a PROD draft.
    public static function devRows(PDO $db,array $keys):array{
        self::check($db->inTransaction(),'READ_ONLY_FAILED');
        [$where,$args]=MigrationLiveAnalysis::filter(['SOURCE_ID'],$keys);
        $rows=MigrationAnalysisDb::query($db,"SELECT h.SOURCE_ID,f.UUID_FACTURA,f.ESTAT_FACTURA,f.ESTAT_AEAT,f.SOURCE_CHANNEL,f.NUM_VISIBLE,f.DATA_EMISSIO,f.E_FACT,f.TOTAL,f.BILLING_NOM_RAO,f.BILLING_NIF_CIF,f.BILLING_ADRECA,f.BILLING_CP,f.BILLING_POBLACIO FROM historical_invoice_legacy_coverage h LEFT JOIN factura f ON f.UUID_FACTURA=h.UUID_FACTURA WHERE h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND h.".$where,$args);
        $out=[];foreach($rows as $r)$out[(string)$r['SOURCE_ID']][]=$r;return $out;
    }
    public static function devObservation(array $r,array $matches,string $documentState):string{
        if(!$matches)return 'DEV_NO_HISTORICAL_CLAIM';
        if(count($matches)!==1)return 'DEV_MULTIPLE_CLAIMS_REVIEW';
        $v=$matches[0];
        if(!$v['UUID_FACTURA']||$v['ESTAT_FACTURA']!=='HISTORICAL'||$v['ESTAT_AEAT']!=='NO_VERIFACTU'||$v['SOURCE_CHANNEL']!=='MIGRACIO')
            return 'DEV_NOT_ISOLATED_HISTORICAL_REVIEW';
        if($documentState==='REFERENCE_NOT_GENERATED_CANDIDATE')return 'DEV_RECONSTRUCTION_OF_NOT_GENERATED_REFERENCE_REVIEW';
        $map=['num'=>'NUM_VISIBLE','data'=>'DATA_EMISSIO','E_FACT'=>'E_FACT','rao'=>'BILLING_NOM_RAO','cif'=>'BILLING_NIF_CIF',
            'adreca'=>'BILLING_ADRECA','cp'=>'BILLING_CP','poblacio'=>'BILLING_POBLACIO'];
        foreach($map as $a=>$b)if(($r[$a]===null)!==($v[$b]===null)||(string)$r[$a]!==(string)$v[$b])return 'DEV_ORIGINAL_FIELDS_DIFFER_REVIEW';
        $amount=static function(mixed $v):?int{
            if(!preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m))return null;
            return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
        };
        $a=$amount($r['import']);$b=$amount($v['TOTAL']);
        return $a!==null&&$a===$b?'DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED':'DEV_ORIGINAL_FIELDS_DIFFER_REVIEW';
    }
    public static function add(array &$counts,string $key,int $n=1):void{$counts[$key]=($counts[$key]??0)+$n;}
    public static function save(string $dir,string $name,array $v):array{
        self::check(preg_match('/^(members|groups|families|fiscal)-[0-9]{6}\.json$/D',$name)===1,'EVIDENCE_PATH');
        MigrationLiveAnalysis::atomic($dir.'/'.$name,$v);return ['file'=>$name,'sha256'=>hash_file('sha256',$dir.'/'.$name)];
    }
    public static function relationIndex(PDO $db,string $year):array{
        // Only identity metadata; OBS is hashed instead of exposing free text.
        $rows=MigrationAnalysisDb::query($db,'SELECT ID,FACTURA_RELACIONADA,TIPUS,`ANY`,ORDRE,ENTITAT,FORMA_PAGAMENT,ESTAT,E_FACT,SHA2(OBS,256) AS obs_digest FROM facts_rels WHERE `ANY`=?',[$year]);
        $out=[];foreach($rows as $r)$out[self::identity($r,true)][]=$r;
        return $out;
    }
    public static function invoiceCounts(PDO $db,string $year):array{
        $rows=MigrationAnalysisDb::query($db,'SELECT tipus,`any`,ordre,entitat,COUNT(*) n FROM factures WHERE `any`=? GROUP BY tipus,`any`,ordre,entitat',[$year]);
        $out=[];foreach($rows as $r)self::add($out,self::identity($r),(int)$r['n']);return $out;
    }
}
