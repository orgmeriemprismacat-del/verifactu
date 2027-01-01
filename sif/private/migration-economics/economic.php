<?php
declare(strict_types=1);
// Only review/canonical intake preparation. Nothing here issues, charges or writes.
final class MigrationEconomic
{
    const FORMAT='PRISMA_MIGRATION_ECONOMIC_V1';
    const PAGE=250;
    const MAX_REVIEWS=250;
    const MAX_SOURCE=200000;
    const EXCLUDED_IDPAG=[19680,23968,101224,183833];
    const PROOF_FORMAT='PRISMA_REVIEWED_HISTORIC_EVIDENCE_V1';
    const PAYMENT_KINDS=['CHARGE','REFUND'];
    static function check(bool $ok,string $why):void{MigrationCoverage::check($ok,$why);}
    static function hash(mixed $v):string{return MigrationInitialSource::hash($v);}
    static function hex(mixed $v):bool{return MigrationInitialSource::hex($v);}
    static function read(PDO $d,string $sql,array $args=[]):array{return MigrationCoverageSupport::read($d,$sql,$args);}
    static function cents(mixed $v):int{
        self::check(is_string($v)&&preg_match('/^(-?)([0-9]{1,10})\.([0-9]{2})$/D',$v,$m)===1,'ECON_MONEY');
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)$m[3]);
    }
    static function dbCents(mixed $v):int{
        self::check(is_string($v)||is_int($v),'ECON_DB_MONEY');
        $s=(string)$v;self::check(preg_match('/^(-?)([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',$s,$m)===1,'ECON_DB_MONEY');
        return ($m[1]==='-'?-1:1)*((int)$m[2]*100+(int)str_pad($m[3]??'',2,'0'));
    }
    static function money(int $n):string{return ($n<0?'-':'').intdiv(abs($n),100).'.'.str_pad((string)(abs($n)%100),2,'0',STR_PAD_LEFT);}
    static function id(mixed $v):int{
        self::check(is_int($v)&&$v>0&&$v<=2147483647,'ECON_ID');return $v;
    }
    static function dbId(mixed $v):int{
        self::check((is_string($v)||is_int($v))&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)===1&&(int)$v<=2147483647,'ECON_ID');
        return (int)$v;
    }
    static function uuid(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    static function timestamp(mixed $s):bool{
        if(!is_string($s))return false;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$s,new DateTimeZone('Europe/Madrid'));
        return $d instanceof DateTimeImmutable&&$d->format('Y-m-d H:i:s')===$s;
    }
    static function ref(string $method,mixed $v):string{
        if($method==='MANUAL'){self::check(is_string($v)&&preg_match('/^LEGACY-INVOICE-[1-9][0-9]{0,9}$/D',$v)===1,'ECON_REFERENCE');return 'MANUAL:'.$v;}
        self::check(in_array($method,['REDSYS','TRANSFERENCIA'],true)&&is_string($v)&&preg_match('~^[A-Za-z0-9._/-]{1,64}$~D',$v)===1,'ECON_REFERENCE');
        if($method==='REDSYS'){
            self::check(preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$v)===1,'ECON_ORDER');
            // Historical numeric orders may have lost leading zeroes in GESTIO.
            if(ctype_digit($v)){self::check(ltrim($v,'0')!=='','ECON_ORDER');return 'REDSYS:'.ltrim($v,'0');}
            return 'REDSYS:'.strtoupper($v);
        }
        // Conservative case folding for duplicate observation, not a new bank reference.
        return 'TRANSFERENCIA:'.strtoupper($v);
    }
    static function keys(array $v,array $required,array $optional=[]):void{
        self::check(!array_diff($required,array_keys($v))&&!array_diff(array_keys($v),[...$required,...$optional]),'ECON_FIELDS');
    }
    static function receipt(array $proof,string $hash):array{
        self::check(self::hex($hash),'ECON_PROOF');self::keys($proof,['format','reviewed','reviewer','reviewed_at','original_artifact','artifact_kind','decision']);
        self::check($proof['format']===self::PROOF_FORMAT&&$proof['reviewed']===true&&is_string($proof['reviewer'])
            &&trim($proof['reviewer'])!==''&&strlen($proof['reviewer'])<=120&&self::timestamp($proof['reviewed_at'])
            &&self::hex($proof['original_artifact'])&&is_array($proof['decision']),'ECON_REVIEW');
        $a=$proof['decision'];$kind=$a['kind']??null;
        self::check(in_array($kind,self::PAYMENT_KINDS,true),'ECON_KIND_DEFERRED');
        $required=['kind','method','ref','date','idpag','amount','parts'];
        if($kind==='REFUND')array_push($required,'origin','original','rectifier','beneficiary','funds');
        self::keys($a,$required);
        self::check(($a['method']==='REDSYS'&&$proof['artifact_kind']==='REDSYS_SETTLEMENT')||
            ($a['method']==='TRANSFERENCIA'&&$proof['artifact_kind']==='BANK_SETTLEMENT'),'ECON_RECEIPT_EVIDENCE');
        return self::receiptDecision($a,$hash);
    }
    static function receiptDecision(array $a,string $hash):array{
        $kind=$a['kind']??null;self::check(in_array($kind,self::PAYMENT_KINDS,true),'ECON_KIND_DEFERRED');
        self::ref($a['method'],$a['ref']);self::check(self::timestamp($a['date']),'ECON_DATE');
        $id=self::id($a['idpag']);self::check(!in_array($id,self::EXCLUDED_IDPAG,true),'ECON_SPECIALIST');
        $total=self::cents($a['amount']);self::check($total>0&&is_array($a['parts'])&&array_is_list($a['parts'])
            &&count($a['parts'])>0&&count($a['parts'])<=100,'ECON_PARTS');
        $sum=0;$seen=[];
        foreach($a['parts'] as $p){
            self::keys($p,['invoice','line','student','amount']);
            $i=self::id($p['invoice']);$l=self::id($p['line']);$s=self::id($p['student']);$n=self::cents($p['amount']);
            $key="$i:$l:$s";self::check($n>0&&!isset($seen[$key]),'ECON_PART_DUPLICATE_OR_AMOUNT');$seen[$key]=true;$sum+=$n;
        }
        self::check($sum===$total,'ECON_PART_SUM');
        if($kind==='REFUND'){
            self::id($a['origin']);self::id($a['original']);self::id($a['rectifier']);
            self::check($a['original']!==$a['rectifier']&&count($a['parts'])===1
                &&$a['parts'][0]['student']===$a['origin']&&$a['parts'][0]['invoice']===$a['rectifier']
                &&is_string($a['beneficiary'])&&trim($a['beneficiary'])!==''&&strlen($a['beneficiary'])<=20
                &&is_array($a['funds'])&&count($a['funds'])>0&&count($a['funds'])<=100,'ECON_REFUND');
            $sum=0;foreach($a['funds'] as $u=>$n){self::check(self::uuid($u)&&is_int($n)&&$n>0,'ECON_REFUND_FUND');$sum+=$n;}
            self::check($sum===$total,'ECON_REFUND_FUND_SUM');
        }
        $a['approved']=true;$a['proof']=$hash;$a['settled']=true;
        // Exact order of parts is material (canonical MIG3 root keys).
        return $a;
    }
    static function pricing(array $proof,string $hash):array{
        self::check(self::hex($hash),'ECON_PROOF');self::keys($proof,['format','reviewed','reviewer','reviewed_at','original_artifact','artifact_kind','decision']);
        self::check($proof['format']===self::PROOF_FORMAT&&$proof['reviewed']===true&&is_string($proof['reviewer'])
            &&trim($proof['reviewer'])!==''&&strlen($proof['reviewer'])<=120&&self::timestamp($proof['reviewed_at'])
            &&self::hex($proof['original_artifact'])&&$proof['artifact_kind']==='COMMERCIAL_ORIGINAL_TERMS'&&is_array($proof['decision']),'ECON_PRICE_REVIEW');
        $a=$proof['decision'];self::keys($a,['kind','idpag','type','total','members'],['pack','payer']);
        self::check($a['kind']==='PRICE'&&in_array($a['type'],['CURS','PACK','GRUP'],true),'ECON_PRICE_KIND');self::id($a['idpag']);
        self::check(is_array($a['members'])&&array_is_list($a['members'])&&count($a['members'])>=1&&count($a['members'])<=100,'ECON_PRICE_MEMBERS');
        if($a['type']==='PACK'){self::id($a['pack']??null);self::check(!isset($a['payer']),'ECON_PRICE_PACK');}
        elseif($a['type']==='GRUP'){self::id($a['payer']??null);self::check(!isset($a['pack']),'ECON_PRICE_GROUP');}
        else self::check(count($a['members'])===1&&!isset($a['pack'],$a['payer'])&&!isset($a['pack'])&&!isset($a['payer']),'ECON_PRICE_COURSE');
        $sum=0;$seen=[];
        foreach($a['members'] as $m){
            $id=self::id($m['student']??null);self::check(!isset($seen[$id]),'ECON_PRICE_DUPLICATE');$seen[$id]=true;
            self::keys($m,['student','base','discount'],isset($m['affiliate'])?['affiliate']:['promotion','code','kind','mode','pct']);
            $base=self::cents($m['base']);$discount=self::cents($m['discount']);self::check($base>=0&&$discount>=0&&$base>=$discount,'ECON_PRICE_NET');$sum+=$base-$discount;
            if(isset($m['affiliate']))self::id($m['affiliate']);
            else{
                self::id($m['promotion']??null);
                self::check(in_array($m['kind']??null,['UNIQUE','MEETING'],true)&&in_array($m['mode']??null,['PERCENT','AMOUNT','FIXED'],true)
                    &&is_string($m['code']??null)&&trim($m['code'])!==''&&strlen($m['code'])<=120,'ECON_PRICE_PROMOTION');
                if(isset($m['pct']))self::check(is_string($m['pct'])&&preg_match('/^(?:[0-9]{1,2}(?:\.[0-9]{1,2})?|100(?:\.0{1,2})?)$/D',$m['pct'])===1,'ECON_PRICE_PERCENT');
            }
        }
        self::check($sum===self::cents($a['total']),'ECON_PRICE_TOTAL');
        // Existing PRICE writer accepts the decision key but not a new kind.
        unset($a['kind']);$a['approved']=true;$a['proof']=$hash;return $a;
    }
    static function sourceHints(array $r,bool $claim,array $alloc):string{
        if($alloc)return 'EXISTING_ALLOCATION_REVIEW';
        if(!$claim)return 'DOCUMENT_COVERAGE_REVIEW';
        $date=self::timestamp($r['data_pagament']??null);
        $order=($r['num_comanda']??null)!==null&&preg_match('/^[1-9][0-9]*$/D',(string)$r['num_comanda'])===1;
        if(!$date&&!$order)return 'NO_SETTLEMENT_HINT';
        if(($r['tipus']??null)==='R')return 'REFUND_EVIDENCE_REQUIRED';
        $method=strtoupper(trim((string)($r['forma_pagament']??'')));
        if(in_array($method,['TPV','REDSYS'],true)&&$order)return 'REDSYS_SETTLEMENT_EVIDENCE_REQUIRED';
        if(in_array($method,['TRANSFERENCIA','TRANSFERÈNCIA','TRANSFER'],true))return 'BANK_SETTLEMENT_EVIDENCE_REQUIRED';
        return 'UNCLASSIFIED_SETTLEMENT_EVIDENCE_REQUIRED';
    }
    static function confirmReceipt(array $a,array $docs,array $members,array $lines,array $relations,array $taken,array $funds=[]):array{
        $perInvoice=[];$perLine=[];$md=[];$dd=[];$recipients=[];
        foreach($a['parts'] as $p){
            $i=$p['invoice'];$m=$p['student'];$l=$p['line'];$n=self::cents($p['amount']);
            $d=$docs[$i]??null;$s=$members[$m]??null;$line=$lines[$i][$l]??null;
            self::check(is_array($d)&&is_array($s)&&is_array($line)&&isset($relations[$i][$m]),'ECON_DOCUMENT_MEMBER_LINE');
            self::check($d['claim_exact']===true&&$s['web_exact']===true&&$s['idpag']===$a['idpag']
                &&$s['family']===$d['family']&&$d['family']>0&&self::hex($s['digest'])&&self::hex($d['digest'])
                &&$line['source_id']===$i&&$line['id']>0,'ECON_OWNERSHIP');
            $link=$relations[$i][$m];self::check(($link['line_id']===null&&count($lines[$i])===1)||$link['line_id']===$line['id'],'ECON_LINE_RELATION');
            self::check($a['kind']==='CHARGE'?$d['series']==='A'&&$line['total']>0:$d['series']==='R'&&$line['total']<0,'ECON_FISCAL_SIGN');
            $md[$m]=$s['digest'];$dd[$i]=$d['digest'];$recipients[$d['recipient']]=true;
            $perInvoice[$i]=($perInvoice[$i]??0)+$n;$perLine[$i][$l]=($perLine[$i][$l]??0)+$n;
        }
        self::check(count($recipients)===1,'ECON_SPLIT_REQUIRED');
        foreach($perInvoice as $i=>$amount){
            self::check($amount+($taken['invoice'][$i]??0)<=abs($docs[$i]['total']),'ECON_INVOICE_CAP');
            foreach($perLine[$i] as $l=>$n)self::check($n+($taken['line'][$i][$l]??0)<=abs($lines[$i][$l]['total']),'ECON_LINE_CAP');
        }
        if($a['kind']==='REFUND'){
            $o=$docs[$a['original']]??null;$r=$docs[$a['rectifier']]??null;
            self::check(is_array($o)&&is_array($r)&&$o['claim_exact']&&$o['series']==='A'&&$r['series']==='R'
                &&$o['recipient']===$r['recipient']&&$a['beneficiary']===$o['recipient']
                &&$members[$a['origin']]['family']===$o['family']&&($r['rectifies']??null)===$a['original'],'ECON_RECTIFICATION');
            $dd[$a['original']]=$o['digest'];
            foreach($a['funds'] as $u=>$n){
                $f=$funds[$u]??null;
                self::check(is_array($f)&&$f['safe']===true&&$f['member']===$a['origin']&&$f['available']-($taken['fund'][$u]??0)>=$n,'ECON_FUND_AVAILABLE');
            }
        }
        ksort($md,SORT_NUMERIC);ksort($dd,SORT_NUMERIC);
        return ['kind'=>'EVENT','member_digests'=>$md,'invoice_digests'=>$dd,'decision'=>$a];
    }
    static function confirmPrice(array $a,array $members):array{
        $ids=array_column($a['members'],'student');sort($ids,SORT_NUMERIC);$actual=array_map('intval',array_keys($members));sort($actual,SORT_NUMERIC);
        self::check($ids===$actual,'ECON_PRICE_FAMILY');$md=[];
        foreach($a['members'] as $p){
            $s=$members[$p['student']];
            self::check($s['web_exact']===true&&$s['idpag']===$a['idpag']&&self::hex($s['digest'])
                &&self::cents($p['base'])-self::cents($p['discount'])===$s['net'],'ECON_PRICE_NET_SOURCE');
            self::check(isset($p['affiliate'])?($s['discount_type']===4&&$s['usoc_model']!=='ENTITY_FINANCING'):
                ($s['discount_type']>=11&&$s['discount_type']<=99),'ECON_PRICE_PROOF_SCOPE');
            $md[$p['student']]=$s['digest'];
        }
        ksort($md,SORT_NUMERIC);return ['kind'=>'PRICE','member_digests'=>$md,'decision'=>$a];
    }
    static function key(array $e):string{
        return $e['kind']==='PRICE'?'PRICE:'.$e['decision']['idpag']:'EVENT:'.$e['decision']['kind'].':'.$e['decision']['ref'];
    }
    // A provider receipt may not be replayed via another kind or a padded number.
    static function reserve(array $e,array &$seen,array &$taken):void{
        $a=$e['decision'];$key=self::key($e);
        self::check(!isset($seen['key'][$key])&&!isset($seen['proof'][$a['proof']]),'ECON_PLAN_DUPLICATE');
        if($e['kind']==='EVENT'){
            $ref=self::ref($a['method'],$a['ref']);$raw=self::ref('TRANSFERENCIA',$a['ref']);
            self::check(!isset($seen['receipt'][$ref])&&!isset($seen['raw_ref'][$raw]),'ECON_RECEIPT_REUSED');$seen['receipt'][$ref]=true;$seen['raw_ref'][$raw]=true;
            foreach($a['parts'] as $p){
                $i=$p['invoice'];$l=$p['line'];$n=self::cents($p['amount']);
                $taken['invoice'][$i]=($taken['invoice'][$i]??0)+$n;
                $taken['line'][$i][$l]=($taken['line'][$i][$l]??0)+$n;
            }
            foreach($a['funds']??[] as $u=>$n)$taken['fund'][$u]=($taken['fund'][$u]??0)+$n;
        }
        $seen['key'][$key]=true;$seen['proof'][$a['proof']]=true;
    }
}

