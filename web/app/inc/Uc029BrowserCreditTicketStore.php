<?php
declare(strict_types=1);

/**
 * WEB-DEV private ticket escrow. Identity stays encrypted inside web_dev.
 * The browser receives only a one-time random code, never an account claim.
 */
final class Uc029BrowserCreditTicketStore
{
    private const AAD = 'UC029_BROWSER_CREDIT_TICKET_V1';

    public static function issue(mysqli $db,array $claim,string $encKey): string
    {
        self::key($encKey);
        $hash = $claim['state_sha256'] ?? null;
        $exp = $claim['exp'] ?? null;
        $course = $claim['course_code'] ?? null;
        if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D',$hash)!==1
            || !is_int($exp) || $exp<=time() || $exp>time()+120
            || !is_string($course)||preg_match('/^[A-Z0-9_-]{2,32}$/D',$course)!==1) {
            throw new RuntimeException('UC029_TICKET_DENIED',403);
        }
        $code=bin2hex(random_bytes(32));
        $sealed=self::seal($claim,$encKey);
        $stmt=$db->prepare(
            'INSERT INTO uc029_browser_credit_ticket
             (TICKET_SHA256,STATE_SHA256,COURSE_CODE,CLAIM_SEALED,EXPIRES_EPOCH)
             VALUES (?,?,?,?,?)'
        );
        if (!$stmt) throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
        try {
            $ticketHash=hash('sha256',$code);
            if (!$stmt->bind_param('ssssi',$ticketHash,$hash,$course,$sealed,$exp)
                || !$stmt->execute() || $stmt->affected_rows!==1) {
                throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
            }
        } finally { $stmt->close(); }
        return $code;
    }

    /** Consume the exact code under InnoDB lock; one success even in races. */
    public static function consume(mysqli $db,string $code,string $state,string $encKey): array
    {
        self::key($encKey);
        if (preg_match('/^[a-f0-9]{64}$/D',$code)!==1) {
            throw new RuntimeException('UC029_TICKET_DENIED',403);
        }
        $stateHash=Uc029BrowserCreditProtocol::state($state);
        if (!$db->begin_transaction()) throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
        try {
            $q=$db->prepare(
                'SELECT STATE_SHA256,COURSE_CODE,CLAIM_SEALED,EXPIRES_EPOCH,CONSUMED_AT
                 FROM uc029_browser_credit_ticket WHERE TICKET_SHA256=? FOR UPDATE'
            );
            if (!$q) throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
            $tokenHash=hash('sha256',$code);
            try {
                if (!$q->bind_param('s',$tokenHash) || !$q->execute()) {
                    throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
                }
                $row=$q->get_result()->fetch_assoc();
            } finally { $q->close(); }
            if (!is_array($row) || $row['CONSUMED_AT']!==null
                || (int)$row['EXPIRES_EPOCH']<=time()
                || !hash_equals((string)$row['STATE_SHA256'],$stateHash)) {
                throw new RuntimeException('UC029_TICKET_DENIED',403);
            }
            $claim=self::unseal((string)$row['CLAIM_SEALED'],$encKey);
            if (($claim['state_sha256']??null)!==$stateHash
                || ($claim['course_code']??null)!==$row['COURSE_CODE']
                || ($claim['exp']??null)!==(int)$row['EXPIRES_EPOCH']) {
                throw new RuntimeException('UC029_TICKET_DENIED',403);
            }
            $update=$db->prepare(
                'UPDATE uc029_browser_credit_ticket SET CONSUMED_AT=CURRENT_TIMESTAMP(6)
                 WHERE TICKET_SHA256=? AND CONSUMED_AT IS NULL'
            );
            if (!$update) throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
            try {
                if (!$update->bind_param('s',$tokenHash)||!$update->execute()
                    || $update->affected_rows!==1) {
                    throw new RuntimeException('UC029_TICKET_DENIED',403);
                }
            } finally { $update->close(); }
            if (!$db->commit()) throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
            return $claim;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }

    public static function seal(array $claim,string $encKey): string
    {
        self::key($encKey);
        $data=json_encode($claim,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($data)>1024) throw new RuntimeException('UC029_TICKET_DENIED',403);
        $iv=random_bytes(12);
        $tag='';
        $cipher=openssl_encrypt($data,'aes-256-gcm',hash('sha256',$encKey,true),
            OPENSSL_RAW_DATA,$iv,$tag,self::AAD,16);
        if ($cipher===false||strlen($tag)!==16) {
            throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
        }
        return base64_encode($iv.$tag.$cipher);
    }

    public static function unseal(string $sealed,string $encKey): array
    {
        self::key($encKey);
        if ($sealed===''||strlen($sealed)>2048) {
            throw new RuntimeException('UC029_TICKET_DENIED',403);
        }
        $binary=base64_decode($sealed,true);
        if ($binary===false||strlen($binary)<29) {
            throw new RuntimeException('UC029_TICKET_DENIED',403);
        }
        $iv=substr($binary,0,12);
        $tag=substr($binary,12,16);
        $cipher=substr($binary,28);
        $plain=openssl_decrypt($cipher,'aes-256-gcm',hash('sha256',$encKey,true),
            OPENSSL_RAW_DATA,$iv,$tag,self::AAD);
        if (!is_string($plain)) throw new RuntimeException('UC029_TICKET_DENIED',403);
        try { $value=json_decode($plain,true,12,JSON_THROW_ON_ERROR); }
        catch (Throwable $error) { throw new RuntimeException('UC029_TICKET_DENIED',403); }
        if (!is_array($value)||array_is_list($value)) {
            throw new RuntimeException('UC029_TICKET_DENIED',403);
        }
        return $value;
    }

    private static function key(string $key): void
    {
        $other=getenv('UC029_PORTAL_WEB_HMAC_SECRET');
        $general=getenv('SIF_INTERNAL_API_SECRET');
        if (strlen($key)<32||strlen($key)>4096
            || (is_string($other)&&$other!==''&&hash_equals($key,$other))
            || (is_string($general)&&$general!==''&&hash_equals($key,$general))) {
            throw new RuntimeException('UC029_TICKET_UNAVAILABLE',503);
        }
    }
}
