<?php
declare(strict_types=1);

/** Read-only classification, never evidence of receipt ownership. */
final class CourseCancellationCommercialOwner
{
    /** Separate native owners; a shared IDPAG never proves a participant's
     * allocated receipts and a gift beneficiary is not its fiscal payer. */
    public static function specialist(array $row):?string
    {
        $type=$row['TIPUS_INSC']??null;
        $matches=[];
        if ($type==='P') $matches[]='PACK';
        if ($type==='G') $matches[]='GRUP';
        if (($row['TIPUS_DESC']??null)!==null && (int)$row['TIPUS_DESC']===4
            || trim((string)($row['USOC_PAYMENT_MODEL']??''))!=='') $matches[]='USOC';
        if ($type==='R' || (int)($row['gifts']??0)>0) $matches[]='REGAL';
        elseif (stripos((string)($row['OBSERVACIONS']??''),'CURS REGAL')!==false)
            return 'UNVERIFIED_COMMERCIAL_OWNER'; // never send an unlinked gift hint to UC006

        if (count($matches)>1) return 'AMBIGUOUS_COMMERCIAL_OWNER';
        if ($matches!==[]) return $matches[0];
        if ((int)($row['members']??0)>1) return 'SHARED_RECEIPT_REVIEW';
        if (in_array((string)($row['GENERAT']??''),['1','2'],true)) return 'CERTIFICATE_REVIEW';
        return self::supported($row)?null:'UNVERIFIED_COMMERCIAL_OWNER';
    }

    public static function supported(array $row):bool
    {
        $idpag=(int)($row['IDPAG']??0);
        return ($row['TIPUS_INSC']??null)==='I' && isset($row['TIPUS_DESC']) && (int)$row['TIPUS_DESC']!==4
            && trim((string)($row['USOC_PAYMENT_MODEL']??''))==='' && (int)($row['members']??0)===1
            && stripos((string)($row['OBSERVACIONS']??''),'CURS REGAL')===false && isset($row['gifts']) && (int)$row['gifts']===0 && isset($row['GENERAT'])
            && !in_array((string)$row['GENERAT'],['1','2'],true)
            && $idpag>0 && (string)$idpag===(string)$row['IDPAG'];
    }

}
