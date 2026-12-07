<?php
declare(strict_types=1);

/**
 * UC-019 browser-side read-only *preflight*, NEVER payment authorization.
 * A denied offer may only be presented on the SIF-only DEV checkout. The SIF
 * independently rechecks latest COMMITTED actor-bound journal, source/price,
 * ledger and invoice under its own locks before any Redsys intent.
 */
final class Uc019DeniedWebOfferGuard
{
    public static function assertDevSifRoute(): void
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC019_SECRETARIA_DEV_ENABLED') !== '1'
            || getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED') !== '1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED') !== '1') {
            throw new RuntimeException('UC019_DENIED_OFFER_SIF_ONLY_NO_LEGACY');
        }
    }

    public static function mayDisplay(int $type, int $status): bool
    {
        if (!in_array($type, [0,1], true) || $status !== 2) {
            return false;
        }
        try { self::assertDevSifRoute(); return true; }
        catch (RuntimeException $e) { return false; }
    }

    /** WEB offers are necessary but NOT sufficient to create a bank intent. */
    public static function assertFrozenWebOffer(
        mysqli $db, int $idInsc, int $idpag, int $type, mixed $webPayable
    ): array {
        self::assertDevSifRoute();
        if ($idInsc < 1 || $idpag < 1 || !in_array($type,[0,1],true)) {
            throw new RuntimeException('UC019_DENIED_OFFER_IDENTITY_INVALID');
        }
        $stmt=$db->prepare(
            'SELECT i.ID, i.IDPAG, i.TIPUS_DESC, i.VALID_DESC, '
            . 'i.A_PAGAR, i.USOC_PAYMENT_MODEL, i.ENTITAT, '
            . 'o.TARGET_TYPE, o.BASE_AMOUNT, o.DISCOUNT_AMOUNT, '
            . 'o.NET_AMOUNT, o.REQUEST_ID, o.ORIGINAL_MODEL '
            . 'FROM inscripcions i '
            . 'INNER JOIN usoc_secretary_denial_offer o '
            . 'ON o.ID_INSC = i.ID AND o.IDPAG = i.IDPAG '
            . 'AND o.COURSE_YEAR = i.`ANY` AND o.COURSE_MONTH = i.MES '
            . 'AND o.COURSE_CODE = i.CURS '
            . 'WHERE i.ID = ? AND i.IDPAG = ? LIMIT 2'
        );
        if (!$stmt) throw new RuntimeException('UC019_DENIED_WEB_OFFER_UNAVAILABLE');
        try {
            $stmt->bind_param('ii',$idInsc,$idpag);
            if (!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1) {
                throw new RuntimeException('UC019_DENIED_WEB_OFFER_MISSING_OR_AMBIGUOUS');
            }
            $stmt->bind_result($id,$idPay,$storedType,$valid,$payable,$model,$entity,
                $target,$base,$discount,$net,$request,$original);
            if (!$stmt->fetch()) {
                throw new RuntimeException('UC019_DENIED_WEB_OFFER_UNREADABLE');
            }
        } finally { $stmt->close(); }
        if (self::id($id) !== $idInsc || self::id($idPay) !== $idpag
            || self::state($storedType) !== $type
            || self::state($target) !== $type
            || self::state($valid) !== 2
            || $model !== null || trim((string) $entity) !== ''
            || !in_array($original,['AFFILIATE_DISCOUNT','ENTITY_FINANCING'],true)
            || !is_string($request)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$request)!==1) {
            throw new RuntimeException('UC019_DENIED_WEB_OFFER_INVALID');
        }
        $gross=self::cents($base);
        $off=self::cents($discount);
        $due=self::cents($net);
        if ($gross <= 0 || $due <= 0 || $gross-$off !== $due
            || self::cents($payable) !== $due
            || self::cents($webPayable) !== $due
            || ($type===0 && $off!==0)
            || ($type===1 && $off<=0)) {
            throw new RuntimeException('UC019_DENIED_WEB_OFFER_PRICE_CHANGED');
        }
        return ['target_type'=>$type, 'request_id'=>$request,
            'amount'=>self::money($due), 'source'=>'WEB_DENIAL_PREVIEW_ONLY'];
    }

    private static function state(mixed $v): int
    {
        if(is_int($v)&&$v>=0&&$v<=9)return $v;
        if(is_string($v)&&preg_match('/^[0-9]$/D',$v)===1)return (int)$v;
        throw new RuntimeException('UC019_DENIED_WEB_STATE_INVALID');
    }
    private static function id(mixed $v): int
    {
        if(!is_int($v)&&!is_string($v))throw new RuntimeException('UC019_DENIED_WEB_ID_INVALID');
        $raw=(string)$v;
        if($raw===''||!ctype_digit($raw))throw new RuntimeException('UC019_DENIED_WEB_ID_INVALID');
        $raw=ltrim($raw,'0');$max=(string)PHP_INT_MAX;
        if($raw===''||strlen($raw)>strlen($max)
          ||(strlen($raw)===strlen($max)&&strcmp($raw,$max)>0))
            throw new RuntimeException('UC019_DENIED_WEB_ID_INVALID');
        return (int)$raw;
    }
    private static function cents(mixed $v): int
    {
        if(!is_string($v)&&!is_int($v))throw new RuntimeException('UC019_DENIED_WEB_MONEY_INVALID');
        $raw=(string)$v;
        if(preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',$raw,$m)!==1)
            throw new RuntimeException('UC019_DENIED_WEB_MONEY_INVALID');
        return (int)$m[1]*100+(int)str_pad($m[2]??'0',2,'0');
    }
    private static function money(int $c): string
    {
        return intdiv($c,100).'.'.str_pad((string)($c%100),2,'0',STR_PAD_LEFT);
    }
}
