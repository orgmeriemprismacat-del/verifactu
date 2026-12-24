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
        $out=[];
        foreach($plan as $lot){
            $p=$byMember[$lot['id_insc']]??null;
            if(!$p||$p['net']!==$lot['amount'])throw SifException::conflict('Historical receipt differs from fiscal net line');
            $out[]=$lot+['invoice_line_id'=>$p['invoice_line_id']];
            unset($byMember[$lot['id_insc']]);
        }
        if($byMember!==[])throw SifException::conflict('New fiscal products lack original funds');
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
        foreach($bindings as $b){
            $q=$db->prepare("SELECT m.UUID_PAYMENT,m.UUID_FACTURA,m.ID_FACTURA_LINIA,m.ID_INSC_DESTI,m.IMPORT,m.MOVEMENT_TYPE,
                f.SOURCE_TYPE,f.SOURCE_ID,f.UUID_FACTURA AS TARGET
                FROM enrollment_fund_movement m JOIN factura_linia f ON f.ID=?
                WHERE m.UUID_MOVEMENT=? FOR UPDATE");
            $q->execute([$b['invoice_line_id'],$b['uuid_movement']]);$r=$q->fetch(PDO::FETCH_ASSOC);
            if(!$r||$r['UUID_PAYMENT']!==$payment||$r['UUID_FACTURA']!==null||$r['ID_FACTURA_LINIA']!==null
                ||$r['TARGET']!==$b['uuid_factura']||$r['IMPORT']!==$b['amount']||(int)$r['ID_INSC_DESTI']!==$b['id_insc']
                ||$r['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||!in_array($r['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)
                ||(string)$r['SOURCE_ID']!==(string)$b['id_insc'])
                throw SifException::conflict('Original existing historical fiscal target changed');
            $q=$db->prepare('INSERT INTO historical_fund_fiscal_link (UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,COMMAND_ID) VALUES (?,?,?,?)');
            if(!$q->execute([$b['uuid_movement'],$b['uuid_factura'],$b['invoice_line_id'],$command])||$q->rowCount()!==1)
                throw SifException::conflict('Historical fiscal binding not persisted');
        }
    }

    public function append(PDO $db,array $config,string $command,string $payment,string $invoice,array $plan,bool $shared):array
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
        foreach($links as $l){
            $q=$db->prepare('SELECT UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_DESTI,IMPORT,MOVEMENT_TYPE FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE');
            $q->execute([$l['uuid_movement']]);$raw=$q->fetch(PDO::FETCH_ASSOC);
            if(!$raw||$raw['UUID_PAYMENT']!==$payment||$raw['UUID_FACTURA']!==null||$raw['ID_FACTURA_LINIA']!==null
                ||(int)$raw['ID_INSC_DESTI']!==$l['id_insc']||$raw['IMPORT']!==$l['amount']||$raw['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION')
                throw SifException::conflict('Original historical lot changed');
            $db->prepare('INSERT INTO historical_fund_fiscal_link (UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,COMMAND_ID) VALUES (?,?,?,?)')
                ->execute([$l['uuid_movement'],$invoice,$l['invoice_line_id'],$command]);
        }
        return $links;
    }
}
