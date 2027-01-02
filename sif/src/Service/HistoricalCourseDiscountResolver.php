<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Read-only recovery of an ordinary legacy course's original commercial tariff.
 * A_PAGAR is the accepted NET, never a catalogue price. The tariff must be
 * unique for the actual enrollment date/edition. No promotion or documentary
 * qualification can be replaced by this generic discount.
 */
final class HistoricalCourseDiscountResolver
{
    public const SOURCE='WEB_HISTORICAL_TARIFF_NET';

    /** Pure proof construction; never use a current tariff or guess a base. */
    public static function fromEvidence(array $row,array $tariffs):?array
    {
        if(count($tariffs)!==1||!in_array((string)($row['TIPUS_DESC']??''),['0','2','3'],true)
            ||(string)($row['VALID_DESC']??'')!=='1'||($row['TIPUS_INSC']??null)!=='I'
            ||!in_array((string)($row['ESTAT']??''),['0','1'],true)
            ||!in_array($row['DATA_BAIXA']??null,[null,'','0000-00-00','0000-00-00 00:00:00'],true)
            ||(string)($row['HAS_GIFT']??'1')!=='0'
            ||!in_array($row['FACTURA_RELACIONADA']??null,[null,'',0,'0'],true)
            ||preg_match('/CANVI|COMPENS|CREDIT|CRÈDIT|SALDO|JASOM|UC111|REGAL|AJUST|RECTIF|UC071|USOC|PACK|GRUP/i',(string)($row['OBSERVACIONS']??'')))
            return null;
        try{
            $paid=ManualLinkedSettlementPolicy::cents($row['PAGAMENT']??'0.00');
            $net=ManualLinkedSettlementPolicy::cents($row['A_PAGAR']??null);
            $gross=ManualLinkedSettlementPolicy::cents($tariffs[0]['IMPORT']??null);
        }catch(SifException|\DomainException){return null;}
        // This is a new, unpaid contract. Historical receipts/fractions must
        // instead use their own frozen contract and coverage evidence.
        if($paid!==0||$net<=0||$gross<=$net)return null;
        $amount=ManualLinkedSettlementPolicy::money($gross-$net);
        return ['gross'=>ManualLinkedSettlementPolicy::money($gross),'discount'=>$amount,
            'components'=>[['origin'=>'DESCOMPTE','amount'=>$amount,'text'=>'Descompte']],
            'source'=>self::SOURCE,'source_snapshot'=>['id_preu'=>(string)($row['ID_PREU']??''),
                'evaluated_at'=>(string)($row['DATA_INSC']??''),'net'=>ManualLinkedSettlementPolicy::money($net)]];
    }

    /** Caller first establishes absence of competing documentary evidence. */
    public static function read(PDO $web,array $context):?array
    {
        $i=$context['inscription']??[];$course=$context['course']??[];
        if(isset($context['discount'])||isset($context['uc130_commercial_snapshot'])||getenv('SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED')!=='1'
            ||!in_array((string)($i['TIPUS_DESC']??''),['0','2','3'],true)
            ||(string)($i['VALID_DESC']??'')!=='1')return null;
        $id=filter_var($i['ID']??null,FILTER_VALIDATE_INT);
        $idpag=filter_var($i['IDPAG']??null,FILTER_VALIDATE_INT);
        if(!$id||!$idpag)return null;
        try{
            // The additive table must exist and return an exact negative
            // result; disabling/missing the reader is not absent evidence.
            if(self::rows($web,'SELECT IDPAG FROM course_enrollment_pricing_snapshot WHERE ID_INSC=? LIMIT 2',[$id])!==[])return null;
            $rows=self::rows($web,'SELECT i.ID,i.IDPAG,i.TIPUS_INSC,i.TIPUS_DESC,i.VALID_DESC,i.DATA_INSC,i.DATA_BAIXA,
                CAST(i.A_PAGAR AS CHAR) AS A_PAGAR,CAST(i.PAGAMENT AS CHAR) AS PAGAMENT,i.FACTURA_RELACIONADA,i.OBSERVACIONS,i.`INSC CURS` AS ESTAT,
                i.`ANY`,i.MES,i.CURS,c.ID_PREU,EXISTS(SELECT 1 FROM regal r WHERE r.USAT=i.ID) AS HAS_GIFT
                FROM inscripcions i JOIN curs c ON c.`ANY`=i.`ANY` AND c.MES=i.MES AND c.CURS=i.CURS
                WHERE i.ID=? AND i.IDPAG=? LIMIT 2',[$id,$idpag]);
            if(count($rows)!==1)return null;
            $row=$rows[0];
            foreach(['ID','IDPAG','TIPUS_DESC','VALID_DESC','DATA_INSC','ANY','MES','CURS'] as $field)
                if((string)($row[$field]??'')!==(string)($i[$field]??''))return null;
            if(ManualLinkedSettlementPolicy::cents((string)($row['A_PAGAR']??''))!==ManualLinkedSettlementPolicy::cents((string)($i['A_PAGAR']??'')))return null;
            $date=(string)($row['DATA_INSC']??'');$priceId=(string)($row['ID_PREU']??'');
            if(!preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?$/D',$date)
                ||substr($date,0,10)==='0000-00-00'||!preg_match('/^[1-9]\d*$/D',$priceId)
                ||$priceId!==(string)($course['ID_PREU']??''))return null;
            $tariffs=self::rows($web,'SELECT CAST(IMPORT AS CHAR) AS IMPORT FROM preu WHERE ID=? AND DATAI<=?
                AND (DATAF IS NULL OR DATAF>=?) LIMIT 2',[$priceId,$date,$date]);
            $proof=self::fromEvidence($row,$tariffs);
            if($proof!==null&&self::rows($web,'SELECT IDPAG FROM course_enrollment_pricing_snapshot WHERE ID_INSC=? LIMIT 2',[$id])!==[])return null;
            return $proof;
        }catch(\PDOException|SifException|\DomainException){return null;}
    }

    public static function snapshot(array $price):array
    {
        return ['base'=>$price['gross'],'amount'=>$price['discount'],'origin'=>'DESCOMPTE',
            'mode'=>'AMOUNT','text'=>'Descompte','internal_reason'=>self::SOURCE,
            'price_source'=>$price['source_snapshot']];
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('Historical tariff read unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows)||$q->errorCode()!=='00000')throw SifException::unavailable('Historical tariff read incomplete');
        return $rows;
    }
}
