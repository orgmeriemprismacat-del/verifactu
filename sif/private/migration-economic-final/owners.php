<?php
declare(strict_types=1);
/** Explicit owner routes; never infer commercial acceptance or issue a document. */
final class EconomicFinalOwners
{
    static function need(bool $ok,string $why):void{EconomicFinalBatch::need($ok,$why);}
    static function read(PDO $d,string $sql,array $args=[]):array{return MigrationEconomic::read($d,$sql,$args);}
    static function one(array $a,string $why):array{return MigrationEconomicRuntime::one($a,$why);}
    static function type(array $p):string{
        $a=$p['decision'];$k=$a['kind']??null;
        if(in_array($k,EconomicFinalReconstruction::KINDS,true)){EconomicFinalReconstruction::proof($p);return EconomicFinalReconstruction::role($k);}
        self::need(in_array($k,['CHARGE','REFUND','PRICE','CHANGE','BRIDGE','BEFORE_PAYMENT','MATCH_REDSYS'],true),'FINAL_OWNER_NOT_SUPPORTED');
        return in_array($k,['PRICE','CHANGE','BRIDGE'],true)?'web':'factures';
    }
    /** A reviewed original receipt can auto-match just one unambiguous original
     * invoice, member and fiscal line. Shared, partial or nonnumeric orders
     * require explicit parts; date/amount alone never identifies an invoice. */
    static function matchRedsys(array $db,array $p):array{
        $a=$p['decision'];MigrationEconomic::keys($a,['kind','method','ref','date','idpag','amount']);
        self::need($p['artifact_kind']==='REDSYS_SETTLEMENT'&&$a['method']==='REDSYS'&&is_string($a['ref'])&&ctype_digit($a['ref']),'FINAL_MATCH_REDSYS');
        MigrationEconomic::ref('REDSYS',$a['ref']);MigrationEconomic::id($a['idpag']);
        self::need(MigrationEconomic::timestamp($a['date']),'FINAL_MATCH_DATE');
        $n=ltrim($a['ref'],'0');$refs=[];for($w=strlen($n);$w<=12;$w++)$refs[]=str_pad($n,$w,'0',STR_PAD_LEFT);
        $src=self::one(self::read($db['GESTIO'],'SELECT id,import,tipus,forma_pagament,num_comanda,data_pagament,factura_relacionada FROM factures WHERE num_comanda IN ('.implode(',',array_fill(0,count($refs),'?')).') LIMIT 2',$refs),'FINAL_MATCH_SHARED_OR_MISSING_ORDER');
        self::need(in_array(strtoupper(trim((string)$src['forma_pagament'])),['TPV','REDSYS'],true)&&$src['tipus']==='A'
            &&MigrationEconomic::dbCents($src['import'])===MigrationEconomic::cents($a['amount'])
            &&MigrationEconomic::timestamp($src['data_pagament'])&&substr($src['data_pagament'],0,10)===substr($a['date'],0,10),'FINAL_MATCH_AMOUNT_DATE');
        $i=MigrationEconomic::dbId($src['id']);$f=self::one(MigrationCoverageSupport::coverage($db['SIF'],[$i])[$i]??[],'FINAL_MATCH_DOCUMENT');
        $u=$f['UUID_FACTURA'];
        $line=self::one(self::read($db['SIF'],'SELECT ORDRE,ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?',[$u]),'FINAL_MATCH_MULTILINE');
        $r=self::one(self::read($db['SIF'],"SELECT SOURCE_ID,IDPAG,ID_FACTURA_LINIA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN'",[$u]),'FINAL_MATCH_MULTIMEMBER');
        self::need((int)$r['IDPAG']===$a['idpag']&&($r['ID_FACTURA_LINIA']===null||(int)$r['ID_FACTURA_LINIA']===(int)$line['ID'])
            &&MigrationEconomic::dbCents($line['TOTAL'])===MigrationEconomic::cents($a['amount']),'FINAL_MATCH_LINE');
        $a['kind']='CHARGE';$a['parts']=[['invoice'=>$i,'line'=>MigrationEconomic::dbId($line['ORDRE']),'student'=>MigrationEconomic::dbId($r['SOURCE_ID']),'amount'=>$a['amount']]];
        $p['decision']=$a;return $p;
    }
    static function prepare(array $db,array $spec,array $p,string $h,array $s):array{
        $a=$p['decision'];$kind=$a['kind'];self::type($p);
        if($kind==='MATCH_REDSYS'){$p=self::matchRedsys($db,$p);$kind='CHARGE';}
        if(in_array($kind,['CHARGE','REFUND'],true))return EconomicFinalSettlement::settlement($db,$spec,(EconomicLegacySource::isProof($p)?EconomicLegacySource::receipt($p,$h):MigrationEconomic::receipt($p,$h)),$s);
        if($kind==='PRICE')return MigrationEconomicRuntime::price($db,$spec,MigrationEconomic::pricing($p,$h),$s);
        if($kind==='CHANGE'){
            MigrationEconomic::keys($a,['kind','ref','origin','target'],['fee_hint']);
            self::need($p['artifact_kind']==='COURSE_CHANGE_ORIGINAL'&&is_string($a['ref'])&&preg_match('~^[a-zA-Z0-9._/-]{1,64}$~D',$a['ref'])===1
                &&MigrationEconomic::id($a['origin'])!==MigrationEconomic::id($a['target'])&&(!isset($a['fee_hint'])||is_bool($a['fee_hint'])),'FINAL_CHANGE_PROOF');
            $m=MigrationEconomicRuntime::members($db,$spec,[$a['origin'],$a['target']],'production');
            $dig=array_map(fn($v)=>$v['digest'],$m);ksort($dig,SORT_NUMERIC);
            return ['kind'=>'EVENT','member_digests'=>$dig,'decision'=>$a+['approved'=>true,'proof'=>$h]];
        }
        if($kind==='BRIDGE'){
            MigrationEconomic::keys($a,['kind','invoice','family','document','method']);
            self::need($p['artifact_kind']==='ORIGINAL_DOCUMENT_BRIDGE','FINAL_BRIDGE_PROOF');
            $i=MigrationEconomic::id($a['invoice']);$family=MigrationEconomic::id($a['family']);
            $src=self::one(self::read($db['GESTIO'],'SELECT * FROM factures WHERE id=?',[$i]),'FINAL_BRIDGE_SOURCE');
            self::need((int)$src['factura_relacionada']===$family&&is_string($a['document'])&&in_array($a['document'],['FACTURA','RECTIFICATIVA'],true)
                &&($a['document']==='RECTIFICATIVA')===($src['tipus']==='R')&&is_string($a['method'])&&$a['method']===MigrationDocumentPlan::originalMethod($src),'FINAL_BRIDGE_METADATA');
            $ids=array_map('intval',array_column(self::read($db['GESTIO'],'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 101',[$family]),'ID'));
            self::need($ids&&count($ids)<=100,'FINAL_BRIDGE_MEMBERS');
            $webids=array_map('intval',array_column(self::read($db['WEB'],'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 101',[$family]),'ID'));
            self::need($ids===$webids,'FINAL_BRIDGE_MEMBERS');
            $m=MigrationEconomicRuntime::members($db,$spec,$ids,'production');
            unset($a['kind'],$a['invoice']);
            return ['kind'=>'BRIDGE','invoice'=>$i,'source_digest'=>MigrationInitialSource::invoice($src),'live_digest'=>MigrationEconomic::hash($m),'decision'=>$a+['approved'=>true,'proof'=>$h]];
        }
        MigrationEconomic::keys($a,['kind','invoice']);
        self::need($p['artifact_kind']==='ORIGINAL_BEFORE_PAYMENT','FINAL_BEFORE_PROOF');
        $i=MigrationEconomic::id($a['invoice']);$d=$db['SIF'];
        $src=self::one(self::read($db['GESTIO'],'SELECT * FROM factures WHERE id=?',[$i]),'FINAL_BEFORE_SOURCE');
        $f=self::one(MigrationCoverageSupport::coverage($d,[$i])[$i]??[],'FINAL_BEFORE_CLAIM');
        self::need(MigrationCoverageSupport::fieldMatch($f,['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL']),'FINAL_BEFORE_DRIFT');
        $family=MigrationEconomic::dbId($src['factura_relacionada']);
        $ids=array_map('intval',array_column(self::read($db['GESTIO'],'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 101',[$family]),'ID'));
        self::need($ids&&count($ids)<=100,'FINAL_BEFORE_FAMILY');
        $m=MigrationEconomicRuntime::members($db,$spec,$ids,'production');
        $rels=self::read($d,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,FACTURA_RELACIONADA,IDPAG FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID',[$f['UUID_FACTURA']]);
        foreach($rels as $r)if($r['SOURCE_TYPE']==='INSCRIPCIO'&&$r['RELATION_TYPE']==='ORIGIN')
            self::need((int)$r['FACTURA_RELACIONADA']===$family&&isset($m[$r['SOURCE_ID']])&&(int)$r['IDPAG']===$m[$r['SOURCE_ID']]['idpag'],'FINAL_BEFORE_RELATION');
        $claims=self::read($d,'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage WHERE UUID_FACTURA=? ORDER BY SOURCE_ID',[$f['UUID_FACTURA']]);
        $rs=array_map(fn($id)=>['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN'],$ids);
        $repo=new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository();
        schema($d,'invoice_before_payment_coverage');
        $actual=$repo->findClaims($d,$rs,true);
        foreach($actual as $r)self::need($r['UUID_FACTURA']===$f['UUID_FACTURA'],'FINAL_BEFORE_COMPETING');
        $result=MigrationEconomicProjection::before($f,$rels,$claims,array_values($m));
        self::need(in_array($result['status'],['BEFORE_OWNER_CANDIDATE','BEFORE_ALREADY_COVERED'],true),'FINAL_BEFORE_REVIEW');
        return ['kind'=>'BEFORE_PAYMENT','invoice'=>$i,'decision'=>['proof'=>$h],'uuid'=>$f['UUID_FACTURA'],'key'=>$f['IDEMPOTENCY_KEY'],
            'relations'=>$rs,'body_hash'=>MigrationEconomic::hash([$src,$f,$rels,$m,$h]),'existing'=>$result['status']==='BEFORE_ALREADY_COVERED','live_digest'=>MigrationEconomic::hash([$src,$f,$rels,$claims,$m,$actual])];
    }
    static function before(PDO $d,array $e,bool $write):void{
        if(!$write||$e['existing'])return;
        $repo=new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository();
        self::need(!$repo->findClaims($d,$e['relations'],true),'FINAL_BEFORE_COMPETING');
        $repo->claim($d,$e['relations'],$e['uuid'],$e['key']);
        $r=$repo->findClaims($d,$e['relations'],true);
        self::need(count($r)===count($e['relations']),'FINAL_BEFORE_POST');
        $ids=array_map(fn($v)=>(int)$v['SOURCE_ID'],$r);
        self::need($ids===array_column($e['relations'],'source_id'),'FINAL_BEFORE_POST');
        foreach($r as $v)self::need($v['UUID_FACTURA']===$e['uuid']&&$v['IDEMPOTENCY_KEY']===$e['key'],'FINAL_BEFORE_POST');
    }
    /** Rebuild the same job from the original proof and current source without
     * rejecting its own already-committed allocation. No payment is registered. */
    static function committedJob(array $db,array $spec,array $p,string $h,array $s):array{
        $a=$p['decision'];$kind=$a['kind'];
        if($kind==='MATCH_REDSYS'){$p=self::matchRedsys($db,$p);$kind='CHARGE';}
        if(in_array($kind,['CHARGE','REFUND'],true)){
            $a=(EconomicLegacySource::isProof($p)?EconomicLegacySource::receipt($p,$h):MigrationEconomic::receipt($p,$h));
            $ids=array_values(array_unique(array_column($a['parts'],'student')));
            $m=MigrationEconomicRuntime::members($db,$spec,$ids,'production');
            $dig=array_map(fn($v)=>$v['digest'],$m);ksort($dig,SORT_NUMERIC);
            return ['kind'=>'EVENT','member_digests'=>$dig,'decision'=>$a];
        }
        if($kind==='PRICE'){
            $a=MigrationEconomic::pricing($p,$h);$ids=array_column($a['members'],'student');
            $m=MigrationEconomicRuntime::members($db,$spec,$ids,'production');
            return MigrationEconomic::confirmPrice($a,$m);
        }
        return self::prepare($db,$spec,$p,$h,$s);
    }
    static function verify(PDO $d,PDO $web,PDO $sif,array $j):void{
        verifyCommitted($d,$j,[]);
        if($j['kind']==='PRICE')pricing($d,$j,false,true);
        elseif($j['kind']==='BRIDGE')bridge($web,$sif,$j,false);
        elseif(($j['event']['kind']??null)==='CHANGE'){
            $a=$j['event'];$r=single($d,'SELECT EVIDENCE_JSON,EVIDENCE_HASH FROM historical_course_change_evidence WHERE SOURCE_ENROLLMENT_ID=? AND TARGET_ENROLLMENT_ID=?',[$a['origin'],$a['target']]);
            $v=json_decode($r['EVIDENCE_JSON'],true,64,JSON_THROW_ON_ERROR);
            $hash=$v['evidence_sha256']??null;unset($v['evidence_sha256']);
            self::need(($v['proof']??null)===$a['proof']&&$hash===$r['EVIDENCE_HASH']&&$hash===MigrationEconomic::hash($v),'FINAL_CHANGE_POST');
        }else self::post($d,$j);
    }
    /** Strengthen canonical totals-only verification with exact per-document,
     * line, participant and provenance verification inside the transaction. */
    static function post(PDO $d,array $j):void{
        if($j['kind']!=='EVENT'||!in_array($j['event']['kind'],['CHARGE','REFUND'],true))return;
        $a=$j['event'];$key='MIG3|'.$a['kind'].'|'.$a['ref'];
        $p=single($d,'SELECT * FROM payment_transaction WHERE IDEMPOTENCY_KEY=?',[$key]);
        self::need($p['ESTAT']==='CONFIRMED'&&$p['TIPUS_MOVIMENT']===$a['kind']&&$p['SOURCE_CHANNEL']==='MIGRATION'&&$p['METODE']===$a['method']
            &&(int)$p['IDPAG']===$a['idpag']&&in_array($p['DATA_MOVIMENT'],[$a['date'],$a['date'].'.000000'],true)&&cents($p['IMPORT'])===cents($a['amount'])
            &&($a['method']==='MANUAL'?($p['DS_ORDER']===null&&$p['REFERENCIA_BANCARIA']===null&&$p['PROVIDER_REF']===null):($a['method']==='REDSYS'?$p['DS_ORDER']===$a['ref']:$p['REFERENCIA_BANCARIA']===$a['ref'])),'FINAL_PAYMENT_POST');
        $uuid=$p['UUID_PAYMENT'];$expected=[];$expectedRoots=[];
        foreach($a['parts'] as $idx=>$part){
            $f=doc($d,$part['invoice']);$u=$f['UUID_FACTURA'];
            $l=single($d,'SELECT ID FROM factura_linia WHERE UUID_FACTURA=? AND ORDRE=?',[$u,$part['line']]);
            $expected[$u]=($expected[$u]??0)+cents($part['amount']);
            $expectedRoots[$key.'|ROOT|'.$idx]=[$u,(int)$l['ID'],$part['student'],cents($part['amount'])];
        }
        $actual=[];foreach(rows($d,'SELECT UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?',[$uuid]) as $r){
            self::need($r['TIPUS_ASSIGNACIO']===($a['kind']==='CHARGE'?'INVOICE_PAYMENT':'REFUND')&&!isset($actual[$r['UUID_FACTURA']]),'FINAL_ALLOCATION_POST');
            $actual[$r['UUID_FACTURA']]=cents($r['IMPORT_ASSIGNAT']);
        }
        ksort($expected);ksort($actual);self::need($expected===$actual,'FINAL_ALLOCATION_POST');
        $roots=rows($d,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=?',[$uuid]);
        if($a['kind']==='CHARGE'){
            $actual=[];foreach($roots as $r){
                self::need($r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['UUID_CREDIT']===null&&$r['CURRENCY']==='EUR'&&!isset($actual[$r['IDEMPOTENCY_KEY']]),'FINAL_ROOT_POST');
                $actual[$r['IDEMPOTENCY_KEY']]=[$r['UUID_FACTURA'],(int)$r['ID_FACTURA_LINIA'],(int)$r['ID_INSC_DESTI'],cents($r['IMPORT'])];
            }
            ksort($actual);ksort($expectedRoots);self::need($actual===$expectedRoots,'FINAL_ROOT_POST');
        }else{
            $r=self::one($roots,'FINAL_REFUND_POST');$f=doc($d,$a['rectifier']);
            self::need($r['MOVEMENT_TYPE']==='REFUND_EXIT'&&$r['IDEMPOTENCY_KEY']===$key.'|FUND'&&$r['UUID_FACTURA']===$f['UUID_FACTURA']
                &&(int)$r['ID_INSC_ORIGEN']===$a['origin']&&cents($r['IMPORT'])===cents($a['amount']),'FINAL_REFUND_POST');
            $actual=[];foreach(rows($d,'SELECT UUID_SOURCE_MOVEMENT,IMPORT FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT=?',[$r['UUID_MOVEMENT']]) as $v){
                self::need(!isset($actual[$v['UUID_SOURCE_MOVEMENT']]),'FINAL_PROVENANCE_POST');$actual[$v['UUID_SOURCE_MOVEMENT']]=cents($v['IMPORT']);
            }
            $expected=$a['funds'];ksort($actual);ksort($expected);self::need($actual===$expected,'FINAL_PROVENANCE_POST');
        }
    }
}

