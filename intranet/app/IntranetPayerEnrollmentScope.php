<?php
declare(strict_types=1);

require_once __DIR__.'/ConnexioWeb.php';

/** AL-021: one exact WEB scope for the entry and the payer service.
 * No tariff, funds, payment methods, permissions or write authorization here. */
final class IntranetPayerEnrollmentScope
{
    // Keep the same course and individual-only eligibility as dispatch.
    public const SQL_SUFFIX = " FROM inscripcions i JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
        WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND i.TIPUS_INSC='I' AND i.`INSC CURS`='1'
        AND NOT EXISTS(SELECT 1 FROM inscripcions x WHERE x.IDPAG=i.IDPAG AND x.ID<>i.ID) LIMIT 2";

    private static function positiveOrder(mixed $value):bool
    {
        return (is_int($value)||is_string($value))
            && preg_match('/^[1-9][0-9]*$/D',(string)$value)===1;
    }

    /** Same exact order as the already revalidated payment projection;
     * a race, duplicate or unproven order can never create an entry. */
    public static function classify(mixed $projectedOrder,array $orders):string
    {
        if (!self::positiveOrder($projectedOrder)||count($orders)!==1
            || !self::positiveOrder($orders[0]??null)) return 'INELIGIBLE';
        return (string)$orders[0]===(string)$projectedOrder?'ELIGIBLE':'UNAVAILABLE';
    }

    /** Uses the caller's existing connected WEB reader. No new transport,
     * no separate payment authorization and no mutation. */
    public static function entry(ConnexioWeb $web,int $id,string $dni,mixed $projectedOrder):string
    {
        if (!self::positiveOrder($projectedOrder)) return 'INELIGIBLE';
        $stmt=$web->prepareIndependent('SELECT i.IDPAG'.self::SQL_SUFFIX);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Payer WEB scope unavailable');
        try {
            if (!$stmt->bind_param('is',$id,$dni)||!$stmt->execute()||!$stmt->store_result())
                throw new RuntimeException('Payer WEB scope unavailable');
            if ($stmt->num_rows!==1) return 'INELIGIBLE';
            if (!$stmt->bind_result($order)||$stmt->fetch()!==true||$stmt->errno!==0)
                throw new RuntimeException('Payer WEB scope unavailable');
            return self::classify($projectedOrder,[$order]);
        } finally { $stmt->close(); }
    }
}
