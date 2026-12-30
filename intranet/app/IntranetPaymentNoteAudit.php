<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetStudentAuditJournal.php';
require_once __DIR__.'/IntranetConsultaInformacioEdit.php';

/** Separate durable intent. WEB inscriptions may be nontransactional. Never retry UNKNOWN automatically. */
final class IntranetPaymentNoteAudit
{
    private static function secret(): string
    {
        $secret=(string)getenv('INTRA_PAYMENT_AUDIT_SECRET');
        if (strlen($secret)<32) throw new IntranetConsultaInfoEditUnavailable(
            'PAYMENT_AUDIT_SECRET',new RuntimeException('Auditoria no disponible',503));
        return $secret;
    }

    /** The snapshot, save and private preflight must check the same key. */
    public static function assertConfigured(): void { self::secret(); }

    public static function save(string $actor,int $id,string $dni,array $changes): void
    {
        $secret=self::secret();
        if (trim($actor)==='') throw new RuntimeException('Auditoria no disponible',503);
        ksort($changes);
        $plan=IntranetStudentPersonalEditor::plan('payment',$id,$dni,$changes);
        $key=bin2hex(random_bytes(16));
        $fields=json_encode(array_keys($changes),JSON_THROW_ON_ERROR);
        $digest=hash_hmac('sha256',json_encode([$key,$actor,$id,$plan],JSON_THROW_ON_ERROR),$secret);
        $journal=IntranetStudentAuditJournal::open();
        try {
            $journal->lock($id);
            $outcome='APPLIED';$intentWritten=false;
            try {
                IntranetStudentPersonalEditor::saveAuditedPayment($id,$dni,$changes,
                    static function()use($journal,$key,$actor,$id,$fields,$digest,&$intentWritten):void {
                        $journal->insert('PAYMENT_NOTE_V1',$key,$actor,$id,'payment',$fields,null,null,$digest);
                        $intentWritten=true;
                    });
            } catch (RuntimeException $error) {
                // A protection/configuration denial is not a verified stale
                // row. Keep UNKNOWN for reconciliation, never invent CONFLICT.
                if (IntranetConsultaInfoEditUnavailable::legacyWriterDenied($error))
                    throw IntranetConsultaInfoEditUnavailable::wrap('WRITER_CONFIG',$error);
                if (!$intentWritten || $error->getCode()!==409) throw $error;
                $outcome='CONFLICT';
            }
            $journal->finish('PAYMENT_NOTE_V1',$key,$outcome);
            if ($outcome==='CONFLICT') throw $error;
        } finally {
            $journal->desconectarBD();
        }
    }
}
