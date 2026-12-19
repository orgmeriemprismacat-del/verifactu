<?php
declare(strict_types=1);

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
        $db=new LegacyConnexioWeb();
        $db->connectarBD();
        try {
            $conn=$db->connexio;
            if (!$conn->set_charset('utf8mb4') || !$conn->autocommit(true)) throw new RuntimeException();
            $stmt=$conn->prepare("INSERT INTO intra_payment_note_audit
                (request_key,actor,enrollment_id,fields_json,change_digest,outcome) VALUES (?,?,?,?,?,'UNKNOWN')");
            if (!$stmt || !$stmt->bind_param('ssiss',$key,$actor,$id,$fields,$digest)
                || !$stmt->execute() || $stmt->affected_rows!==1) throw new RuntimeException();
            $stmt->close();
            $outcome='APPLIED';
            try {
                IntranetStudentPersonalEditor::save('payment',$id,$dni,$changes);
            } catch (RuntimeException $error) {
                if ($error->getCode()!==409) throw $error;
                $outcome='CONFLICT';
            }
            $stmt=$conn->prepare("UPDATE intra_payment_note_audit SET outcome=?,finished_at=CURRENT_TIMESTAMP
                WHERE request_key=? AND outcome='UNKNOWN'");
            if (!$stmt || !$stmt->bind_param('ss',$outcome,$key) || !$stmt->execute() || $stmt->affected_rows!==1) {
                throw new RuntimeException();
            }
            $stmt->close();
            if ($outcome==='CONFLICT') throw $error;
        } finally {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
        }
    }
}
