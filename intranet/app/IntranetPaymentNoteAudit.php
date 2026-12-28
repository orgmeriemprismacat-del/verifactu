<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetStudentAuditJournal.php';

/** Separate durable intent. WEB inscriptions may be nontransactional. Never retry UNKNOWN automatically. */
final class IntranetPaymentNoteAudit
{
    public static function save(string $actor,int $id,string $dni,array $changes): void
    {
        $secret=(string)getenv('INTRA_PAYMENT_AUDIT_SECRET');
        if (strlen($secret)<32 || trim($actor)==='') throw new RuntimeException('Auditoria no disponible',503);
        ksort($changes);
        $plan=IntranetStudentPersonalEditor::plan('payment',$id,$dni,$changes);
        $key=bin2hex(random_bytes(16));
        $fields=json_encode(array_keys($changes),JSON_THROW_ON_ERROR);
        $digest=hash_hmac('sha256',json_encode([$key,$actor,$id,$plan],JSON_THROW_ON_ERROR),$secret);
        $journal=IntranetStudentAuditJournal::open();
        try {
            $journal->lock($id);
            $journal->insert('PAYMENT_NOTE_V1',$key,$actor,$id,'payment',$fields,null,null,$digest);
            $outcome='APPLIED';
            try {
                IntranetStudentPersonalEditor::save('payment',$id,$dni,$changes);
            } catch (RuntimeException $error) {
                if ($error->getCode()!==409) throw $error;
                $outcome='CONFLICT';
            }
            $journal->finish('PAYMENT_NOTE_V1',$key,$outcome);
            if ($outcome==='CONFLICT') throw $error;
        } finally {
            $journal->desconectarBD();
        }
    }
}
