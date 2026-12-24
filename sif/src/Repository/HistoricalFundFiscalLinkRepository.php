<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;
use Prisma\Sif\Service\ManualWorkspaceHistoricalFiscalCommand;

/** Historical fiscal attribution is a separate append-only fact. The original
 * CHARGE, economic amount, ownership, movement UUID and hash never change. */
final class HistoricalFundFiscalLinkRepository
{
    /** No new schema dependency for installations without this migration.
     * Once migrated, readers always see links, independently of write flags. */
    public static function source(PDO $db):string
    {
        $q=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('historical_fund_fiscal_link','enrollment_fund_movement_fiscal')");
        if(!$q)throw SifException::unavailable('Historical fiscal link schema unavailable');
        $names=$q->fetchAll(PDO::FETCH_COLUMN);sort($names,SORT_STRING);
        if($names===[])return 'enrollment_fund_movement';
        if($names!==['enrollment_fund_movement_fiscal','historical_fund_fiscal_link'])
            throw SifException::unavailable('Incomplete historical fiscal link schema');
        return 'enrollment_fund_movement_fiscal';
    }

    /** Fiscal decomposition is opt-in: never multiply raw availability or
     * replace a real movement UUID with an artificial economic identity. */
    public static function sliceInstalled(PDO $db):bool
    {
        $q=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('historical_fund_fiscal_slice','historical_fund_fiscal_binding','enrollment_fund_movement_fiscal_attribution')");
        if(!$q)throw SifException::unavailable('Historical slice schema unavailable');
        $names=$q->fetchAll(PDO::FETCH_COLUMN);sort($names,SORT_STRING);
        if($names===[])return false;
        if($names!==['enrollment_fund_movement_fiscal_attribution','historical_fund_fiscal_binding','historical_fund_fiscal_slice'])
            throw SifException::unavailable('Incomplete historical slice schema');
        self::assertInstalled($db);
        return true;
    }

    public static function fiscalSource(PDO $db):string
    {
        return self::sliceInstalled($db)?'enrollment_fund_movement_fiscal_attribution':self::source($db);
    }

    public static function bindingSource(PDO $db):string
    {
        return self::sliceInstalled($db)?'historical_fund_fiscal_binding':
            '(SELECT l.*,m.IMPORT FROM historical_fund_fiscal_link l JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=l.UUID_MOVEMENT)';
    }

    /** Existing economic exit consumers do not yet have slice-level provenance.
     * Fail before writing any ambiguous ownership rather than guessing a line. */
    public static function assertNoSplitOrigin(PDO $db,int $id):void
    {
        if(!self::sliceInstalled($db))return;
        $q=$db->prepare('SELECT s.UUID_MOVEMENT FROM historical_fund_fiscal_slice s
            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=s.UUID_MOVEMENT
            WHERE m.ID_INSC_DESTI=? LIMIT 1 FOR UPDATE');
        $q->execute([$id]);
        if($q->fetchColumn()!==false)throw SifException::conflict('Original historical fiscal slices require exact exit provenance');
    }

    /** Pure projection and conservation check for all dispositions of a lot.
     * Every touched lot is fully assigned in the same transaction. */
    public static function project(array $lots,array $bindings):array
    {
        $byMovement=[];
        foreach($bindings as $b){
            $u=$b['uuid_movement']??null;$f=$b['uuid_factura']??null;$line=$b['invoice_line_id']??null;
            if(!self::uuid($u)||!self::uuid($f)||!is_int($line)||$line<1||!is_int($b['id_insc']??null)
                ||Money::cents($b['amount']??null)<=0||isset($byMovement[$u][$line]))
                throw SifException::conflict('Invalid or duplicate historical slice target');
            $byMovement[$u][$line]=$b;
        }
        $out=[];
        foreach($lots as $lot){
            $u=$lot['UUID_MOVEMENT']??null;$parts=$byMovement[$u]??null;
            if($parts===null){$out[]=$lot;continue;}
            if(($lot['UUID_FACTURA']??null)!==null||($lot['ID_FACTURA_LINIA']??null)!==null)
                throw SifException::conflict('Historical slice would replace an original fiscal pointer');
            $total=0;
            foreach($parts as $b){
                if((int)$lot['ID_INSC_DESTI']!==$b['id_insc'])throw SifException::conflict('Historical slice crosses enrollment');
                $total+=Money::cents($b['amount']);
                $part=array_replace($lot,['UUID_FACTURA'=>$b['uuid_factura'],'ID_FACTURA_LINIA'=>$b['invoice_line_id'],'IMPORT'=>$b['amount']]);
                if(count($parts)>1){$part['ORIGINAL_AMOUNT']=$lot['IMPORT'];$part['FISCAL_SLICE_ID']=$u.':'.$b['invoice_line_id'];}
                $out[]=$part;
            }
            if($total!==Money::cents($lot['IMPORT']))throw SifException::conflict('Historical slices do not conserve original lot');
            unset($byMovement[$u]);
        }
        if($byMovement!==[])throw SifException::conflict('Historical slice has no original lot');
        return $out;
    }

    /** Apply fiscal projection only to read statements; writes always use
     * the original immutable ledger. The fixed table name is not user input. */
    public static function prepareRead(PDO $db,string $sql):PDOStatement|false
    {
        if(preg_match('/^\s*SELECT\b/i',$sql)&&preg_match('/\benrollment_fund_movement\b/',$sql))
            $sql=preg_replace('/\benrollment_fund_movement\b/',self::source($db),$sql);
        return $db->prepare($sql);
    }

    /** Require the explicit migration before any fiscal sequence allocation. */
    public static function assertInstalled(PDO $db):void
    {
        if(self::source($db)!=='enrollment_fund_movement_fiscal')
            throw SifException::unavailable('Historical fiscal link migration required');
    }

    public static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}

