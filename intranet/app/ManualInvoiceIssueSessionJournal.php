<?php
declare(strict_types=1);

/**
 * Local, session-bound correlation between reviewed preview and one remote
 * SIF ISSUE command. A timeout must not mint a new fiscal idempotency key.
 */
final class ManualInvoiceIssueSessionJournal
{
    private const KEY = '_intra_manual_invoice_issue_pending';
    private const TTL = 7200;

    public static function preview(
        array &$session,string $actor,string $commandId,string $draftHash,string $fingerprint,
        bool $offerOptionalMail = false
    ):void {
        self::check($actor,$commandId,$draftHash);
        if (!preg_match('/^[a-f0-9]{64}$/D',$fingerprint)) {
            throw new InvalidArgumentException('Identificador fiscal de revisió invàlid',422);
        }
        $previous=$session[self::KEY]??null;
        // Never reset a DISPATCHED command to PREVIEWED, even when the
        // incoming UUID matches. A lost SIF ACK must be reconciled by STATUS,
        // not revived through a second PREVIEW/ISSUE cycle.
        if(is_array($previous) && ($previous['state']??null)==='DISPATCHED'
            && ($previous['actor']??null)===$actor) {
            throw new RuntimeException('Hi ha una emissió enviada; comprova primer el resultat de la comanda original',409);
        }
        if(is_array($previous)&&($previous['actor']??null)===$actor
            &&($previous['command_id']??null)===$commandId&&($previous['state']??null)==='CLOSED')
            throw new RuntimeException('La comanda anterior està tancada definitivament',409);
        $session[self::KEY]=[
            'actor'=>$actor,'command_id'=>$commandId,'draft_hash'=>$draftHash,
            'fingerprint'=>$fingerprint,'at'=>time(),'state'=>'PREVIEWED',
            'offer_optional_mail'=>$offerOptionalMail
        ];
    }

    /**
     * Recover ONLY an already dispatched/confirmed command in the same actor
     * session. Never expose a draft or invent a second idempotency key.
     */
    public static function current(array $session,string $actor):?array
    {
        $entry=$session[self::KEY]??null;
        if (!is_array($entry)
            || ($entry['actor']??null)!==$actor
            || !in_array(($entry['state']??null),['DISPATCHED','COMPLETED'],true)
            || !is_string($entry['command_id']??null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',$entry['command_id'])!==1
            || !is_int($entry['at']??null)
            || $entry['at']>time()
            || (($entry['state']??null)!=='DISPATCHED'
                && time()-$entry['at']>self::TTL)) {
            return null;
        }
        return [
            'command_id'=>$entry['command_id'],
            'state'=>$entry['state'],
            'offer_optional_mail'=>($entry['offer_optional_mail']??false)===true,
        ];
    }

    public static function ready(
        array $session,string $actor,string $commandId,string $draftHash
    ):string {
        self::check($actor,$commandId,$draftHash);
        $entry=$session[self::KEY]??null;
        if(!is_array($entry)
            || ($entry['actor']??null)!==$actor
            || ($entry['command_id']??null)!==$commandId
            || ($entry['draft_hash']??null)!==$draftHash
            || !is_int($entry['at']??null)
            || $entry['at']>time()
            || time()-$entry['at']>self::TTL
            || !in_array($entry['state']??null,['PREVIEWED','DISPATCHED'],true)
            || !is_string($entry['fingerprint']??null)) {
            throw new RuntimeException('La previsualització SIF ha caducat o ha canviat',409);
        }
        return $entry['fingerprint'];
    }

    public static function reserve(array &$session,string $actor,string $commandId,string $draftHash):string
    {
        $fingerprint=self::ready($session,$actor,$commandId,$draftHash);
        if(($session[self::KEY]['state']??null)==='DISPATCHED') {
            throw new RuntimeException('Operació SIF ja enviada: consulta el resultat, no tornis a emetre',409);
        }
        $session[self::KEY]['state']='DISPATCHED';
        return $fingerprint;
    }

    /**
     * A confirmed SIF F1 may be followed by a NEW manual invoice in the
     * same Intranet session. Only SIF ISSUED acknowledgement may retire the
     * original DISPATCHED reservation as completed; an unknown result never does.
     * A separate durable SIF closure can mark an unexecuted command CLOSED.
     */
    public static function markCompleted(array &$session,string $actor,string $commandId): void
    {
        $entry=$session[self::KEY]??null;
        if(!is_array($entry) || ($entry['actor']??null)!==$actor
            || ($entry['command_id']??null)!==$commandId
            || !in_array($entry['state']??null,['DISPATCHED','COMPLETED'],true)) {
            throw new RuntimeException('No es pot completar una comanda no enviada',409);
        }
        $session[self::KEY]['state']='COMPLETED';
        $session[self::KEY]['at']=time();
    }

    public static function assertClosable(array $session,string $actor,string $commandId):void
    {
        self::statusAllowed($session,$actor,$commandId);
        if(!in_array($session[self::KEY]['state']??null,['DISPATCHED','CLOSED'],true))
            throw new RuntimeException('Només es pot tancar una comanda enviada de resultat incert',409);
    }

    public static function markClosed(array &$session,string $actor,string $commandId):void
    {
        self::assertClosable($session,$actor,$commandId);
        $session[self::KEY]['state']='CLOSED';
        $session[self::KEY]['at']=time();
    }

    public static function statusAllowed(array $session,string $actor,string $commandId): void
    {
        $entry=$session[self::KEY]??null;
        if(!is_array($entry) || ($entry['actor']??null)!==$actor
            || ($entry['command_id']??null)!==$commandId
            || !in_array($entry['state']??null,['DISPATCHED','PREVIEWED','COMPLETED','CLOSED'],true)) {
            throw new RuntimeException('No es pot consultar una comanda d’una altra sessió',403);
        }
    }

    public static function fingerprint(array $draft):string
    {
        return hash('sha256',json_encode($draft,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function check(string $actor,string $id,string $hash):void
    {
        if($actor==='' || strlen($actor)>120
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$id)!==1
            || preg_match('/^[a-f0-9]{64}$/D',$hash)!==1) {
            throw new InvalidArgumentException('Identitat de comanda de factura invàlida',422);
        }
    }
}
