<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetStudentAuditJournal.php';
require_once __DIR__.'/IntranetConsultaInformacioEdit.php';

/** Separate durable intent. WEB inscriptions may be nontransactional. Never retry UNKNOWN automatically. */
final class IntranetPaymentNoteAudit
{
    /** A valid explicit V1 key always wins. Only an absent/empty setting in
     * DEV permits a distinct subkey derived from the existing audit root.
     * A nonempty short key is a configuration error, never a fallback. */
    private static function key(callable $read): array
    {
        $secret=$read('INTRA_PAYMENT_AUDIT_SECRET');
        if (is_string($secret)&&strlen($secret)>=32) return [1,$secret];
        if (($secret===false||$secret==='') && $read('SIF_ENV')==='development') {
            $root=$read('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET');
            if (is_string($root)&&strlen($root)>=32)
                return [2,hash_hmac('sha256','intranet-payment-note-audit/v2',$root,true)];
        }
        throw new IntranetConsultaInfoEditUnavailable('PAYMENT_AUDIT_SECRET',new RuntimeException('Auditoria no disponible',503));
    }

    /** The snapshot, save and private preflight must check the same key. */
    public static function assertConfigured(): void {self::key('getenv');}

    /** Explicit version within existing journal JSON: V1 rows keep their
     * exact field-list representation and HMAC input. V2 signs the field list
     * and a domain/version tag; it needs no schema or audit-kind migration. */
    public static function evidence(string $request,string $actor,int $id,array $changes,array $plan,callable $read): array
    {
        [$version,$secret]=self::key($read);
        $fields=array_keys($changes);
        $payload=$version===1?[$request,$actor,$id,$plan]:['PAYMENT_NOTE_V2',$request,$actor,$id,$fields,$plan];
        return [json_encode($version===1?$fields:['digest_version'=>2,'fields'=>$fields],JSON_THROW_ON_ERROR),
            hash_hmac('sha256',json_encode($payload,JSON_THROW_ON_ERROR),$secret)];
    }

    public static function save(string $actor,int $id,string $dni,array $changes): void
    {
        self::assertConfigured();
        if (!IntranetStudentAdminEnvironment::enabled('payment')) throw new RuntimeException('Auditoria no disponible',503);
        if (trim($actor)==='') throw new RuntimeException('Auditoria no disponible',503);
        ksort($changes);
        $plan=IntranetStudentPersonalEditor::plan('payment',$id,$dni,$changes);
        $key=bin2hex(random_bytes(16));
        [$fields,$digest]=self::evidence($key,$actor,$id,$changes,$plan,'getenv');
        $journal=IntranetStudentAuditJournal::open();
        try {
            $journal->lock($id);
            $affected=IntranetStudentAdminWebWriter::applyPersonal('payment',$id,$dni,$changes,$journal,
                $key,$actor,$fields,null,null,$digest);
            $outcome=$affected===1?'APPLIED':'CONFLICT';
            $journal->finish('PAYMENT_NOTE_V1',$key,$outcome);
            if ($outcome==='CONFLICT') throw new RuntimeException('Les dades han canviat. Torna a obrir l’edició abans de desar.',409);
        } finally {
            $journal->desconectarBD();
        }
    }
}
