<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * WEB academic identity only, not payment attribution or fiscal approval.
 * Original realitzarCanviCurs_modalCanviCurs retained IDPAG and invoice,
 * zeroed the source and marked it C. Only one live individual can survive.
 * Identical runtime mirror in INTRANET and PAY; no cross-channel includes.
 */
final class LegacyCourseChangeIdentity
{
    /** Reject nulls, other commercial owners, certificates and gift hints. */
    private static function individual(array $row):bool
    {
        return ($row['TIPUS_INSC']??null)==='I'
            && isset($row['TIPUS_DESC'],$row['GENERAT'],$row['gifts'])
            && (int)$row['TIPUS_DESC']!==4
            && trim((string)($row['USOC_PAYMENT_MODEL']??''))===''
            && !in_array((string)$row['GENERAT'],['1','2'],true)
            && (int)$row['gifts']===0
            && stripos((string)($row['OBSERVACIONS']??''),'CURS REGAL')===false;
    }

    private static function cents(mixed $value):?int
    {
        if ((!is_string($value)&&!is_int($value))
            || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',(string)$value)) return null;
        $parts=explode('.',(string)$value,2);
        return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
    }

    /** A bounded, complete family, including discarded rows (never evidence). */
    public static function accepts(array $rows,int $id,int $idpag):bool
    {
        if ($id<=0||$idpag<=0||count($rows)<2||count($rows)>100) return false;
        $target=null;$seen=[];
        foreach ($rows as $row) {
            $member=(int)($row['ID']??0);
            if ($member<=0||isset($seen[$member])||(string)$member!==(string)$row['ID']
                ||(string)$idpag!==(string)($row['IDPAG']??'')||!self::individual($row)) return false;
            $seen[$member]=true;
            if ($member===$id) $target=$row;
        }
        if ($target===null||!in_array($target['state']??null,['0','X'],true)
            ||trim((string)($target['DNI']??''))===''||!preg_match('/^[1-9][0-9]*$/D',(string)($target['FACTURA_RELACIONADA']??''))
            ||self::cents($target['PAGAMENT']??null)===null
            ||($target['state']==='0'&&self::cents($target['PAGAMENT'])===0)) return false;
        foreach ($rows as $row) {
            if ((int)$row['ID']===$id) continue;
            if ((int)$row['ID']>=$id||($row['state']??null)!=='C'
                ||(string)($row['DNI']??'')!==(string)$target['DNI']
                ||(string)($row['FACTURA_RELACIONADA']??'')!==(string)$target['FACTURA_RELACIONADA']
                ||self::cents($row['PAGAMENT']??null)!==0) return false;
        }
        return true;
    }

    /** Re-read real WEB rows; execution callers hold their existing transaction. */
    public static function matches(PDO $web,int $id,int $idpag,bool $lock=false,?int $expectedMembers=null):bool
    {
        if ($id<=0||$idpag<=0) return false;
        if ($lock&&!$web->inTransaction()) throw new \LogicException('Locked WEB transaction required');
        $q=$web->prepare("SELECT i.ID,i.IDPAG,i.DNI,i.`INSC CURS` AS state,i.TIPUS_INSC,i.TIPUS_DESC,
            i.USOC_PAYMENT_MODEL,i.GENERAT,i.OBSERVACIONS,i.FACTURA_RELACIONADA,i.PAGAMENT,
            (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
            FROM inscripcions i WHERE i.IDPAG=? ORDER BY i.ID LIMIT 101".($lock?' FOR UPDATE':''));
        if (!$q||!$q->execute([$idpag])) throw new \RuntimeException('WEB course change identity unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        return ($expectedMembers===null||count($rows)===$expectedMembers)&&self::accepts($rows,$id,$idpag);
    }
}
