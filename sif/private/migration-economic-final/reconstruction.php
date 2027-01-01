<?php
declare(strict_types=1);

use Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository as FundLinks;
use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository as LotIdentity;
use Prisma\Sif\Repository\OperationLineInvoiceLinkRepository as OperationLinks;
use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy as TemporalPolicy;
use Prisma\Sif\Repository\TemporalCourseStackedSnapshotPolicy as StackPolicy;

/** Migration-only append of verified derived records. Never issues an invoice,
 * claims a coupon, creates an operation, moves money or changes a runtime flag.
 * Called exclusively under EconomicFinalExecutor's sealed batch and freeze. */
final class EconomicFinalReconstruction
{
    const KINDS=['FUND_PARTITION','OPERATION_LINK','TEMPORAL_RESTORE'];
    const TEMPORAL=['ID_INSC','IDPAG','ID_PREU','TIPUS','DESCOMPTE_ID','CURS_SCOPE','MES_SCOPE','ENROLLMENT_COURSE_CODE','ENROLLMENT_HOURS','ENROLLMENT_EDITION','RULE_VALID_FROM_EPOCH','RULE_VALID_TO_EPOCH','RULE_EVALUATED_AT_EPOCH','PERCENTATGE','BASE_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT','RULE_FINGERPRINT','CREATED_AT'];
    const STACK=['ID_INSC','IDPAG','TEMPORAL_RULE_FINGERPRINT','COUPON_ROW_FINGERPRINT','QUOTE_FINGERPRINT','COUPON_ID','COUPON_CODE','COUPON_ACUM','COUPON_MODE','COUPON_PERCENT','BASE_AMOUNT','TEMPORAL_NET_AMOUNT','TEMPORAL_DISCOUNT_AMOUNT','COUPON_BASIS_AMOUNT','COUPON_DISCOUNT_AMOUNT','TOTAL_DISCOUNT_AMOUNT','FINAL_NET_AMOUNT','COMPOSITE_FINGERPRINT','CREATED_AT'];
    static function need(bool $ok,string $why):void{EconomicFinalBatch::need($ok,$why);}
    static function read(PDO $d,string $sql,array $args=[]):array{
        // Fixed private queries; unlike the census, writes are protected by
        // live locking reads inside the already-frozen migration transaction.
        self::need($d->inTransaction()&&preg_match('/^SELECT /D',$sql)===1&&!str_contains($sql,';'),'REBUILD_READ');
        $q=$d->prepare($sql);self::need($q instanceof PDOStatement&&$q->execute($args),'REBUILD_READ');
        $r=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $r;
    }
    static function one(array $a,string $why):array{return MigrationEconomicRuntime::one($a,$why);}
    static function role(string $kind):string{return $kind==='TEMPORAL_RESTORE'?'web':'factures';}
    static function key(array $e):string{return $e['kind'].':'.$e['identity'];}
    static function command(string $proof):string{
        self::need(MigrationEconomic::hex($proof),'REBUILD_PROOF');
        $h=hash('sha256','PRISMA_MIGRATION_FUND_BINDING_V1|'.$proof);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
    }
    /** Private review queue, never a proof or authorization. The prior census
     * only nominates a candidate; the sealed writer re-reads the live graph. */
    static function candidateQueue(array $candidates):array{
        self::need(array_is_list($candidates)&&count($candidates)<=MigrationEconomic::MAX_SOURCE,'REBUILD_CANDIDATE_LIMIT');
        $out=[];$seen=[];
        foreach($candidates as $c){
            self::need(is_array($c)&&($c['apply_authorized']??null)===false&&($c['requires_fresh_recheck']??null)===true&&MigrationEconomic::hex($c['evidence_sha256']??null),'REBUILD_CANDIDATE');
            if(($c['status']??null)==='FUND_PARTITION_OWNER_CANDIDATE'){
                self::need(MigrationEconomic::uuid($c['payment']??null)&&is_array($c['bindings']??null)&&array_is_list($c['bindings'])&&count($c['bindings'])>0&&count($c['bindings'])<=200,'REBUILD_CANDIDATE_FUND');
                $r=['kind'=>'FUND_PARTITION','identity'=>$c['payment'],'bindings_sha256'=>MigrationEconomic::hash($c['bindings'])];
            }elseif(($c['status']??null)==='BEFORE_OWNER_CANDIDATE'){
                $r=['kind'=>'BEFORE_PAYMENT','identity'=>(string)MigrationEconomic::id($c['invoice'])];
            }else self::need(false,'REBUILD_CANDIDATE_KIND');
            $key=self::key($r);self::need(!isset($seen[$key]),'REBUILD_CANDIDATE_DUPLICATE');$seen[$key]=true;
            $out[]=$r+['source_evidence_sha256'=>$c['evidence_sha256'],'requires_original_review'=>true,'apply_authorized'=>false];
        }return $out;
    }
    static function proof(array $p):array{
        $a=$p['decision'];$k=$a['kind']??null;
        self::need(in_array($k,self::KINDS,true),'REBUILD_KIND');
        if($k==='FUND_PARTITION'){
            MigrationEconomic::keys($a,['kind','payment','method','ref','idpag','amount','date','bindings_sha256']);
            self::need(in_array($p['artifact_kind'],['REDSYS_SETTLEMENT','BANK_SETTLEMENT'],true)
                &&($a['method']==='REDSYS'?$p['artifact_kind']==='REDSYS_SETTLEMENT':$p['artifact_kind']==='BANK_SETTLEMENT')
                &&MigrationEconomic::uuid($a['payment'])&&MigrationEconomic::hex($a['bindings_sha256'])
                &&MigrationEconomic::timestamp($a['date'])&&MigrationEconomic::cents($a['amount'])>0,'REBUILD_FUND_PROOF');
            MigrationEconomic::ref($a['method'],$a['ref']);MigrationEconomic::id($a['idpag']);
        }elseif($k==='OPERATION_LINK'){
            MigrationEconomic::keys($a,['kind','operation','commercial_line','invoice','line','student','amount']);
            self::need($p['artifact_kind']==='ORIGINAL_OPERATION_LINE_LINK'&&MigrationEconomic::uuid($a['operation'])&&MigrationEconomic::uuid($a['commercial_line'])
                &&MigrationEconomic::cents($a['amount'])>0,'REBUILD_OPERATION_PROOF');
            foreach(['invoice','line','student'] as $f)MigrationEconomic::id($a[$f]);
        }else{
            MigrationEconomic::keys($a,['kind','student','stacked']);
            self::need($p['artifact_kind']==='ORIGINAL_WEB_PROMOTION_SNAPSHOT'&&is_bool($a['stacked']),'REBUILD_TEMPORAL_PROOF');
            MigrationEconomic::id($a['student']);
        }
        return $a;
    }
    static function state(array $actual,array $expected):bool{
        if(!$actual)return false;
        self::need($actual===$expected,'REBUILD_EXISTING_CONFLICT');
        return true;
    }
    /** Database values must equal the original values, including original
     * creation time. No recalculation from current tariff or coupon catalogue. */
    static function row(array $row,array $cols):array{
        MigrationEconomic::keys($row,$cols);
        $r=[];foreach($cols as $c){
            $v=$row[$c];self::need($v===null||is_int($v)||is_string($v),'REBUILD_ROW_VALUE');
            $r[$c]=$v===null?null:(string)$v;
        }return $r;
    }
    static function snapshots(array $a,array $artifact,array $member):array{
        MigrationEconomic::keys($artifact,['format','environment','temporal','stacked']);
        self::need($artifact['format']==='PRISMA_ORIGINAL_WEB_PROMOTION_SNAPSHOT_V1'&&$artifact['environment']==='production'
            &&is_array($artifact['temporal'])&&($a['stacked']?is_array($artifact['stacked']):$artifact['stacked']===null),'REBUILD_SNAPSHOT_ORIGINAL');
        $t=self::row($artifact['temporal'],self::TEMPORAL);$s=$a['stacked']?self::row($artifact['stacked'],self::STACK):null;
        $id=$a['student'];$idpag=MigrationEconomic::dbId($member['IDPAG']);
        self::need(MigrationEconomic::dbId($member['ID'])===$id&&MigrationEconomic::dbId($t['ID_INSC'])===$id&&MigrationEconomic::timestamp($t['CREATED_AT']),'REBUILD_TEMPORAL_MEMBER');
        if($s!==null){
            self::need(MigrationEconomic::dbId($s['ID_INSC'])===$id&&MigrationEconomic::timestamp($s['CREATED_AT']),'REBUILD_STACK_MEMBER');
            StackPolicy::fromRows($s,$t,$member,[],$idpag);
        }else TemporalPolicy::fromRow($t,$member,[],$idpag);
        return ['temporal'=>$t,'stacked'=>$s];
    }
    static function schema(PDO $d,string $table):void{
        $r=self::one(self::read($d,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE=\'BASE TABLE\'',[$table]),'REBUILD_SCHEMA');
        self::need(strtoupper((string)$r['ENGINE'])==='INNODB','REBUILD_SCHEMA_ENGINE');
    }
    static function snapshotRows(PDO $d,string $table,array $cols,int $id):array{
        self::schema($d,$table);
        $pk=self::read($d,"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME='PRIMARY' ORDER BY SEQ_IN_INDEX",[$table]);
        self::need(array_column($pk,'COLUMN_NAME')===['ID_INSC'],'REBUILD_SNAPSHOT_PK');
        // All table/column names come from fixed constants in this class.
        $rows=self::read($d,'SELECT '.implode(',',$cols).' FROM '.$table.' WHERE ID_INSC=? FOR UPDATE',[$id]);
        return array_map(fn($r)=>self::row($r,$cols),$rows);
    }
    static function temporal(array $db,array $spec,array $a,array $artifact,string $h):array{
        $id=$a['student'];$d=$db['WEB'];
        $m=MigrationEconomicRuntime::members($db,$spec,[$id],'production');
        $member=self::one(self::read($d,'SELECT ID,IDPAG,A_PAGAR,TIPUS_DESC,CURS,MES FROM inscripcions WHERE ID=? FOR UPDATE',[$id]),'REBUILD_TEMPORAL_MEMBER');
        $original=self::snapshots($a,$artifact,$member);
        $t=self::snapshotRows($d,'course_enrollment_temporal_snapshot',self::TEMPORAL,$id);
        $s=self::snapshotRows($d,'course_enrollment_stacked_coupon_snapshot',self::STACK,$id);
        $expectedT=[$original['temporal']];$expectedS=$original['stacked']===null?[]:[$original['stacked']];
        // Never patch a half-restored pair or overwrite an existing snapshot.
        $existing=self::state($t||$s?[$t,$s]:[],[$expectedT,$expectedS]);
        return ['kind'=>$a['kind'],'identity'=>(string)$id,'existing'=>$existing,'original'=>$original,
            'body_hash'=>MigrationEconomic::hash([$a,$h,$m,$member,$original])];
    }
    static function operation(array $db,array $spec,array $a,string $h):array{
        $d=$db['SIF'];$i=$a['invoice'];$id=$a['student'];
        $m=MigrationEconomicRuntime::members($db,$spec,[$id],'production');
        $src=self::one(self::read($db['GESTIO'],'SELECT id,num,import,E_FACT,factura_relacionada,tipus FROM factures WHERE id=?',[$i]),'REBUILD_OPERATION_ORIGINAL');
        $f=self::one(MigrationCoverageSupport::coverage($d,[$i])[$i]??[],'REBUILD_OPERATION_DOCUMENT');
        $u=$f['UUID_FACTURA'];$amount=MigrationEconomic::cents($a['amount']);
        self::need(MigrationCoverageSupport::goodCoverage([$f],$i)&&$f['TIPUS_SERIE']==='A'&&$src['tipus']==='A'
            &&MigrationCoverageSupport::fieldMatch($f,['NUM_VISIBLE'=>$src['num'],'TOTAL'=>$src['import'],'E_FACT'=>$src['E_FACT']],['TOTAL'])
            &&MigrationEconomic::dbCents($f['TOTAL'])===$amount&&$m[$id]['family']===(int)$src['factura_relacionada'],'REBUILD_OPERATION_DOCUMENT');
        self::schema($d,'operation_line_invoice_link');
        $op=self::one(self::read($d,'SELECT UUID_OPERATION,UUID_FACTURA,SOURCE_TYPE,SOURCE_ID,CURRENCY,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$a['operation']]),'REBUILD_OPERATION_MISSING');
        self::need($op['UUID_FACTURA']===$u&&$op['CURRENCY']==='EUR'&&in_array($op['SOURCE_TYPE'],['CURS','CURS_PAYMENT','INSCRIPCIO'],true)
            &&(string)$op['SOURCE_ID']===(string)$id&&MigrationEconomic::dbCents($op['NET_AMOUNT'])===$amount,'REBUILD_OPERATION_SCOPE');
        $opScope=self::one(self::read($d,'SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$u]),'REBUILD_OPERATION_COMPETING');
        self::need($opScope['UUID_OPERATION']===$a['operation'],'REBUILD_OPERATION_COMPETING');
        $cl=self::one(self::read($d,'SELECT UUID_LINE,NET_AMOUNT FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY UUID_LINE LIMIT 2 FOR UPDATE',[$a['operation']]),'REBUILD_OPERATION_MULTILINE');
        self::need($cl['UUID_LINE']===$a['commercial_line']&&MigrationEconomic::dbCents($cl['NET_AMOUNT'])===$amount,'REBUILD_OPERATION_LINE');
        $l=self::one(self::read($d,'SELECT ID,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$u]),'REBUILD_DOCUMENT_MULTILINE');
        self::need((int)$l['ORDRE']===$a['line']&&$l['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&(string)$l['SOURCE_ID']===(string)$i&&MigrationEconomic::dbCents($l['TOTAL'])===$amount,'REBUILD_DOCUMENT_LINE');
        $r=self::one(self::read($d,"SELECT SOURCE_ID,IDPAG,ID_FACTURA_LINIA,FACTURA_RELACIONADA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' LIMIT 2 FOR UPDATE",[$u]),'REBUILD_OPERATION_RELATION');
        self::need((string)$r['SOURCE_ID']===(string)$id&&(int)$r['IDPAG']===$m[$id]['idpag']&&(int)$r['FACTURA_RELACIONADA']===$m[$id]['family']
            &&($r['ID_FACTURA_LINIA']===null||(int)$r['ID_FACTURA_LINIA']===(int)$l['ID']),'REBUILD_OPERATION_RELATION');
        self::need(!self::read($d,'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1',[$u]),'REBUILD_OPERATION_RECTIFIED');
        $line=MigrationEconomic::dbId($l['ID']);
        $links=self::read($d,'SELECT UUID_LINE,FACTURA_LINE_ID,LINK_TYPE,LINKED_AMOUNT FROM operation_line_invoice_link WHERE UUID_LINE=? OR FACTURA_LINE_ID=? FOR UPDATE',[$a['commercial_line'],$line]);
        $expected=[['UUID_LINE'=>$a['commercial_line'],'FACTURA_LINE_ID'=>(string)$line,'LINK_TYPE'=>'MATERIALISED_AS','LINKED_AMOUNT'=>MigrationEconomic::money($amount)]];
        $links=array_map(fn($v)=>array_map('strval',$v),$links);
        return ['kind'=>$a['kind'],'identity'=>$a['commercial_line'],'existing'=>self::state($links,$expected),'commercial_line'=>$a['commercial_line'],'line'=>$line,'amount'=>$a['amount'],
            'body_hash'=>MigrationEconomic::hash([$h,$a,$m,$src,$f,$op,$cl,$l,$r])];
    }
    /** Stable native projection rows, with a migration command ID derived from
     * the reviewed proof, not an invented business operation or payment UUID. */
    static function fundRows(array $bindings,string $command):array{
        $groups=[];foreach($bindings as $b)$groups[$b['uuid_movement']][]=$b;
        $out=[];foreach($groups as $u=>$bs)foreach($bs as $b){
            $split=count($bs)>1;
            $out[]=['UUID_MOVEMENT'=>$u,'UUID_FACTURA'=>$b['uuid_factura'],'ID_FACTURA_LINIA'=>(string)$b['invoice_line_id'],
                'IMPORT'=>$b['amount'],'COMMAND_ID'=>$command,'UUID_LOT'=>$split?LotIdentity::lotUuid($u,$b['invoice_line_id']):null];
        }
        return $out;
    }
    static function fundExisting(PDO $d,array $roots,array $alloc):array{
        $ids=array_column($roots,'UUID_MOVEMENT');$docs=array_column($alloc,'UUID_FACTURA');
        self::need($ids&&$docs,'REBUILD_FUND_SCOPE');
        $ph=fn($v)=>implode(',',array_fill(0,count($v),'?'));
        $rs=[];
        foreach(['historical_fund_fiscal_link','historical_fund_fiscal_slice'] as $t){
            self::schema($d,$t);
            $sql=$t==='historical_fund_fiscal_link'?
                'SELECT l.UUID_MOVEMENT,l.UUID_FACTURA,l.ID_FACTURA_LINIA,m.IMPORT,l.COMMAND_ID,NULL AS UUID_LOT FROM historical_fund_fiscal_link l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT':
                'SELECT l.UUID_MOVEMENT,l.UUID_FACTURA,l.ID_FACTURA_LINIA,l.IMPORT,l.COMMAND_ID,l.UUID_LOT FROM historical_fund_fiscal_slice l';
            foreach(self::read($d,$sql.' WHERE l.UUID_MOVEMENT IN ('.$ph($ids).') OR l.UUID_FACTURA IN ('.$ph($docs).') FOR UPDATE',[...$ids,...$docs]) as $r)
                $rs[]=self::row($r,['UUID_MOVEMENT','UUID_FACTURA','ID_FACTURA_LINIA','IMPORT','COMMAND_ID','UUID_LOT']);
        }
        usort($rs,fn($a,$b)=>strcmp($a['UUID_MOVEMENT'],$b['UUID_MOVEMENT'])?:((int)$a['ID_FACTURA_LINIA']<=>(int)$b['ID_FACTURA_LINIA']));
        return $rs;
    }
    static function fund(array $db,array $spec,array $a,string $h):array{
        $d=$db['SIF'];$u=$a['payment'];
        FundLinks::assertInstalled($d);
        self::need(FundLinks::sliceInstalled($d),'REBUILD_FUND_SLICE_SCHEMA');
        LotIdentity::assertInstalled($d);
        $p=self::one(self::read($d,'SELECT UUID_PAYMENT,ESTAT,TIPUS_MOVIMENT,METODE,DS_ORDER,REFERENCIA_BANCARIA,IDPAG,IMPORT,DATA_MOVIMENT,SOURCE_CHANNEL FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE',[$u]),'REBUILD_FUND_PAYMENT');
        self::need($p['ESTAT']==='CONFIRMED'&&$p['TIPUS_MOVIMENT']==='CHARGE'&&$p['SOURCE_CHANNEL']==='MIGRATION'&&$p['METODE']===$a['method']
            &&($a['method']==='REDSYS'?$p['DS_ORDER']===$a['ref']:$p['REFERENCIA_BANCARIA']===$a['ref'])
            &&(int)$p['IDPAG']===$a['idpag']&&MigrationEconomic::dbCents($p['IMPORT'])===MigrationEconomic::cents($a['amount'])
            &&in_array($p['DATA_MOVIMENT'],[$a['date'],$a['date'].'.000000'],true),'REBUILD_FUND_RECEIPT');
        $alloc=self::read($d,'SELECT UUID_FACTURA,UUID_PAYMENT,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA LIMIT 101 FOR UPDATE',[$u]);
        $roots=self::read($d,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 65 FOR UPDATE',[$u]);
        self::need(count($alloc)>0&&count($alloc)<=100&&count($roots)>0&&count($roots)<=64,'REBUILD_FUND_SCOPE');
        $sum=0;foreach($roots as $r){
            foreach(['ID_INSC_ORIGEN','UUID_CREDIT','REVERSES_UUID_MOVEMENT','UUID_OPERATION','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $f)self::need(array_key_exists($f,$r)&&$r[$f]===null,'REBUILD_FUND_LINEAGE');
            $sum+=MigrationEconomic::dbCents($r['IMPORT']);
            self::need(!self::read($d,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$r['UUID_MOVEMENT']]),'REBUILD_FUND_REVERSED');
            // No current or prior pending-refund reservation, even when its runtime flag is OFF.
            self::schema($d,'pending_refund_lot');
            self::need(!self::read($d,'SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? LIMIT 1 FOR UPDATE',[$r['UUID_MOVEMENT']]),'REBUILD_FUND_RESERVED');
        }
        self::need($sum===MigrationEconomic::cents($a['amount']),'REBUILD_FUND_TOTAL');
        $actual=self::fundExisting($d,$roots,$alloc);
        // Existing rows may be considered only for exact post-commit verification.
        // The original immutable graph remains the sole input to the solver.
        $memberIds=array_values(array_unique(array_map(fn($r)=>MigrationEconomic::dbId($r['ID_INSC_DESTI']),$roots)));
        $members=MigrationEconomicRuntime::members($db,$spec,$memberIds,'production');
        foreach($members as $m)self::need($m['idpag']===$a['idpag'],'REBUILD_FUND_IDPAG');
        foreach($alloc as $ar)foreach(self::read($d,"SELECT SOURCE_ID,IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' FOR UPDATE",[$ar['UUID_FACTURA']]) as $r)
            self::need(isset($members[(int)$r['SOURCE_ID']])&&(int)$r['IDPAG']===$a['idpag'],'REBUILD_FUND_RELATION');
        $candidate=MigrationEconomicRuntime::partition($db,$spec,$p,$alloc,$roots,'production',$actual!==[]);
        $bind=$candidate['bindings'];
        self::need(MigrationEconomic::hash($bind)===$a['bindings_sha256'],'REBUILD_FUND_PARTITION_CHANGED');
        FundLinks::project($roots,$bind);
        $expected=self::fundRows($bind,self::command($h));
        $existing=self::state($actual,$expected);
        foreach($expected as $r)if($r['UUID_LOT']!==null)
            self::need(!self::read($d,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$r['UUID_LOT']]),'REBUILD_FUND_LOT_COLLISION');
        return ['kind'=>$a['kind'],'identity'=>$u,'existing'=>$existing,'rows'=>$expected,
            'body_hash'=>MigrationEconomic::hash([$a,$h,$candidate['evidence_sha256'],$expected])];
    }
    static function prepare(array $db,array $spec,array $p,string $h,string $artifact):array{
        $a=self::proof($p);
        return match($a['kind']){
            'FUND_PARTITION'=>self::fund($db,$spec,$a,$h),
            'OPERATION_LINK'=>self::operation($db,$spec,$a,$h),
            'TEMPORAL_RESTORE'=>self::temporal($db,$spec,$a,json_decode($artifact,true,64,JSON_THROW_ON_ERROR),$h)
        };
    }
    static function insert(PDO $d,string $table,array $row):void{
        // Call sites pass closed columns and fixed table names, never evidence-supplied SQL.
        self::need($d->inTransaction(),'REBUILD_TX');
        $q=$d->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')');
        self::need($q instanceof PDOStatement&&$q->execute(array_values($row))&&$q->rowCount()===1,'REBUILD_INSERT');
    }
    static function apply(PDO $d,array $e):void{
        self::need($d->inTransaction(),'REBUILD_TX');
        if($e['existing'])return;
        if($e['kind']==='OPERATION_LINK'){
            (new OperationLinks())->link($d,$e['commercial_line'],$e['line'],$e['amount'],$e['amount']);return;
        }
        if($e['kind']==='TEMPORAL_RESTORE'){
            self::insert($d,'course_enrollment_temporal_snapshot',$e['original']['temporal']);
            if($e['original']['stacked']!==null)self::insert($d,'course_enrollment_stacked_coupon_snapshot',$e['original']['stacked']);
            return;
        }
        self::need($e['kind']==='FUND_PARTITION','REBUILD_KIND');
        foreach($e['rows'] as $r){
            if($r['UUID_LOT']===null){unset($r['IMPORT'],$r['UUID_LOT']);self::insert($d,'historical_fund_fiscal_link',$r);}
            else self::insert($d,'historical_fund_fiscal_slice',$r);
        }
    }
}
