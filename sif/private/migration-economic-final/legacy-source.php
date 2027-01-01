<?php
declare(strict_types=1);
/** Explicit historical accounting policy. Not a bank confirmation, no new
 * provider reference, no new fiscal document. DEV occupancy is authoritative
 * for exclusion from residual inference, even if its graph is not transferable. */
final class EconomicLegacySource
{
    const FORMAT='PRISMA_DEV_ECONOMIC_INCREMENT_V1';
    const PROOF='PRISMA_LEGACY_ACCOUNTING_DECISION_V1';
    const POLICY='DEV_FIRST_INVOICE_SIGN_V1';
    static function need(bool $ok,string $why):void{MigrationEconomic::check($ok,$why);}
    static function read(PDO $d,string $q,array $a=[]):array{return MigrationEconomic::read($d,$q,$a);}
    static function one(array $a,string $why):array{return MigrationEconomicRuntime::one($a,$why);}
    static function isProof(array $p):bool{return ($p['format']??null)===self::PROOF;}
    static function policy(array $a):bool{return ($a['legacy_policy']??null)===self::POLICY;}
    static function date(mixed $v):string{
        self::need(is_string($v),'LEGACY_DATE');
        if(strlen($v)===10)$v.=' 00:00:00';
        if(str_ends_with($v,'.000000'))$v=substr($v,0,-7);
        self::need(MigrationEconomic::timestamp($v)&&substr($v,0,4)>='1900','LEGACY_DATE');return $v;
    }
    static function proof(array $p,string $h):array{
        MigrationEconomic::keys($p,['format','policy','original_artifact','artifact_kind','decision']);
        self::need(self::isProof($p)&&$p['policy']===self::POLICY&&MigrationEconomic::hex($h)&&MigrationEconomic::hex($p['original_artifact'])
            &&in_array($p['artifact_kind'],['DEV_HISTORICAL_LEDGER','LEGACY_INVOICE_SIGN'],true)&&is_array($p['decision']),'LEGACY_PROOF');
        $a=$p['decision'];$id=MigrationEconomic::id($a['legacy_invoice']??null);
        self::need(self::policy($a)&&MigrationEconomic::hex($a['legacy_source_digest']??null)
            &&($a['legacy_basis']??null)===$p['artifact_kind']
            &&(($a['method']??null)==='MANUAL'&&($a['ref']??null)==='LEGACY-INVOICE-'.$id
                ||$p['artifact_kind']==='DEV_HISTORICAL_LEDGER'&&in_array($a['method']??null,['REDSYS','TRANSFERENCIA'],true))
            &&is_array($a['parts']??null)&&count($a['parts'])>0,'LEGACY_IDENTITY');
        foreach($a['parts'] as $part)self::need(($part['invoice']??null)===$id,'LEGACY_INVOICE_SCOPE');
        if(($a['kind']??null)==='REFUND')self::need(($a['rectifier']??null)===$id,'LEGACY_INVOICE_SCOPE');
        return $p;
    }
    static function receipt(array $p,string $h):array{
        self::proof($p,$h);
        $a=$p['decision'];$kind=$a['kind']??null;
        $fields=['kind','method','ref','date','idpag','amount','parts','legacy_policy','legacy_invoice','legacy_source_digest','legacy_basis'];
        if($kind==='REFUND')array_push($fields,'origin','original','rectifier','beneficiary','funds');
        MigrationEconomic::keys($a,$fields);
        return MigrationEconomic::receiptDecision($a,$h);
    }
    static function doc(PDO $d,int $id):array{
        $f=self::one(MigrationCoverageSupport::coverage($d,[$id])[$id]??[],'LEGACY_DOCUMENT_MISSING');
        self::need(MigrationCoverageSupport::goodCoverage([$f],$id),'LEGACY_DOCUMENT_CLAIM');return $f;
    }
    /** Return one normalized graph per original. Any occupancy not eligible
     * is retained as a hold, never silently transformed into residual cash. */
    static function devGraph(PDO $d,int $id,array $f):?array{
        $u=$f['UUID_FACTURA']??null;
        if(!MigrationEconomic::uuid($u))return ['hold'=>'DEV_DOCUMENT_CLAIM'];
        $a=self::read($d,'SELECT a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.IDEMPOTENCY_KEY,p.ESTAT,p.TIPUS_MOVIMENT,p.IMPORT,p.METODE,p.DATA_MOVIMENT,p.SOURCE_CHANNEL,p.IDPAG,p.DS_ORDER,p.REFERENCIA_BANCARIA FROM payment_allocation a LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID',[$u]);
        $r=self::read($d,'SELECT m.UUID_PAYMENT,m.MOVEMENT_TYPE,m.IMPORT,m.ID_INSC_DESTI,m.ID_INSC_ORIGEN,m.UUID_CREDIT,m.CURRENCY,l.ORDRE,l.SOURCE_ID FROM enrollment_fund_movement m LEFT JOIN factura_linia l ON l.ID=m.ID_FACTURA_LINIA WHERE m.UUID_FACTURA=? ORDER BY m.ID',[$u]);
        if(!$a&&!$r)return null;
        if(count($a)!==1)return ['hold'=>'DEV_SHARED_OR_PARTIAL'];
        $p=$a[0];$key=$p['IDEMPOTENCY_KEY']??'';
        $known=is_string($key)&&(preg_match('/^MIGRATION\|GESTIO\|TPV\|'.$id.'\|[0-9]+$/D',$key)===1||str_starts_with($key,'MIG3|'));
        if(!$known||$p['SOURCE_CHANNEL']!=='MIGRATION'||$p['ESTAT']!=='CONFIRMED'||!in_array($p['TIPUS_MOVIMENT'],['CHARGE','REFUND'],true))return ['hold'=>'DEV_NOT_HISTORICAL'];
        if(str_starts_with($key,'MIG3|')){
            $j=self::read($d,'SELECT job_type FROM prisma_migration_v3 WHERE job_key=?',[hash('sha256',$p['TIPUS_MOVIMENT'].'|'.substr($key,strlen('MIG3|'.$p['TIPUS_MOVIMENT'].'|')))]);
            if(count($j)!==1||$j[0]['job_type']!==$p['TIPUS_MOVIMENT'])return ['hold'=>'DEV_JOURNAL_MISSING'];
        }
        $amount=abs(MigrationEconomic::dbCents($f['TOTAL']));
        if(!MigrationCoverageSupport::goodCoverage([$f],$id)||$amount<=0||MigrationEconomic::dbCents($p['IMPORT'])!==$amount||MigrationEconomic::dbCents($p['IMPORT_ASSIGNAT'])!==$amount
            ||count(self::read($d,'SELECT ID FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 2',[$p['UUID_PAYMENT']]))!==1
            ||$p['TIPUS_ASSIGNACIO']!==($p['TIPUS_MOVIMENT']==='CHARGE'?'INVOICE_PAYMENT':'REFUND'))return ['hold'=>'DEV_SHARED_OR_PARTIAL'];
        $parts=[];$sum=0;
        foreach($r as $m){
            if($m['UUID_PAYMENT']!==$p['UUID_PAYMENT']||$m['MOVEMENT_TYPE']!==($p['TIPUS_MOVIMENT']==='CHARGE'?'EXTERNAL_ALLOCATION':'REFUND_EXIT')||$m['UUID_CREDIT']!==null||$m['CURRENCY']!=='EUR')return ['hold'=>'DEV_FUND_SPECIALIST'];
            if($p['TIPUS_MOVIMENT']==='CHARGE'){
                if((int)$m['SOURCE_ID']!==$id||!(int)$m['ORDRE']||!(int)$m['ID_INSC_DESTI'])return ['hold'=>'DEV_ROOT_OWNER'];
                $n=MigrationEconomic::dbCents($m['IMPORT']);$sum+=$n;$parts[]=['invoice'=>$id,'line'=>(int)$m['ORDRE'],'student'=>(int)$m['ID_INSC_DESTI'],'amount'=>MigrationEconomic::money($n)];
            }
        }
        if($p['TIPUS_MOVIMENT']==='CHARGE'&&$parts&&$sum!==$amount)return ['hold'=>'DEV_ROOT_TOTAL'];
        // REFUND source graph requires remapping provenance; prepare resolves
        // only a unique available original root on PROD, never copies UUIDs.
        if($p['TIPUS_MOVIMENT']==='REFUND'){
            if(count($r)!==1||!(int)$r[0]['ID_INSC_ORIGEN']||MigrationEconomic::dbCents($r[0]['IMPORT'])!==$amount)return ['hold'=>'DEV_REFUND_PROVENANCE_SPECIALIST'];
            $orig=self::read($d,"SELECT h.SOURCE_ID,sm.ID_INSC_DESTI,pr.IMPORT FROM enrollment_fund_movement m JOIN enrollment_fund_movement_provenance pr ON pr.UUID_MOVEMENT=m.UUID_MOVEMENT JOIN enrollment_fund_movement sm ON sm.UUID_MOVEMENT=pr.UUID_SOURCE_MOVEMENT JOIN historical_invoice_legacy_coverage h ON h.UUID_FACTURA=sm.UUID_FACTURA AND h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' WHERE m.UUID_PAYMENT=? AND m.MOVEMENT_TYPE='REFUND_EXIT' AND sm.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'",[$p['UUID_PAYMENT']]);
            if(count($orig)!==1||(int)$orig[0]['ID_INSC_DESTI']!==(int)$r[0]['ID_INSC_ORIGEN']||MigrationEconomic::dbCents($orig[0]['IMPORT'])!==$amount)return ['hold'=>'DEV_REFUND_PROVENANCE_SPECIALIST'];
            $refund=['original'=>MigrationEconomic::dbId($orig[0]['SOURCE_ID']),'origin'=>(int)$r[0]['ID_INSC_ORIGEN']];
        }
        return ['kind'=>$p['TIPUS_MOVIMENT'],'amount'=>MigrationEconomic::money($amount),'date'=>self::date($p['DATA_MOVIMENT']),
            'idpag'=>MigrationEconomic::dbId($p['IDPAG']),'method'=>$p['METODE'],'order'=>$p['DS_ORDER'],'bank_ref'=>$p['REFERENCIA_BANCARIA'],
            'key'=>$key,'num'=>$f['NUM_VISIBLE'],'parts'=>$parts,'refund'=>$refund??null];
    }
    static function artifact(array $p,string $bytes):void{
        $a=$p['decision'];$v=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
        self::need(is_array($v)&&($v['policy']??null)===self::POLICY&&($v['invoice']??null)===$a['legacy_invoice']
            &&($v['source_digest']??null)===$a['legacy_source_digest']&&($v['bank_verified']??null)===false,'LEGACY_ARTIFACT');
        $dev=$v['dev_graph']??null;
        self::need(($a['legacy_basis']==='DEV_HISTORICAL_LEDGER')===is_array($dev),'LEGACY_ARTIFACT_BASIS');
        if($dev!==null)self::need(!isset($dev['hold'])&&$dev['kind']===$a['kind']&&$dev['amount']===$a['amount']&&$dev['date']===$a['date']&&$dev['idpag']===$a['idpag']
            &&(!$dev['parts']||$dev['parts']===$a['parts']),'LEGACY_ARTIFACT_GRAPH');
        if($a['method']!=='MANUAL')self::need($dev!==null&&$dev['method']===$a['method']&&($a['method']==='REDSYS'?$dev['order']:$dev['bank_ref'])===$a['ref'],'LEGACY_ARTIFACT_REFERENCE');
    }
    static function sourceCheck(array $src,array $a):void{
        self::need(self::policy($a)&&MigrationInitialSource::invoice($src)===$a['legacy_source_digest']
            &&(int)$src['id']===$a['legacy_invoice']&&MigrationEconomic::dbCents($src['import'])===($a['kind']==='CHARGE'?1:-1)*MigrationEconomic::cents($a['amount']),'LEGACY_SOURCE_DRIFT');
    }
    /** Exact singleton historical membership fallback, only when no native
     * ORIGIN exists. Does not create a native relation. */
    static function member(PDO $g,PDO $w,int $family):array{
        $a=self::one(self::read($g,'SELECT ID,IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA=? LIMIT 2',[$family]),'LEGACY_FAMILY_AMBIGUOUS');
        $b=self::one(self::read($w,'SELECT ID,IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA=? LIMIT 2',[$family]),'LEGACY_FAMILY_AMBIGUOUS');
        self::need($a===$b,'LEGACY_FAMILY_DRIFT');return $a;
    }
    static function candidate(array $db,string $vault,array $src,?array $dev):?string{
        $id=MigrationEconomic::dbId($src['id']);$n=MigrationEconomic::dbCents($src['import']);
        if($n===0)return null;
        $d=$db['SIF'];$g=$db['GESTIO'];$w=$db['WEB'];$f=self::doc($d,$id);$u=$f['UUID_FACTURA'];
        self::need(MigrationCoverageSupport::fieldMatch($f,['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL']),'LEGACY_DOCUMENT_DRIFT');
        // Any payment on this invoice prevents creation, irrespective of its source.
        $existing=self::read($d,'SELECT a.IMPORT_ASSIGNAT,p.ESTAT,p.TIPUS_MOVIMENT FROM payment_allocation a LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=?',[$u]);
        if($existing){
            $total=0;foreach($existing as $v){self::need($v['ESTAT']==='CONFIRMED'&&$v['TIPUS_MOVIMENT']===($n>0?'CHARGE':'REFUND'),'LEGACY_EXISTING_ALLOCATION_REVIEW');$total+=MigrationEconomic::dbCents($v['IMPORT_ASSIGNAT']);}
            self::need($total===abs($n),'LEGACY_PARTIAL_ALLOCATION_REVIEW');return null;
        }
        self::need(!self::read($d,'SELECT ID FROM enrollment_fund_movement WHERE UUID_FACTURA=? LIMIT 1',[$u]),'LEGACY_EXISTING_FUND');
        self::need($dev!==null||(string)$f['EMESA_ABANS_COBRAMENT']!=='1','LEGACY_BEFORE_PAYMENT');
        self::need(count(self::read($g,'SELECT id FROM factures WHERE num=? LIMIT 2',[$src['num']]))===1,'LEGACY_DUPLICATE_NUMBER');
        $order=trim((string)($src['num_comanda']??''));
        if($order!==''&&$order!=='0'){
            self::need(count(self::read($g,'SELECT id FROM factures WHERE num_comanda=? LIMIT 2',[$order]))===1,'LEGACY_SHARED_ORDER');
            // Include padded aliases and native pending receipts; never infer a
            // duplicate payment when the original order already exists.
            MigrationEconomicRuntime::refClear($d,['ref'=>$order,'method'=>'REDSYS','kind'=>$n>0?'CHARGE':'REFUND']);
        }
        $family=MigrationEconomic::dbId($src['factura_relacionada']);
        $kind=$n>0?'CHARGE':'REFUND';$amount=MigrationEconomic::money(abs($n));
        $parts=$dev['parts']??[];
        if($dev!==null)self::need(!isset($dev['hold'])&&$dev['kind']===$kind&&$dev['amount']===$amount&&$dev['num']===$src['num'],'DEV_GRAPH_REVIEW');
        if(!$parts){
            $m=self::member($g,$w,$family);$line=self::one(self::read($d,'SELECT ORDRE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? LIMIT 2',[$u]),'LEGACY_LINE_AMBIGUOUS');
            self::need((int)$line['SOURCE_ID']===$id&&MigrationEconomic::dbCents($line['TOTAL'])===$n,'LEGACY_LINE_DRIFT');
            $idpag=MigrationEconomic::dbId($m['IDPAG']);$parts=[['invoice'=>$id,'line'=>MigrationEconomic::dbId($line['ORDRE']),'student'=>MigrationEconomic::dbId($m['ID']),'amount'=>$amount]];
        }else $idpag=MigrationEconomic::id($dev['idpag']);
        if($dev!==null)self::need($idpag===$dev['idpag'],'DEV_MEMBER_DRIFT');
        self::need(!self::read($d,'SELECT p.ID FROM payment_transaction p WHERE p.IDPAG=? AND NOT EXISTS (SELECT 1 FROM payment_allocation a WHERE a.UUID_PAYMENT=p.UUID_PAYMENT) LIMIT 1',[$idpag]),'LEGACY_UNALLOCATED_PROD');
        if($dev!==null&&is_string($dev['order']??null)&&$dev['order']!==''&&$dev['order']!==$order)
            MigrationEconomicRuntime::refClear($d,['ref'=>$dev['order'],'method'=>'REDSYS','kind'=>$kind]);
        $date=$dev['date']??self::date(!empty($src['data_pagament'])&&!str_starts_with((string)$src['data_pagament'],'0000-')?$src['data_pagament']:$src['data']);
        $basis=$dev===null?'LEGACY_INVOICE_SIGN':'DEV_HISTORICAL_LEDGER';
        $a=['kind'=>$kind,'method'=>'MANUAL','ref'=>'LEGACY-INVOICE-'.$id,'date'=>$date,'idpag'=>$idpag,'amount'=>$amount,'parts'=>$parts,
            'legacy_policy'=>self::POLICY,'legacy_invoice'=>$id,'legacy_source_digest'=>MigrationInitialSource::invoice($src),'legacy_basis'=>$basis];
        if($dev!==null&&$dev['method']==='REDSYS'&&is_string($dev['order'])&&$dev['order']!==''){
            self::need($order!==''&&MigrationEconomic::ref('REDSYS',$order)===MigrationEconomic::ref('REDSYS',$dev['order']),'DEV_ORDER_DRIFT');
            $a['method']='REDSYS';$a['ref']=$dev['order'];
        }elseif($dev!==null&&$dev['method']==='TRANSFERENCIA'&&is_string($dev['bank_ref'])&&$dev['bank_ref']!==''){
            MigrationEconomic::ref('TRANSFERENCIA',$dev['bank_ref']);$a['method']='TRANSFERENCIA';$a['ref']=$dev['bank_ref'];
        }
        if($kind==='REFUND'){
            self::need(count($parts)===1,'LEGACY_REFUND_SPLIT');
            $o=self::one(self::read($d,"SELECT h.SOURCE_ID,f.UUID_FACTURA,f.BILLING_NIF_CIF FROM factura_rectificacio r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA_RECTIFICADA JOIN historical_invoice_legacy_coverage h ON h.UUID_FACTURA=f.UUID_FACTURA AND h.SOURCE_TYPE='HISTORIC_WEB_FACTURES' WHERE r.UUID_FACTURA_RECTIFICATIVA=?",[$u]),'LEGACY_REFUND_ORIGINAL');
            if($dev!==null)self::need(($dev['refund']['original']??null)===(int)$o['SOURCE_ID']&&($dev['refund']['origin']??null)===$parts[0]['student'],'DEV_REFUND_PROVENANCE_DRIFT');
            $root=self::one(self::read($d,"SELECT UUID_MOVEMENT,IMPORT FROM enrollment_fund_movement WHERE UUID_FACTURA=? AND ID_INSC_DESTI=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND UUID_CREDIT IS NULL LIMIT 2",[$o['UUID_FACTURA'],$parts[0]['student']]),'LEGACY_REFUND_WAIT_ROOT');
            self::need(MigrationEconomic::dbCents($root['IMPORT'])>=abs($n),'LEGACY_REFUND_FUNDS');
            $a+=['origin'=>$parts[0]['student'],'original'=>MigrationEconomic::dbId($o['SOURCE_ID']),'rectifier'=>$id,'beneficiary'=>$o['BILLING_NIF_CIF'],'funds'=>[$root['UUID_MOVEMENT']=>abs($n)]];
        }
        $artifact=EconomicFinalFiles::save($vault,['policy'=>self::POLICY,'source_digest'=>$a['legacy_source_digest'],'invoice'=>$id,'source_order'=>$order,'dev_graph'=>$dev,'bank_verified'=>false,'date_basis'=>$dev!==null?'DEV_MOVEMENT':'LEGACY_PAYMENT_OR_INVOICE_DATE']);
        $p=['format'=>self::PROOF,'policy'=>self::POLICY,'original_artifact'=>$artifact,'artifact_kind'=>$basis,'decision'=>$a];
        self::receipt($p,str_repeat('a',64));return EconomicFinalFiles::save($vault,$p);
    }
}
