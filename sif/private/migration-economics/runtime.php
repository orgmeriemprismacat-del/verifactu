<?php
declare(strict_types=1);
final class MigrationEconomicRuntime
{
    const SOURCE_COLS=['id','num','import','E_FACT','generada','factura_relacionada','tipus','data_pagament','num_comanda','forma_pagament'];
    static function check(bool $c,string $why):void{MigrationEconomic::check($c,$why);}
    static function read(PDO $d,string $sql,array $args=[]):array{return MigrationEconomic::read($d,$sql,$args);}
    static function group(PDO $d,string $t,string $col,array $ids,array $cols):array{
        return MigrationCoverage::groups(MigrationCoverage::byKeys($d,$t,$col,$cols,$ids),$col);
    }
    static function one(array $a,string $why):array{self::check(count($a)===1,$why);return $a[0];}
    static function count(array &$s,string $k,int $n=1):void{$s['counts'][$k]=($s['counts'][$k]??0)+$n;}
    static function members(array $db,array $spec,array $ids,string $env):array{
        $cols=$spec['cols'];$a=self::group($db['GESTIO'],'inscripcions','ID',$ids,$cols);
        $b=self::group($db['WEB'],'inscripcions','ID',$ids,$cols);$result=[];
        foreach($ids as $i){
            $src=self::one($a[$i]??[],'ECON_SOURCE_MEMBER');$dst=self::one($b[$i]??[],'ECON_WEB_MEMBER');
            $h=MigrationInitialSource::digest($src,$cols);
            self::check(hash_equals($h,MigrationInitialSource::digest($dst,$cols)),'ECON_WEB_MEMBER_DRIFT');
            if($env==='production'){
                $claim=self::one(self::read($db['WEB'],"SELECT row_hash,batch_hash FROM prisma_web_origin WHERE table_name='inscripcions' AND key_hash=?",
                    [MigrationInitialSource::hash([(string)$i])]),'ECON_WEB_OWNER');
                self::check(hash_equals($h,$claim['row_hash'])&&MigrationEconomic::hex($claim['batch_hash']),'ECON_WEB_OWNER_DRIFT');
            }
            $model=self::one(self::read($db['WEB'],'SELECT USOC_PAYMENT_MODEL FROM inscripcions WHERE ID=?',[$i]),'ECON_WEB_MODEL');
            $result[$i]=['ID'=>$i,'digest'=>$h,'web_exact'=>true,'idpag'=>MigrationEconomic::dbId($src['IDPAG']),
                'family'=>(int)$src['FACTURA_RELACIONADA'],'net'=>MigrationEconomic::dbCents($src['A_PAGAR']),
                'discount_type'=>(int)$src['TIPUS_DESC'],'usoc_model'=>$model['USOC_PAYMENT_MODEL']];
        }
        return $result;
    }
    static function census(array $db,array $meta,array &$s):void{
        self::check(MigrationCoverage::fiscalReady($meta)&&MigrationCoverage::have($meta,'GESTIO','factures',self::SOURCE_COLS)
            &&MigrationCoverage::have($meta,'SIF','payment_allocation',['UUID_FACTURA','UUID_PAYMENT','IMPORT_ASSIGNAT']),'ECON_CENSUS_SCHEMA');
        $page=self::read($db['GESTIO'],'SELECT '.implode(',',self::SOURCE_COLS).' FROM factures WHERE id>? AND id<=? ORDER BY id LIMIT '.MigrationEconomic::PAGE,[$s['cursor'],$s['upper']]);
        $ids=array_column($page,'id');$claims=MigrationCoverageSupport::coverage($db['SIF'],$ids);$uuids=[];
        foreach($claims as $set)foreach($set as $c)if(MigrationEconomic::uuid($c['UUID_FACTURA']??null))$uuids[]=$c['UUID_FACTURA'];
        $alloc=self::group($db['SIF'],'payment_allocation','UUID_FACTURA',array_values(array_unique($uuids)),['UUID_FACTURA','UUID_PAYMENT','IMPORT_ASSIGNAT']);
        foreach($page as $r){
            $id=(int)$r['id'];$xs=$claims[$id]??[];$exact=MigrationCoverageSupport::goodCoverage($xs,$id)
                &&MigrationCoverageSupport::fieldMatch($xs[0],['NUM_VISIBLE'=>$r['num'],'TOTAL'=>$r['import'],'E_FACT'=>$r['E_FACT']],['TOTAL']);
            $f=$xs[0]??[];$a=$alloc[$f['UUID_FACTURA']??'']??[];$class=MigrationEconomic::sourceHints($r,$exact,$a);
            self::count($s,'source_rows');self::count($s,$class);
            if($class!=='NO_SETTLEMENT_HINT'){
                self::check(count($s['receipt_review'])<MigrationEconomic::MAX_SOURCE,'ECON_SOURCE_LIMIT');
                $s['receipt_review'][]=['id'=>$id,'class'=>$class,'amount'=>$r['import'],'method'=>$r['forma_pagament'],
                    'order_hint'=>$r['num_comanda'],'payment_date_hint'=>$r['data_pagament'],'allocation_count'=>count($a)];
            }
            if($exact&&((string)($f['EMESA_ABANS_COBRAMENT']??'')==='1'))$s['before_ids'][]=$id;
            $s['cursor']=$id;
        }
        if(count($page)<MigrationEconomic::PAGE)$s['phase']='PAYMENTS';
    }
    static function paymentPage(array $db,array $spec,array &$s):void{
        $d=$db['SIF'];
        $page=self::read($d,'SELECT ID,UUID_PAYMENT,IMPORT,TIPUS_MOVIMENT,ESTAT FROM payment_transaction WHERE ID>? AND ID<=? ORDER BY ID LIMIT '.MigrationEconomic::PAGE,[$s['payment_cursor'],$s['payment_upper']]);
        $ids=array_column($page,'UUID_PAYMENT');
        $alloc=self::group($d,'payment_allocation','UUID_PAYMENT',$ids,['UUID_PAYMENT','UUID_FACTURA','IMPORT_ASSIGNAT','TIPUS_ASSIGNACIO']);
        $roots=self::group($d,'enrollment_fund_movement','UUID_PAYMENT',$ids,['UUID_MOVEMENT','UUID_PAYMENT','MOVEMENT_TYPE','IMPORT','UUID_CREDIT','ID_INSC_DESTI','UUID_FACTURA','ID_FACTURA_LINIA','CURRENCY']);
        $docids=[];foreach($alloc as $set)foreach($set as $a)$docids[]=$a['UUID_FACTURA'];
        $docs=self::group($d,'factura','UUID_FACTURA',array_values(array_unique($docids)),['UUID_FACTURA','TOTAL']);
        foreach($page as $r){
            $u=$r['UUID_PAYMENT'];$as=$alloc[$u]??[];$rs=$roots[$u]??[];$sum=0;$root=0;$issue=[];
            foreach($as as $a){$sum+=MigrationEconomic::dbCents($a['IMPORT_ASSIGNAT']);if(count($docs[$a['UUID_FACTURA']]??[])!==1)$issue[]='MISSING_FISCAL_DOCUMENT';}
            foreach($rs as $m)if($m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'){
                $root+=MigrationEconomic::dbCents($m['IMPORT']);
                if($m['UUID_CREDIT']!==null||!(int)$m['ID_INSC_DESTI']||$m['UUID_FACTURA']===null||$m['ID_FACTURA_LINIA']===null)$issue[]='ROOT_OWNER_REVIEW';
            }
            $total=MigrationEconomic::dbCents($r['IMPORT']);
            if($r['ESTAT']!=='CONFIRMED')$issue[]='NON_CONFIRMED_OWNER_REVIEW';
            elseif(in_array($r['TIPUS_MOVIMENT'],['CHARGE','REFUND'],true)){
                if($sum!==$total)$issue[]='ALLOCATION_TOTAL_REVIEW';
                if($r['TIPUS_MOVIMENT']==='CHARGE'&&$root!==$total)$issue[]='ROOT_TOTAL_REVIEW';
            }else $issue[]='OTHER_MOVEMENT_OWNER_REVIEW';
            self::count($s,'payment_rows');self::count($s,$issue?'PAYMENT_REVIEW':'PAYMENT_TOTALS_MATCH');
            if($issue){self::check(count($s['payment_issues'])<MigrationEconomic::MAX_SOURCE,'ECON_PAYMENT_LIMIT');
                $s['payment_issues'][]=['uuid_payment'=>$u,'codes'=>array_values(array_unique($issue)),'total_cents'=>$total,'allocation_cents'=>$sum,'root_cents'=>$root];}
            if($r['ESTAT']==='CONFIRMED'&&$r['TIPUS_MOVIMENT']==='CHARGE'&&$sum===$total&&$root===$total&&in_array('ROOT_OWNER_REVIEW',$issue,true)){
                try{
                    $candidate=self::partition($db,$spec,$r,$as,$rs,$s['environment']);
                    $s['owner_candidates'][]=$candidate;self::count($s,'FUND_PARTITION_OWNER_CANDIDATE');
                }catch(DomainException|\Prisma\Sif\Exception\SifException $e){self::count($s,'FUND_PARTITION_REVIEW');}
            }
            $s['payment_cursor']=(int)$r['ID'];
        }
        if(count($page)<MigrationEconomic::PAGE)$s['phase']='ORPHANS';
    }
    /** Conservative historical partition subset. All roots unlinked and no
     * competing allocation/consumption. The canonical solver rejects ambiguity. */
    static function partition(array $db,array $spec,array $p,array $alloc,array $roots,string $env,bool $verifyBindings=false):array{
        $d=$db['SIF'];$lots=[];$lines=[];$residual=[];$members=[];
        self::check(count($roots)>0&&count($roots)<=64,'ECON_PARTITION_ROOTS');
        foreach($roots as $r){
            $u=$r['UUID_MOVEMENT'];
            self::check(MigrationEconomic::uuid($u)&&!isset($lots[$u])&&$r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'
                &&$r['UUID_CREDIT']===null&&$r['UUID_FACTURA']===null&&$r['ID_FACTURA_LINIA']===null&&$r['CURRENCY']==='EUR','ECON_PARTITION_ROOT');
            foreach($verifyBindings?['shared_receipt_fund_ownership','uc090_family_payer_lot_reservation']:['historical_fund_fiscal_link','historical_fund_fiscal_slice','shared_receipt_fund_ownership','uc090_family_payer_lot_reservation'] as $t)
                self::check(!self::read($d,'SELECT UUID_MOVEMENT FROM '.MigrationCoverage::id($t).' WHERE UUID_MOVEMENT=? LIMIT 1',[$u]),'ECON_PARTITION_PRIOR');
            self::check(!self::read($d,'SELECT UUID_SOURCE_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? LIMIT 1',[$u]),'ECON_PARTITION_CONSUMED');
            $m=MigrationEconomic::dbId($r['ID_INSC_DESTI']);$members[$m]=true;$lots[$u]=['id_insc'=>$m,'amount'=>$r['IMPORT']];
        }
        $people=self::members($db,$spec,array_keys($members),$env);
        foreach($alloc as $a){
            $u=$a['UUID_FACTURA'];self::check(!isset($residual[$u])&&$a['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT','ECON_PARTITION_ALLOCATION');
            $residual[$u]=MigrationEconomic::dbCents($a['IMPORT_ASSIGNAT']);
            self::check(!self::read($d,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? AND UUID_PAYMENT<>? LIMIT 1',[$u,$p['UUID_PAYMENT']]),'ECON_PARTITION_COMPETING');
            self::check(!self::read($d,'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1',[$u]),'ECON_PARTITION_RECTIFIED');
            foreach($verifyBindings?['enrollment_fund_movement']:['enrollment_fund_movement','historical_fund_fiscal_link','historical_fund_fiscal_slice'] as $t)
                self::check(!self::read($d,'SELECT UUID_MOVEMENT FROM '.MigrationCoverage::id($t).' WHERE UUID_FACTURA=? LIMIT 1',[$u]),'ECON_PARTITION_PRIOR');
            $h=self::one(self::read($d,"SELECT SOURCE_ID FROM historical_invoice_legacy_coverage WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES'",[$u]),'ECON_PARTITION_CLAIM');
            $i=MigrationEconomic::dbId($h['SOURCE_ID']);$f=self::one(MigrationCoverageSupport::coverage($d,[$i])[$i]??[],'ECON_PARTITION_CLAIM');
            $src=self::one(self::read($db['GESTIO'],'SELECT id,num,import,E_FACT,factura_relacionada FROM factures WHERE id=?',[$i]),'ECON_PARTITION_SOURCE');
            self::check(MigrationCoverageSupport::goodCoverage([$f],$i)&&$f['UUID_FACTURA']===$u&&$f['TIPUS_SERIE']==='A'&&
                MigrationCoverageSupport::fieldMatch($f,['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL'])
                &&$residual[$u]>0&&$residual[$u]<=MigrationEconomic::dbCents($f['TOTAL']),'ECON_PARTITION_DOCUMENT');
            $ls=self::read($d,'SELECT ID,TOTAL,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID',[$u]);
            $rels=self::read($d,"SELECT SOURCE_ID,ID_FACTURA_LINIA,FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN'",[$u]);
            foreach($ls as $l){
                $id=MigrationEconomic::dbId($l['ID']);$owners=[];
                self::check($l['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&(int)$l['SOURCE_ID']===$i,'ECON_PARTITION_LINE');
                foreach($rels as $r)if((int)$r['ID_FACTURA_LINIA']===$id||($r['ID_FACTURA_LINIA']===null&&count($ls)===1)){
                    $m=MigrationEconomic::dbId($r['SOURCE_ID']);
                    self::check(isset($people[$m])&&$people[$m]['family']===(int)$src['factura_relacionada']
                        &&(int)$r['FACTURA_RELACIONADA']===$people[$m]['family'],'ECON_PARTITION_MEMBER');$owners[]=$m;
                }
                self::check(count($owners)===1&&!isset($lines[$id]),'ECON_PARTITION_LINE_OWNER');
                $lines[$id]=['uuid_factura'=>$u,'id_insc'=>$owners[0],'net_cents'=>MigrationEconomic::dbCents($l['TOTAL'])];
            }
        }
        $bindings=\Prisma\Sif\Service\HistoricalReceiptExactPartition::solve($lots,$lines,[],$residual);
        return ['status'=>'FUND_PARTITION_OWNER_CANDIDATE','payment'=>$p['UUID_PAYMENT'],'bindings'=>$bindings,
            'owner'=>'HistoricalFundFiscalLinkRepository / ManualWorkspaceHistoricalFiscalCommand','apply_authorized'=>false,
            'requires_fresh_recheck'=>true,'evidence_sha256'=>MigrationEconomic::hash([$p,$alloc,$roots,$lots,$lines,$residual,$people])];
    }
    static function orphanPage(array $db,array &$s):void{
        $rows=self::read($db['SIF'],'SELECT a.ID,a.UUID_PAYMENT,a.UUID_FACTURA,p.UUID_PAYMENT AS found_payment,f.UUID_FACTURA AS found_invoice FROM payment_allocation a LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT LEFT JOIN factura f ON f.UUID_FACTURA=a.UUID_FACTURA WHERE a.ID>? AND a.ID<=? ORDER BY a.ID LIMIT '.MigrationEconomic::PAGE,[$s['allocation_cursor'],$s['allocation_upper']]);
        foreach($rows as $r){
            self::count($s,'allocation_rows');
            if($r['found_payment']===null||$r['found_invoice']===null){self::check(count($s['orphan_allocations'])<MigrationEconomic::MAX_SOURCE,'ECON_ALLOCATION_LIMIT');$s['orphan_allocations'][]=$r['ID'];self::count($s,'ORPHAN_ALLOCATION');}
            $s['allocation_cursor']=(int)$r['ID'];
        }
        if(count($rows)<MigrationEconomic::PAGE)$s['phase']='BEFORE';
    }
    static function before(array $db,array $spec,array &$s):void{
        $index=$s['before_index'];if(!isset($s['before_ids'][$index])){$s['phase']='REVIEW';return;}
        $id=$s['before_ids'][$index];$s['before_index']++;$result=['status'=>'BEFORE_SOURCE_REVIEW'];
        try{
            $r=self::one(self::read($db['GESTIO'],'SELECT id,num,import,E_FACT,factura_relacionada FROM factures WHERE id=?',[$id]),'ECON_SOURCE_INVOICE');
            $f=self::one(MigrationCoverageSupport::coverage($db['SIF'],[$id])[$id]??[],'ECON_DOCUMENT_CLAIM');
            self::check(MigrationCoverageSupport::fieldMatch($f,['NUM_VISIBLE'=>$r['num'],'TOTAL'=>$r['import'],'E_FACT'=>$r['E_FACT']],['TOTAL']),'ECON_DOCUMENT_DRIFT');
            $family=MigrationEconomic::dbId($r['factura_relacionada']);
            $ids=array_map('intval',array_column(self::read($db['GESTIO'],'SELECT ID FROM inscripcions WHERE FACTURA_RELACIONADA=? ORDER BY ID LIMIT 101',[$family]),'ID'));
            self::check($ids&&count($ids)<=100,'ECON_FAMILY_LIMIT');$members=self::members($db,$spec,$ids,$s['environment']);
            $rels=self::read($db['SIF'],'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,FACTURA_RELACIONADA,IDPAG FROM fact_rels WHERE UUID_FACTURA=?',[$f['UUID_FACTURA']]);
            foreach($rels as $rel)if($rel['SOURCE_TYPE']==='INSCRIPCIO'&&$rel['RELATION_TYPE']==='ORIGIN')
                self::check((int)$rel['FACTURA_RELACIONADA']===$family&&isset($members[$rel['SOURCE_ID']])&&(int)$rel['IDPAG']===$members[$rel['SOURCE_ID']]['idpag'],'ECON_RELATION_DRIFT');
            $claims=self::read($db['SIF'],'SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage WHERE UUID_FACTURA=?',[$f['UUID_FACTURA']]);
            // Also check competing claims by member, not only claims on this document.
            $comp=self::group($db['SIF'],'invoice_before_payment_coverage','SOURCE_ID',$ids,['SOURCE_TYPE','SOURCE_ID','UUID_FACTURA']);
            foreach($comp as $set)foreach($set as $c)if($c['SOURCE_TYPE']==='INSCRIPCIO')self::check($c['UUID_FACTURA']===$f['UUID_FACTURA'],'ECON_BEFORE_COMPETING');
            $result=MigrationEconomicProjection::before($f,$rels,$claims,array_values($members));
            if($result['status']==='BEFORE_OWNER_CANDIDATE'){
                $result['member_digests']=array_map(fn($m)=>$m['digest'],$members);$result['evidence_sha256']=MigrationEconomic::hash([$r,$f,$rels,$claims,$members]);
                $s['owner_candidates'][]=$result;
            }
        }catch(DomainException $e){$result=['status'=>econCode($e)];}
        self::count($s,$result['status']);
    }
    static function refClear(PDO $d,array $a):void{
        $ref=$a['ref'];$refs=[$ref];
        if($a['method']==='REDSYS'&&ctype_digit($ref)){
            $r=ltrim($ref,'0');for($n=strlen($r);$n<=12;$n++)$refs[]=str_pad($r,$n,'0',STR_PAD_LEFT);
        }
        foreach(array_unique($refs) as $r){
            self::check(!self::read($d,'SELECT ID FROM payment_transaction WHERE DS_ORDER=? OR PROVIDER_REF=? OR REFERENCIA_BANCARIA=? OR IDEMPOTENCY_KEY=? LIMIT 1',[$r,$r,$r,'MIG3|'.$a['kind'].'|'.$r]),'ECON_RECEIPT_PRESENT');
            self::check(!self::read($d,'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_VALUE=? LIMIT 1',[$r]),'ECON_RECEIPT_CLAIM');
            if($a['method']==='REDSYS')foreach(['redsys_payment_intent','redsys_notifications','course_payment_fiscal_link'] as $t)
                self::check(!self::read($d,'SELECT DS_ORDER FROM '.MigrationCoverage::id($t).' WHERE DS_ORDER=? LIMIT 1',[$r]),'ECON_NATIVE_RECEIPT');
        }
    }
    static function settlement(array $db,array $spec,array $a,array $s):array{
        self::refClear($db['SIF'],$a);$ids=array_values(array_unique(array_column($a['parts'],'student')));
        $members=self::members($db,$spec,$ids,$s['environment']);$docs=[];$lines=[];$relations=[];$uuids=[];$funds=[];
        $targets=array_unique(array_column($a['parts'],'invoice'));$all=$targets;
        if($a['kind']==='REFUND')$all[]=$a['original'];
        foreach(array_unique($all) as $i){
            $src=self::one(self::read($db['GESTIO'],'SELECT * FROM factures WHERE id=?',[$i]),'ECON_SOURCE_INVOICE');
            $f=self::one(MigrationCoverageSupport::coverage($db['SIF'],[$i])[$i]??[],'ECON_DOCUMENT_CLAIM');$u=$f['UUID_FACTURA'];
            self::check(MigrationCoverageSupport::goodCoverage([$f],$i)&&MigrationCoverageSupport::fieldMatch($f,
                ['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL']),'ECON_DOCUMENT_DRIFT');
            // No partial historical or native allocation is inferred. Existing allocations go to the specialist owner.
            if(in_array($i,$targets,true))self::check(!self::read($db['SIF'],'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1',[$u]),'ECON_PRIOR_ALLOCATION');
            $uuids[$i]=$u;
            $family=MigrationEconomic::dbId($src['factura_relacionada']);
            $rel=self::one(self::read($db['SIF'],"SELECT FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? AND RELATION_TYPE='HISTORIC_LINK'",[$u,$i]),'ECON_SOURCE_RELATION');
            self::check((int)$rel['FACTURA_RELACIONADA']===$family,'ECON_SOURCE_RELATION');
            $docs[$i]=['claim_exact'=>true,'family'=>$family,'total'=>MigrationEconomic::dbCents($f['TOTAL']),
                'series'=>$f['TIPUS_SERIE'],'recipient'=>$f['BILLING_NIF_CIF'],'digest'=>MigrationEconomic::hash($src)];
            self::check(is_string($docs[$i]['recipient'])&&trim($docs[$i]['recipient'])!=='','ECON_RECIPIENT');
            foreach(self::read($db['SIF'],'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE',[$u]) as $l){
                $o=MigrationEconomic::dbId($l['ORDRE']);self::check(!isset($lines[$i][$o])&&$l['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES','ECON_LINE_SOURCE');
                $lines[$i][$o]=['id'=>MigrationEconomic::dbId($l['ID']),'source_id'=>(int)$l['SOURCE_ID'],'total'=>MigrationEconomic::dbCents($l['TOTAL'])];
            }
            foreach(self::read($db['SIF'],"SELECT SOURCE_ID,ID_FACTURA_LINIA,FACTURA_RELACIONADA,IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN'",[$u]) as $r){
                $m=(int)$r['SOURCE_ID'];if(!isset($members[$m]))continue;
                self::check(!isset($relations[$i][$m])&&(int)$r['FACTURA_RELACIONADA']===$family&&(int)$r['IDPAG']===$a['idpag'],'ECON_MEMBER_RELATION');
                $relations[$i][$m]=['line_id'=>$r['ID_FACTURA_LINIA']===null?null:(int)$r['ID_FACTURA_LINIA']];
            }
        }
        if($a['kind']==='REFUND'){
            $o=$uuids[$a['original']];$r=$uuids[$a['rectifier']];
            self::one(self::read($db['SIF'],'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? AND UUID_FACTURA_RECTIFICADA=?',[$r,$o]),'ECON_RECTIFICATION');
            self::check(!self::read($db['SIF'],'SELECT ID FROM credit_balance WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 1',[$r]),'ECON_PRIOR_CREDIT');
            $docs[$a['rectifier']]['rectifies']=$a['original'];
            foreach($a['funds'] as $u=>$n){
                $f=self::one(self::read($db['SIF'],'SELECT MOVEMENT_TYPE,ID_INSC_DESTI,UUID_PAYMENT,UUID_FACTURA,UUID_CREDIT,IMPORT,CURRENCY FROM enrollment_fund_movement WHERE UUID_MOVEMENT=?',[$u]),'ECON_FUND_SOURCE');
                // Conservative subset: only original direct roots; transferred/compensated lots go to specialist review.
                self::check($f['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$f['UUID_FACTURA']===$o&&$f['UUID_CREDIT']===null&&$f['CURRENCY']==='EUR'
                    &&(int)$f['ID_INSC_DESTI']===$a['origin']&&MigrationEconomic::uuid($f['UUID_PAYMENT']),'ECON_FUND_SOURCE');
                self::one(self::read($db['SIF'],"SELECT UUID_PAYMENT FROM payment_transaction WHERE UUID_PAYMENT=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT='CHARGE'",[$f['UUID_PAYMENT']]),'ECON_FUND_PAYMENT');
                self::one(self::read($db['SIF'],'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_PAYMENT=? AND UUID_FACTURA=?',[$f['UUID_PAYMENT'],$o]),'ECON_FUND_ALLOCATION');
                foreach(['shared_receipt_fund_ownership','uc090_family_payer_lot_reservation'] as $t)
                    self::check(!self::read($db['SIF'],'SELECT UUID_MOVEMENT FROM '.MigrationCoverage::id($t).' WHERE UUID_MOVEMENT=? LIMIT 1',[$u]),'ECON_FUND_SPECIALIST');
                $used=self::read($db['SIF'],'SELECT COALESCE(SUM(IMPORT),0) AS n FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=?',[$u])[0]['n'];
                $funds[$u]=['safe'=>true,'member'=>(int)$f['ID_INSC_DESTI'],'available'=>MigrationEconomic::dbCents($f['IMPORT'])-MigrationEconomic::dbCents($used)];
            }
        }
        return MigrationEconomic::confirmReceipt($a,$docs,$members,$lines,$relations,$s['taken'],$funds);
    }
    static function price(array $db,array $spec,array $a,array $s):array{
        $ids=array_map('intval',array_column(self::read($db['GESTIO'],'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 101',[$a['idpag']]),'ID'));
        self::check($ids&&count($ids)<=100,'ECON_PRICE_FAMILY');
        $webids=array_map('intval',array_column(self::read($db['WEB'],'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 101',[$a['idpag']]),'ID'));
        self::check($ids===$webids,'ECON_PRICE_WEB_FAMILY');
        $members=self::members($db,$spec,$ids,$s['environment']);
        foreach(['course_enrollment_pricing_snapshot','usoc_affiliate_enrollment_price_snapshot'] as $t)
            self::check(!self::read($db['WEB'],'SELECT ID_INSC FROM '.MigrationCoverage::id($t).' WHERE IDPAG=? LIMIT 1',[$a['idpag']]),'ECON_PRICE_PRESENT');
        $courses=[];
        foreach($a['members'] as $m){
            $r=self::one(self::read($db['WEB'],'SELECT `ANY`,MES,CURS FROM inscripcions WHERE ID=?',[$m['student']]),'ECON_PRICE_MEMBER');
            $course=self::one(self::read($db['WEB'],'SELECT ID_CURS,ID_PREU FROM curs WHERE `ANY`=? AND MES=? AND CURS=?',[$r['ANY'],$r['MES'],$r['CURS']]),'ECON_PRICE_COURSE');
            $courses[]=(string)$course['ID_CURS'];
            if(isset($m['affiliate']))self::one(self::read($db['WEB'],'SELECT ID FROM descomptes WHERE ID=? AND TIPUS=4 AND ID_PREU=?',[$m['affiliate'],$course['ID_PREU']]),'ECON_PRICE_AFFILIATE');
            else self::one(self::read($db['WEB'],'SELECT ID FROM promocions WHERE ID=? AND CODI_DESCOMPTE=?',[$m['promotion'],$m['code']]),'ECON_PRICE_PROMOTION');
        }
        if($a['type']==='PACK'){
            $pack=array_map('strval',array_column(self::read($db['WEB'],'SELECT ID_CURS FROM packs WHERE ID_PACK=? ORDER BY ID_CURS',[$a['pack']]),'ID_CURS'));
            sort($pack);sort($courses);self::check($pack===$courses,'ECON_PRICE_PACK');
        }elseif($a['type']==='GRUP'){
            $payer=self::one(self::read($db['WEB'],'SELECT ID,DNI FROM respGrups WHERE IDPAG=?',[$a['idpag']]),'ECON_PRICE_PAYER');
            self::check((int)$payer['ID']===$a['payer']&&trim($payer['DNI'])!=='','ECON_PRICE_PAYER');
        }
        return MigrationEconomic::confirmPrice($a,$members);
    }
    static function review(array $db,array $spec,array &$s,array $reviews,string $root):void{
        $index=$s['review_index'];if(!isset($reviews[$index])){$s['phase']='PROJECTIONS';return;}
        $s['review_index']++;$h=$reviews[$index];
        try{
            self::check(MigrationEconomic::hex($h),'ECON_PROOF');$p=econPrivateBytes($root.'/proofs/'.$h,1048576,$h);
            $proof=json_decode($p,true,64,JSON_THROW_ON_ERROR);
            self::check(is_array($proof)&&MigrationEconomic::hex($proof['original_artifact']??null),'ECON_PROOF_ARTIFACT');
            econPrivateBytes($root.'/originals/'.$proof['original_artifact'],33554432,$proof['original_artifact']);
            $type=$proof['decision']['kind']??null;
            if($type==='PRICE')$e=self::price($db,$spec,MigrationEconomic::pricing($proof,$h),$s);
            else{
                $a=MigrationEconomic::receipt($proof,$h);
                $e=self::settlement($db,$spec,$a,$s);
            }
            if($s['environment']==='production'){
                self::check($s['prior_plans_verified'],'ECON_PRIOR_PLANS');
                $key=$e['kind']==='EVENT'?hash('sha256',$e['decision']['kind'].'|'.$e['decision']['ref']):MigrationEconomic::hash(['production','PRICE',$e['decision']['idpag']]);
                $role=$e['kind']==='EVENT'?'SIF':'WEB';
                self::check(!self::read($db[$role],'SELECT job_key FROM prisma_migration_v3 WHERE job_key=? OR evidence=? LIMIT 1',[$key,$h]),'ECON_JOURNAL_EXISTS');
            }
            MigrationEconomic::reserve($e,$s['seen'],$s['taken']);
            // Never emit an approved plan: canonical entry is wrapped in a non-executable review envelope.
            $s['decision_candidates'][]=['entry'=>$e,'prior_plans_verified'=>$s['prior_plans_verified'],'fresh_recheck_required'=>true,'apply_authorized'=>false];
            self::count($s,'REVIEWED_'.$type.'_CANDIDATE');
        }catch(DomainException $e){$s['review_issues'][]=['proof'=>$h,'code'=>econCode($e),'route'=>($type??null)==='REFUND'?'REFUND_OWNER':'EVIDENCE_OWNER'];self::count($s,'REVIEW_REJECTED');}
        catch(JsonException|TypeError $e){$s['review_issues'][]=['proof'=>$h,'code'=>'ECON_PROOF_FORMAT'];self::count($s,'REVIEW_REJECTED');}
    }
    static function step(array $db,array $meta,array $spec,array &$s,array $reviews,string $root):void{
        switch($s['phase']){
            case 'CENSUS':self::census($db,$meta,$s);break;
            case 'PAYMENTS':self::paymentPage($db,$spec,$s);break;
            case 'ORPHANS':self::orphanPage($db,$s);break;
            case 'BEFORE':self::before($db,$spec,$s);break;
            case 'REVIEW':self::review($db,$spec,$s,$reviews,$root);break;
            case 'PROJECTIONS':
                $t=MigrationEconomicProjection::targets()[$s['projection_index']]??null;
                if($t===null){$s['phase']='FINISHED';break;}
                $s['projections'][]=MigrationEconomicProjection::observe($db,$meta,$t);$s['projection_index']++;break;
            default:throw new DomainException('ECON_PHASE');
        }
        $s['steps']++;
    }
}

