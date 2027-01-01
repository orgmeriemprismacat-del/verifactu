<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Detect a second signed authorization on a locally superseded checkout.
 * Same DS_ORDER replays are handled by the existing notification repository.
 * Different-order overlap is a review, not evidence for an automatic refund. */
final class RedsysRetryDuplicateReceipt
{
    public static function candidates(\PDO $db,array $intent):array
    {
        $type=$intent['SOURCE_TYPE']??null;
        if(!in_array($type,['CURS','USOC_ALUMNE','PACK','GRUP','REGAL'],true))return [];
        $where=match($type){'CURS','USOC_ALUMNE'=>"i.SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND i.SOURCE_ID=? AND i.IDPAG=?",'REGAL'=>"i.SOURCE_TYPE='REGAL' AND i.SOURCE_ID=? AND i.IDPAG IS NULL",default=>'i.SOURCE_TYPE=? AND i.IDPAG=?'};
        $args=match($type){'CURS','USOC_ALUMNE'=>[$intent['SOURCE_ID'],$intent['IDPAG']],'REGAL'=>[$intent['SOURCE_ID']],default=>[$type,$intent['IDPAG']]};
        $args[]=$intent['DS_ORDER'];$args[]=$intent['STATUS'];
        $stmt=$db->prepare("SELECT i.*,n.RESPONSE_CODE AS RETRY_RESPONSE,n.SIGNATURE_VALID AS RETRY_SIGNATURE,n.IMPORT AS RETRY_AMOUNT FROM redsys_payment_intent i JOIN redsys_notifications n ON n.DS_ORDER=i.DS_ORDER WHERE $where AND BINARY i.DS_ORDER<>BINARY ? AND (i.STATUS='SUPERSEDED' OR ?='SUPERSEDED') AND n.STATUS IN ('VALIDATED','REVIEW') AND n.SIGNATURE_VALID=1 ORDER BY i.DS_ORDER FOR UPDATE");
        if(!$stmt||!$stmt->execute($args))throw SifException::unavailable('Retry receipt detection unavailable');
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);if(!is_array($rows)||!in_array($stmt->errorCode(),[null,'00000','02000'],true))throw SifException::unavailable('Retry receipt detection unavailable');
        $found=[];foreach($rows as $row){$code=(string)$row['RETRY_RESPONSE'];if(preg_match('/^[0-9]{1,4}$/D',$code)&&(int)$code<100 && self::cents($row['RETRY_AMOUNT'])===self::cents($row['EXPECTED_AMOUNT'])&&self::overlaps($intent,$row))$found[]=$row['DS_ORDER'];}return $found;
    }
    public static function overlaps(array $a,array $b):bool
    {
        if(($a['DS_ORDER']??null)===($b['DS_ORDER']??null))return false;
        if(($a['SOURCE_TYPE']??null)==='REGAL'||($b['SOURCE_TYPE']??null)==='REGAL')return ($a['SOURCE_TYPE']??null)==='REGAL'&&($b['SOURCE_TYPE']??null)==='REGAL'&&($a['SOURCE_ID']??null)===($b['SOURCE_ID']??null);
        if(in_array($a['SOURCE_TYPE']??null,['CURS','USOC_ALUMNE'],true)&&(!in_array($b['SOURCE_TYPE']??null,['CURS','USOC_ALUMNE'],true)||(string)($a['SOURCE_ID']??'')!==(string)($b['SOURCE_ID']??'')))return false;
        if((string)($a['IDPAG']??'')!==(string)($b['IDPAG']??''))return false;
        $x=RedsysLocalCheckoutRetry::snapshot($a);$y=RedsysLocalCheckoutRetry::snapshot($b);
        $xs=$x['scoped_receipt']['selected_inscription_ids']??null;$ys=$y['scoped_receipt']['selected_inscription_ids']??null;
        if(is_array($xs)&&is_array($ys)&&array_intersect($xs,$ys)===[])return false;
        $beforeA=$x['payment']['paid_before']??null;$beforeB=$y['payment']['paid_before']??null;
        if($beforeA!==null&&$beforeB!==null){
            $startA=self::cents($beforeA);$startB=self::cents($beforeB);
            return $startA<$startB+self::cents($b['EXPECTED_AMOUNT'])&&$startB<$startA+self::cents($a['EXPECTED_AMOUNT']);
        }
        // Missing historical interval: review when the owner/receipt family
        // matches. Do not silently classify a different bank charge as replay.
        return true;
    }
    private static function cents(mixed $v):int
    {
        $s=(string)$v;if(!preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D',$s))throw SifException::conflict('Invalid frozen receipt amount');
        [$i,$d]=array_pad(explode('.',$s,2),2,'');return (int)$i*100+(int)str_pad($d,2,'0');
    }
}
