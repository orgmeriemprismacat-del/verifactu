<?php
declare(strict_types=1);

/**
 * A SIF fiscal preview accepted by a verified INTRANET actor is the only
 * source of a confirmable fingerprint. Session stores no NIF/address.
 *
 * Confirm allocates a server UUID once before the HMAC dispatch. Unknown
 * ACK requires manual SIF reconciliation, never a second fiscal request.
 */
final class Uc023FiscalApprovalSessionJournal
{
    private const KEY = 'uc023_fiscal_approval_v1';

    public static function recordPreview(
        array &$session, string $actor, array $serverRequest, string $fingerprint
    ): void {
        self::checkFingerprint($fingerprint);
        $key = self::key($actor,$serverRequest);
        $items = $session[self::KEY] ?? [];
        if (!is_array($items) || count($items) > 16) {
            throw new RuntimeException('UC023 fiscal session preview is invalid',409);
        }
        if (isset($items[$key])
            && ($items[$key]['state'] ?? null) === 'DISPATCH_UNCONFIRMED') {
            throw new RuntimeException('Fiscal approval pending SIF reconciliation',409);
        }
        $items[$key] = [
            'fingerprint'=>$fingerprint,
            'state'=>'PREVIEWED','created_at'=>time()
        ];
        $session[self::KEY] = $items;
    }

    public static function reserveConfirmation(
        array &$session, string $actor, array $serverRequest, string $fingerprint
    ): string {
        self::checkFingerprint($fingerprint);
        $key = self::key($actor,$serverRequest);
        $rows = $session[self::KEY] ?? null;
        $existing = is_array($rows) ? ($rows[$key] ?? null) : null;
        if (!is_array($existing)
            || ($existing['state'] ?? null) !== 'PREVIEWED'
            || !is_string($existing['fingerprint'] ?? null)
            || !hash_equals($existing['fingerprint'],$fingerprint)
            || !is_int($existing['created_at'] ?? null)
            || (time() - $existing['created_at']) > 900) {
            throw new RuntimeException('UC023 fiscal preview expired or unconfirmed',409);
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        $requestId = substr($hex,0,8).'-'.substr($hex,8,4).'-'
            .substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20,12);
        $rows[$key]['state']='DISPATCH_UNCONFIRMED';
        $rows[$key]['request_id']=$requestId;
        $session[self::KEY]=$rows;
        return $requestId;
    }

    private static function key(string $actor, array $request): string
    {
        if ($actor === '' || trim($actor) !== $actor || strlen($actor) > 120
            || !is_int($request['id_insc'] ?? null) || ($request['id_insc'] ?? 0) < 1
            || !is_int($request['idpag'] ?? null) || ($request['idpag'] ?? 0) < 1
            || !is_string($request['amount'] ?? null)
            || !is_string($request['billing_mode'] ?? null)) {
            throw new InvalidArgumentException('Invalid UC023 server fiscal request identity',422);
        }
        $identity=[
            'actor'=>$actor,'inscription'=>$request['id_insc'],
            'idpag'=>$request['idpag'],'amount'=>$request['amount'],
            'mode'=>$request['billing_mode']
        ];
        if ($request['billing_mode'] === 'SAVED_ENTITY') {
            $identity['entity_id']=$request['billing_entity_id'] ?? null;
            $identity['province']=$request['billing_province'] ?? null;
        } elseif ($request['billing_mode'] === 'CUSTOM') {
            $identity['custom']=$request['billing_custom'] ?? null;
        } else {
            $identity['province']=$request['billing_province'] ?? null;
        }
        return hash('sha256', json_encode($identity,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private static function checkFingerprint(string $v): void
    {
        if (preg_match('/^[a-f0-9]{64}$/D',$v) !== 1) {
            throw new InvalidArgumentException('UC023 fiscal fingerprint is invalid',422);
        }
    }
}
