<?php
declare(strict_types=1);

/** A reviewed legacy numbering collision, NOT an issued document or a payment.
 * The same source identity must never be imported by two document kinds. */
final class MigrationPendingIssue
{
    const POLICY='GESTIO_UNISSUED_COLLISION_V1';
    const TABLE='historical_pending_issue';
    const KIND='PENDING_ISSUE';
    static function check(bool $ok,string $why):void{MigrationInitialSource::check($ok,$why);}
    static function positive(mixed $v):bool{return is_int($v)&&$v>0;}
    static function decision(array $a):void{
        self::check(($a['pending_policy']??null)===self::POLICY&&($a['not_issued']??null)===true
            &&self::positive($a['source_id']??null)&&self::positive($a['owner_source_id']??null)
            &&$a['source_id']!==$a['owner_source_id']
            &&self::positive($a['family']??null)&&self::positive($a['owner_family']??null)&&$a['family']!==$a['owner_family']
            &&is_string($a['number']??null)&&preg_match('~^A[0-9]{4}/[1-9][0-9]{0,9}$~D',$a['number'])===1
            &&is_string($a['amount']??null)&&cents($a['amount'])>0
            &&is_string($a['owner_amount']??null)&&cents($a['owner_amount'])>0
            &&is_string($a['method']??null)&&strlen($a['method'])<=64&&$a['method']!==''
            &&is_string($a['order']??null)&&strlen($a['order'])<=64&&$a['order']!==''
            &&is_array($a['members']??null)&&array_is_list($a['members'])&&count($a['members'])>=1&&count($a['members'])<=200,
            'PENDING_ISSUE_DECISION');
        $last=0;
        foreach($a['members'] as $m){
            self::check(is_array($m)&&self::positive($m['id']??null)&&$m['id']>$last&&self::positive($m['idpag']??null),'PENDING_ISSUE_MEMBER');
            $last=$m['id'];
        }
    }
    static function source(array $a,array $s,array $owner):void{
        self::decision($a);
        foreach([[$s,'source_id','family','amount'],[$owner,'owner_source_id','owner_family','owner_amount']] as [$r,$id,$family,$amount]){
            self::check((int)$r['id']===$a[$id]&&(int)$r['factura_relacionada']===$a[$family]
                &&$r['num']===$a['number']&&$r['tipus']==='A'&&$r['num']==='A'.$r['any'].'/'.(int)$r['ordre']
                &&array_key_exists('generada',$r)&&$r['generada']===null&&(string)$r['E_FACT']==='0'
                &&cents($r['import'])===cents($a[$amount]),'PENDING_ISSUE_SOURCE_CHANGED');
        }
        self::check($s['entitat']===$owner['entitat']&&$s['forma_pagament']===$a['method']
            &&(string)$s['num_comanda']===$a['order'],'PENDING_ISSUE_SOURCE_CHANGED');
    }
    static function members(array $a,array $actual):void{
        self::check(count($actual)===count($a['members']),'PENDING_ISSUE_FAMILY_CHANGED');
        foreach($a['members'] as $i=>$m){
            $r=$actual[$i];
            self::check((int)$r['ID']===$m['id']&&(int)$r['IDPAG']===$m['idpag']
                &&(int)$r['FACTURA_RELACIONADA']===$a['family'],'PENDING_ISSUE_MEMBER_CHANGED');
        }
    }
    /** Dedicated source identity, no adoption and no effect on the owning invoice.
     * Reader uses no locking SQL; executor calls inside its own SIF transaction. */
    static function ownership(PDO $d,array $a,bool $lock):array{
        $suffix=$lock?' FOR UPDATE':'';
        $id=$a['source_id'];$owner=$a['owner_source_id'];$type='HISTORIC_WEB_FACTURES';
        $keys=rows($d,'SELECT UUID_FACTURA FROM factura WHERE IDEMPOTENCY_KEY=?'.$suffix,[$type.':'.$id]);
        $claims=rows($d,'SELECT UUID_FACTURA FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE=? AND SOURCE_ID=?'.$suffix,[$type,$id]);
        $links=rows($d,'SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE=? AND SOURCE_ID=?'.$suffix,[$type,$id]);
        // A separate family must not be silently attached to the numbered owner.
        $family=rows($d,'SELECT UUID_FACTURA FROM fact_rels WHERE FACTURA_RELACIONADA=?'.$suffix,[$a['family']]);
        self::check(!$keys&&!$claims&&!$links&&!$family,'PENDING_ISSUE_ALREADY_LINKED');
        $f=single($d,'SELECT UUID_FACTURA,NUM_VISIBLE,IDEMPOTENCY_KEY,TOTAL,ESTAT_FACTURA,ESTAT_AEAT,SOURCE_CHANNEL FROM factura WHERE NUM_VISIBLE=?'.$suffix,[$a['number']]);
        $claim=single($d,'SELECT UUID_FACTURA,IDEMPOTENCY_KEY FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE=? AND SOURCE_ID=?'.$suffix,[$type,$owner]);
        $link=single($d,"SELECT UUID_FACTURA,FACTURA_RELACIONADA FROM fact_rels WHERE SOURCE_TYPE=? AND SOURCE_ID=? AND RELATION_TYPE='HISTORIC_LINK'".$suffix,[$type,$owner]);
        self::check($f['IDEMPOTENCY_KEY']===$type.':'.$owner&&$claim['IDEMPOTENCY_KEY']===$f['IDEMPOTENCY_KEY']
            &&$claim['UUID_FACTURA']===$f['UUID_FACTURA']&&$link['UUID_FACTURA']===$f['UUID_FACTURA']
            &&(int)$link['FACTURA_RELACIONADA']===$a['owner_family']
            &&cents($f['TOTAL'])===cents($a['owner_amount'])&&$f['ESTAT_FACTURA']==='HISTORICAL'
            &&$f['ESTAT_AEAT']==='NO_VERIFACTU'&&$f['SOURCE_CHANNEL']==='MIGRACIO','PENDING_ISSUE_OWNER_CHANGED');
        return $f;
    }
    static function webMembers(PDO $web,array $a):void{
        $members=rows($web,'SELECT ID,IDPAG,FACTURA_RELACIONADA FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID',[$a['family']]);
        self::members($a,$members);
    }
    static function proof(array $e):void{
        $a=$e['decision'];self::decision($a);
        self::check($e['invoice']===$a['source_id']&&($e['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY
            &&MigrationInitialSource::hex($a['owner_source_digest']??null)&&is_array($e['member_digests']??null)
            &&count($e['member_digests'])===count($a['members'])&&!isset($a['document'])&&!isset($a['payload']),'PENDING_ISSUE_EVIDENCE');
        foreach($a['members'] as $m)self::check(MigrationInitialSource::hex($e['member_digests'][$m['id']]??null),'PENDING_ISSUE_EVIDENCE');
    }
    static function candidate(PDO $dev,PDO $gest,PDO $web,array $a,array $prior,array $cols):array{
        self::decision($a);
        self::check(!isset($prior['INVOICE:'.$a['source_id']])&&!isset($prior['BRIDGE:'.$a['source_id']])
            &&!isset($prior[self::KIND.':'.$a['source_id']]),'PENDING_ISSUE_PRIOR_SELECTED');
        $s=single($gest,'SELECT * FROM factures WHERE id=?',[$a['source_id']]);
        $owner=single($gest,'SELECT * FROM factures WHERE id=?',[$a['owner_source_id']]);
        self::source($a,$s,$owner);
        $sourceDigest=MigrationInitialSource::invoice($s);$ownerDigest=MigrationInitialSource::invoice($owner);
        self::check(!isset($prior['INVOICE:'.$a['owner_source_id']])||$prior['INVOICE:'.$a['owner_source_id']]===$ownerDigest,'PENDING_ISSUE_OWNER_CHANGED');
        $members=rows($gest,'SELECT * FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID',[$a['family']]);
        self::members($a,$members);self::webMembers($web,$a);
        $f=self::ownership($dev,$a,false);
        $a['owner_source_digest']=$ownerDigest;$a['approved']=false;
        $entry=['kind'=>self::KIND,'invoice'=>$a['source_id'],'source_digest'=>$sourceDigest,
            'member_digests'=>SifDevTransfer::memberDigests($members,$cols),'decision'=>$a,'record_policy'=>MigrationDocumentPlan::RECORD_POLICY];
        self::proof($entry);
        return ['key'=>self::KIND.':'.$a['source_id'],'status'=>'CANDIDATE_REVIEW','source_digest'=>$sourceDigest,
            'dev_digest'=>MigrationDocumentPlan::digest([$entry,$f]),'entry'=>$entry];
    }
    static function recheck(PDO $gest,PDO $web,array $a,array $evidence,array $cols):array{
        $s=single($gest,'SELECT * FROM factures WHERE id=?',[$a['source_id']]);
        $owner=single($gest,'SELECT * FROM factures WHERE id=?',[$a['owner_source_id']]);
        self::source($a,$s,$owner);
        self::check(MigrationInitialSource::invoice($s)===$evidence['source_digest']
            &&MigrationInitialSource::invoice($owner)===$a['owner_source_digest'],'PENDING_ISSUE_SOURCE_CHANGED');
        $members=rows($gest,'SELECT * FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID',[$a['family']]);
        self::members($a,$members);self::webMembers($web,$a);
        foreach($members as $r)self::check(MigrationInitialSource::digest($r,$cols)===$evidence['member_digests'][(int)$r['ID']],'PENDING_ISSUE_MEMBER_CHANGED');
        return [$s,$owner];
    }
    static function row(array $j,array $f):array{
        $a=$j['pending_issue'];
        return ['source_id'=>$a['source_id'],'original_reference'=>$a['number'],'family_id'=>$a['family'],
            'original_amount'=>euros(cents($a['amount'])),'original_method'=>$a['method'],'original_order'=>$a['order'],
            'members_json'=>json_encode($a['members'],JSON_THROW_ON_ERROR),'owner_source_id'=>$a['owner_source_id'],
            'owner_uuid'=>$f['UUID_FACTURA'],'source_digest'=>$j['pending_evidence']['source_digest'],
            'owner_source_digest'=>$a['owner_source_digest'],'entry_digest'=>$j['record_evidence']['entry_digest'],'status'=>'PENDING_ISSUE'];
    }
    /** A later historical invoice job cannot silently take over a pending
     * source. A future issuance flow must explicitly resolve the register. */
    static function guardNoPendingInvoice(PDO $d,int $id):void{
        static $present=null;$present??=new WeakMap();
        if(!isset($present[$d]))$present[$d]=(bool)rows($d,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[self::TABLE]);
        if($present[$d])self::check(!rows($d,'SELECT source_id FROM '.self::TABLE.' WHERE source_id=? FOR UPDATE',[$id]),'PENDING_ISSUE_ALREADY_REGISTERED');
    }
    static function execute(PDO $d,array $j,bool $write,bool $committed=false):void{
        self::check($d->inTransaction(),'PENDING_ISSUE_TRANSACTION');
        $f=self::ownership($d,$j['pending_issue'],true);$r=self::row($j,$f);
        schema($d,self::TABLE,['pk'=>['source_id'],'cols'=>array_keys($r)]);
        $existing=rows($d,'SELECT * FROM '.self::TABLE.' WHERE source_id=? FOR UPDATE',[$r['source_id']]);
        if($committed){self::check(count($existing)===1&&matches($existing[0],$r),'PENDING_ISSUE_COMMITTED_CHANGED');return;}
        self::check(!$existing,'PENDING_ISSUE_UNOWNED_ROW');
        if($write)insertRow($d,self::TABLE,$r);
    }
}