    /** Pure evidence: one untouched direct lot per enrollment, entire receipt,
     * no fiscal pointers (even a half-populated pointer is a conflict). */
    public static function plan(string $uuid,string $amount,array $lots,array $paidByMember):array
    {
        if(!self::uuid($uuid)||$lots===[]||count($lots)>500)throw SifException::conflict('Invalid historical lot scope');
        $seen=[];$members=[];$out=[];
        foreach($lots as $lot){
            $movement=$lot['UUID_MOVEMENT']??null;$member=(int)($lot['ID_INSC_DESTI']??0);
            $n=Money::cents($lot['IMPORT']??null);
            if(!self::uuid($movement)||isset($seen[$movement])||$member<1||isset($members[$member])
                ||!array_key_exists($member,$paidByMember)||$n<=0||($lot['UUID_PAYMENT']??null)!==$uuid
                ||($lot['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'||($lot['CURRENCY']??null)!=='EUR')
                throw SifException::conflict('Original historical attribution ambiguous');
            foreach(['UUID_FACTURA','ID_FACTURA_LINIA','ID_INSC_ORIGEN','UUID_CREDIT','REVERSES_UUID_MOVEMENT'] as $field)
                if(!array_key_exists($field,$lot)||$lot[$field]!==null)throw SifException::conflict('Original lot is already linked or has another lineage');
            $seen[$movement]=true;$members[$member]=$n;
            $out[]=['uuid_movement'=>$movement,'id_insc'=>$member,'amount'=>Money::money($n)];
        }
        foreach($paidByMember as $id=>$paid)if(Money::cents($paid)!==($members[$id]??0))
            throw SifException::conflict('Original receipt does not match WEB per-member paid amounts');
        if(array_sum($members)!==Money::cents($amount))throw SifException::conflict('Historical receipt is not fully attributed');
        usort($out,static fn($a,$b)=>$a['id_insc']<=>$b['id_insc']);
        return $out;
    }

    /** No arbitrary line mapping: the original member and exact net cap
     * must match each new positive product line, not a negative discount. */
    public static function bind(array $plan,array $products):array
    {
        $byMember=[];
        foreach($products as $p){
            $id=$p['id_insc']??null;$line=$p['invoice_line_id']??null;
            if(!is_int($id)||$id<1||isset($byMember[$id])||!is_int($line)||$line<1
                ||Money::cents($p['net']??null)<=0)throw SifException::conflict('Invalid historical fiscal target');
            $byMember[$id]=$p;
        }
        $out=[];$totals=[];
        foreach($plan as $lot){
            $id=$lot['id_insc'];$p=$byMember[$id]??null;
            if(!$p)throw SifException::conflict('Original historical lot has no fiscal target');
            $totals[$id]=($totals[$id]??0)+Money::cents($lot['amount']);
            $out[]=$lot+['invoice_line_id'=>$p['invoice_line_id']];
        }
        foreach($byMember as $id=>$p)if(($totals[$id]??0)!==Money::cents($p['net']))
            throw SifException::conflict('Historical receipt differs from fiscal net line');
        return $out;
    }

    /** The family command has locked and reconciled all original lots and
     * existing fiscal line capacities before this append. */
    public function appendExisting(PDO $db,array $config,string $command,string $payment,array $bindings,bool $historicalFiscal=false):void
    {
        if(!($historicalFiscal?ManualWorkspaceHistoricalFiscalCommand::enabled($config):\Prisma\Sif\Service\ManualWorkspaceHistoricalReceiptCommand::enabled($config))||!$db->inTransaction()
            ||!self::uuid($command)||!self::uuid($payment)||$bindings===[])
            throw SifException::unavailable('Historical existing fiscal binding terminal disabled');
        self::assertInstalled($db);
        $groups=[];foreach($bindings as $b)$groups[$b['uuid_movement']][]=$b;
        ksort($groups,SORT_STRING);
        foreach($groups as $movement=>$parts){
            $q=$db->prepare('SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE');
            $q->execute([$movement]);$raw=$q->fetch(PDO::FETCH_ASSOC);
            if(!$raw||$raw['UUID_PAYMENT']!==$payment||$raw['UUID_FACTURA']!==null||$raw['ID_FACTURA_LINIA']!==null
                ||$raw['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$raw['CURRENCY']!=='EUR'
                ||$raw['ID_INSC_ORIGEN']!==null||$raw['UUID_CREDIT']!==null||$raw['REVERSES_UUID_MOVEMENT']!==null)
                throw SifException::conflict('Original historical fiscal target changed');
            self::project([$raw],$parts);
            if(\Prisma\Sif\Service\LateDiscountFamilyReservedLotFence::isReserved($db,$movement))
                throw SifException::conflict('Historical receipt reserved for original payer');
            $meta=$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pending_refund_lot'");
            if(!$meta)throw SifException::unavailable('Historical receipt reservation metadata unavailable');
            if((int)$meta->fetchColumn()===1){
                $q=$db->prepare('SELECT case_id FROM pending_refund_lot WHERE lot_uuid=? AND reserved_cents>0 LIMIT 1 FOR UPDATE');
                $q->execute([$movement]);
                if($q->fetchColumn()!==false)throw SifException::conflict('Historical receipt has an active refund reservation');
            }
            $q=$db->prepare('SELECT UUID_MOVEMENT FROM historical_fund_fiscal_link WHERE UUID_MOVEMENT=? FOR UPDATE');
            $q->execute([$movement]);if($q->fetchColumn()!==false)throw SifException::conflict('Historical lot already bound');
            $slices=self::sliceInstalled($db);
            if($slices){
                $q=$db->prepare('SELECT UUID_MOVEMENT FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=? FOR UPDATE');
                $q->execute([$movement]);if($q->fetchColumn()!==false)throw SifException::conflict('Historical lot already divided');
            }
            if(count($parts)>1&&!$slices)throw SifException::unavailable('Historical fiscal slice migration required');
            foreach($parts as $b){
                $q=$db->prepare('SELECT UUID_FACTURA,SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE ID=? FOR UPDATE');
                $q->execute([$b['invoice_line_id']]);$r=$q->fetch(PDO::FETCH_ASSOC);
                if(!$r||$r['UUID_FACTURA']!==$b['uuid_factura']||!in_array($r['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)
                    ||(string)$r['SOURCE_ID']!==(string)$b['id_insc'])
                    throw SifException::conflict('Historical slice target line changed');
                if(count($parts)>1){
                    HistoricalFiscalLotProvenanceRepository::assertInstalled($db);
                    $logical=HistoricalFiscalLotProvenanceRepository::lotUuid($movement,$b['invoice_line_id']);
                    $collision=$db->prepare('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE');
                    $collision->execute([$logical]);if($collision->fetchColumn()!==false)throw SifException::conflict('Historical fiscal lot identity collision');
                    $q=$db->prepare('INSERT INTO historical_fund_fiscal_slice (UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,IMPORT,COMMAND_ID,UUID_LOT) VALUES (?,?,?,?,?,?)');
                    $args=[$movement,$b['uuid_factura'],$b['invoice_line_id'],$b['amount'],$command,$logical];
                }else{
                    $q=$db->prepare('INSERT INTO historical_fund_fiscal_link (UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,COMMAND_ID) VALUES (?,?,?,?)');
                    $args=[$movement,$b['uuid_factura'],$b['invoice_line_id'],$command];
                }
                if(!$q->execute($args)||$q->rowCount()!==1)throw SifException::conflict('Historical fiscal binding not persisted');
            }
        }
    }

    public function append(PDO $db,array $config,string $command,string $payment,string $invoice,array $plan,bool $shared,array $existing=[]):array
    {
        if(!ManualWorkspaceHistoricalFiscalCommand::enabled($config)||!$db->inTransaction()
            ||!self::uuid($command)||!self::uuid($payment)||!self::uuid($invoice))
            throw SifException::unavailable('Historical fiscal attribution terminal disabled');
        self::assertInstalled($db);
        $q=$db->prepare("SELECT ID,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' ORDER BY ID FOR UPDATE");
        $q->execute([$invoice]);$lines=$q->fetchAll(PDO::FETCH_ASSOC);
        $products=[];
        foreach($lines as $l){
            $net=$l['TOTAL'];
            if($shared){
                $q=$db->prepare('SELECT LINKED_AMOUNT FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=? LIMIT 2 FOR UPDATE');
                $q->execute([$l['ID']]);$r=$q->fetchAll(PDO::FETCH_COLUMN);
                if(count($r)!==1)throw SifException::conflict('Historical shared net link missing');
                $net=$r[0];
            }else{
                $q=$db->prepare('SELECT TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
                $q->execute([$invoice]);$net=$q->fetchColumn();
            }
            $products[]=['id_insc'=>(int)$l['SOURCE_ID'],'invoice_line_id'=>(int)$l['ID'],'net'=>$net];
        }
        $links=self::bind($plan,$products);
        $new=array_map(static fn(array $l):array=>$l+['uuid_factura'=>$invoice],$links);
        $this->appendExisting($db,$config,$command,$payment,array_merge($existing,$new),true);
        return $links;
    }
}
