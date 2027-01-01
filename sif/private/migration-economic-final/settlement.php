<?php
declare(strict_types=1);
/** Canonical receipt preparation with cumulative line/root checks. */
final class EconomicFinalSettlement
{
    static function check(bool $ok,string $why):void{MigrationEconomic::check($ok,$why);}
    static function read(PDO $d,string $sql,array $args=[]):array{return MigrationEconomic::read($d,$sql,$args);}
    static function one(array $a,string $why):array{return MigrationEconomicRuntime::one($a,$why);}
    static function settlement(array $db,array $spec,array $a,array $s):array{
        MigrationEconomicRuntime::refClear($db['SIF'],$a);$ids=array_values(array_unique(array_column($a['parts'],'student')));
        $members=MigrationEconomicRuntime::members($db,$spec,$ids,$s['environment']);$docs=[];$lines=[];$relations=[];$uuids=[];$funds=[];$taken=$s['taken'];$priorState=[];
        $targets=array_unique(array_column($a['parts'],'invoice'));$all=$targets;
        if($a['kind']==='REFUND')$all[]=$a['original'];
        foreach(array_unique($all) as $i){
            $src=self::one(self::read($db['GESTIO'],'SELECT * FROM factures WHERE id=?',[$i]),'ECON_SOURCE_INVOICE');
            if(EconomicLegacySource::policy($a)&&$i===$a['legacy_invoice'])EconomicLegacySource::sourceCheck($src,$a);
            $f=self::one(MigrationCoverageSupport::coverage($db['SIF'],[$i])[$i]??[],'ECON_DOCUMENT_CLAIM');$u=$f['UUID_FACTURA'];
            self::check(MigrationCoverageSupport::goodCoverage([$f],$i)&&MigrationCoverageSupport::fieldMatch($f,
                ['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL']),'ECON_DOCUMENT_DRIFT');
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
            if(in_array($i,$targets,true)){
                $d=$db['SIF'];
                if(EconomicLegacySource::policy($a)){
                    self::check($a['legacy_basis']==='DEV_HISTORICAL_LEDGER'||(string)$f['EMESA_ABANS_COBRAMENT']!=='1','LEGACY_BEFORE_PAYMENT');
                    $order=trim((string)($src['num_comanda']??''));
                    if($order!==''&&$order!=='0'){self::check(count(self::read($db['GESTIO'],'SELECT id FROM factures WHERE num_comanda=? LIMIT 2',[$order]))===1,'LEGACY_SHARED_ORDER');MigrationEconomicRuntime::refClear($d,['ref'=>$order,'method'=>'REDSYS','kind'=>$a['kind']]);}
                    self::check(count(self::read($db['GESTIO'],'SELECT id FROM factures WHERE num=? LIMIT 2',[$src['num']]))===1,'LEGACY_DUPLICATE_NUMBER');
                }
                $alloc=self::read($d,'SELECT a.UUID_PAYMENT,a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,p.ESTAT,p.TIPUS_MOVIMENT,p.SOURCE_CHANNEL,p.IDEMPOTENCY_KEY,p.DATA_MOVIMENT FROM payment_allocation a LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.UUID_PAYMENT',[$u]);
                $roots=self::read($d,"SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,MOVEMENT_TYPE,CURRENCY,UUID_CREDIT,IMPORT,IDEMPOTENCY_KEY FROM enrollment_fund_movement WHERE UUID_FACTURA=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' ORDER BY UUID_MOVEMENT",[$u]);
                if(EconomicLegacySource::policy($a))self::check(!$alloc&&!$roots,'LEGACY_ALREADY_SETTLED');
                self::check($a['kind']!=='REFUND'||(!$alloc&&!$roots&&!isset($s['taken']['invoice'][$i])),'FINAL_RECTIFIER_PRIOR');
                // Check ledger identity, actual participant relation and per-line ownership of prior historical receipts.
                foreach($alloc as &$v){
                    self::check(is_string($v['IDEMPOTENCY_KEY'])&&str_starts_with($v['IDEMPOTENCY_KEY'],'MIG3|CHARGE|'),'FINAL_PRIOR_ALLOCATION_OWNER');
                    $j=self::one(self::read($d,'SELECT job_type,evidence,body_hash FROM prisma_migration_v3 WHERE job_key=?',[hash('sha256','CHARGE|'.substr($v['IDEMPOTENCY_KEY'],12))]),'FINAL_PRIOR_JOURNAL');
                    $v+=['journal_type'=>$j['job_type'],'journal_evidence'=>$j['evidence'],'journal_body'=>$j['body_hash']];
                }unset($v);
                $lineIds=[];foreach($lines[$i]??[] as $ord=>$line)$lineIds[$line['id']]=$ord;
                foreach($roots as $root){
                    $rel=self::one(self::read($d,"SELECT ID_FACTURA_LINIA,FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' AND SOURCE_ID=?",[$u,$root['ID_INSC_DESTI']]),'FINAL_PRIOR_MEMBER');
                    self::check((int)$rel['FACTURA_RELACIONADA']===$family&&((int)$rel['ID_FACTURA_LINIA']===(int)$root['ID_FACTURA_LINIA']||($rel['ID_FACTURA_LINIA']===null&&count($lineIds)===1)),'FINAL_PRIOR_MEMBER');
                }
                $prior=EconomicFinalBatch::prior($alloc,$roots,$lineIds,$u);
                $n=0;foreach($a['parts'] as $part)if($part['invoice']===$i)$n+=MigrationEconomic::cents($part['amount']);
                self::check(!isset($prior['dates'][$a['date'].'|'.$n]),'FINAL_PRIOR_DATE_AMOUNT');
                $taken['invoice'][$i]=($taken['invoice'][$i]??0)+$prior['invoice'];
                foreach($prior['line'] as $ord=>$used)$taken['line'][$i][$ord]=($taken['line'][$i][$ord]??0)+$used;
                $priorState[$i]=[$alloc,$roots];
            }
            $native=self::read($db['SIF'],"SELECT SOURCE_ID,ID_FACTURA_LINIA,FACTURA_RELACIONADA,IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN'",[$u]);
            foreach($native as $r){
                $m=(int)$r['SOURCE_ID'];if(!isset($members[$m]))continue;
                self::check(!isset($relations[$i][$m])&&(int)$r['FACTURA_RELACIONADA']===$family&&(int)$r['IDPAG']===$a['idpag'],'ECON_MEMBER_RELATION');
                $relations[$i][$m]=['line_id'=>$r['ID_FACTURA_LINIA']===null?null:(int)$r['ID_FACTURA_LINIA']];
            }
            if(EconomicLegacySource::policy($a)&&!$native&&$a['legacy_basis']==='DEV_HISTORICAL_LEDGER'){
                foreach($a['parts'] as $part)if($part['invoice']===$i&&isset($members[$part['student']],$lines[$i][$part['line']]))
                    $relations[$i][$part['student']]=['line_id'=>$lines[$i][$part['line']]['id']];
            }
            if(EconomicLegacySource::policy($a)&&!$native&&count($lines[$i]??[])===1&&!isset($relations[$i])){
                $m=EconomicLegacySource::member($db['GESTIO'],$db['WEB'],$family);$mid=(int)$m['ID'];
                if(isset($members[$mid])&&(int)$m['IDPAG']===$a['idpag'])$relations[$i][$mid]=['line_id'=>array_values($lines[$i])[0]['id']];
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
        $e=MigrationEconomic::confirmReceipt($a,$docs,$members,$lines,$relations,$taken,$funds);
        $e['live_digest']=MigrationEconomic::hash([$docs,$lines,$relations,$priorState,$funds]);return $e;
    }
}

