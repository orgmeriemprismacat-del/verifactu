<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetStudentPersonalEditor.php';
require_once __DIR__.'/IntranetStudentAuditJournal.php';

/**
 * Durable audit for administrative edits. Legacy WEB may be MyISAM: commit an
 * UNKNOWN intent before the exact CAS, never claim that a rollback undoes it.
 * Encrypt original/new values, bind to the metadata, and never log clear PII.
 */
final class IntranetStudentEditAudit
{
    /** Pure envelope construction: no SQL or external side effect. */
    public static function envelope(string $secret,string $request,string $actor,int $id,string $scope,string $dni,array $changes): array
    {
        if (strlen($secret)<32 || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            || !preg_match('/^[a-f0-9]{32}$/D',$request) || trim($actor)==='' || strlen($actor)>255
            || $id<1 || !in_array($scope,['general','enrollment','payment'],true) || $changes===[]) {
            throw new RuntimeException('Auditoria no disponible',503);
        }
        ksort($changes);
        $fields=json_encode(array_keys($changes),JSON_THROW_ON_ERROR);
        $metadata=json_encode(['v1',$request,$actor,$id,$scope,$fields],JSON_THROW_ON_ERROR);
        $payload=json_encode(['dni'=>$dni,'changes'=>$changes],JSON_THROW_ON_ERROR);
        $nonce=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $key=hash_hmac('sha256','intranet-student-edit-audit/v1',$secret,true);
        try {
            $encrypted=sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($payload,$metadata,$nonce,$key);
        } finally { sodium_memzero($key); }
        return ['fields'=>$fields,'nonce'=>bin2hex($nonce),'ciphertext'=>base64_encode($encrypted)];
    }

    /** CLI/restricted maintenance helper only; not an HTTP endpoint.
     * JSON columns may be reserialized by MySQL, so normalize the field list.
     */
    public static function recover(string $secret,array $row): array
    {
        if (PHP_SAPI!=='cli' || strlen($secret)<32
            || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')
            || !is_string($row['nonce_hex']??null) || !preg_match('/^[a-f0-9]{48}$/D',$row['nonce_hex'])
            || !is_string($row['encrypted_change']??null)) throw new RuntimeException('Auditoria no disponible',503);
        $fields=json_decode($row['fields_json'],true,8,JSON_THROW_ON_ERROR);
        if (!is_array($fields) || !array_is_list($fields)) throw new RuntimeException('Auditoria no disponible',503);
        $metadata=json_encode(['v1',$row['request_key'],$row['actor'],(int)$row['enrollment_id'],$row['scope'],
            json_encode($fields,JSON_THROW_ON_ERROR)],JSON_THROW_ON_ERROR);
        $cipher=base64_decode($row['encrypted_change'],true);
        if ($cipher===false) throw new RuntimeException('Auditoria no disponible',503);
        $key=hash_hmac('sha256','intranet-student-edit-audit/v1',$secret,true);
        try {
            $plain=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher,$metadata,hex2bin($row['nonce_hex']),$key);
        } finally { sodium_memzero($key); }
        if ($plain===false) throw new RuntimeException('Registre d’auditoria no verificat',503);
        return json_decode($plain,true,16,JSON_THROW_ON_ERROR);
    }

    /** Existing Consulta informació gate; no new flag or secret. */
    public static function enabled(): bool
    {
        return getenv('SIF_ENV')==='development' && getenv('INTRA_CONSULTA_INFO_EDIT_DEV')==='1';
    }

    /** Durable intent and result in INTRA; exact CAS in WEB. */
    public static function save(string $actor,string $scope,int $id,string $dni,array $changes): array
    {
        if (!self::enabled() || $scope!=='general') throw new RuntimeException('Auditoria no disponible',503);
        ksort($changes);
        $plan=IntranetStudentPersonalEditor::plan($scope,$id,$dni,$changes);
        $request=bin2hex(random_bytes(16));
        $record=self::envelope((string)getenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'),$request,$actor,$id,$scope,$dni,$plan['audit']);
        require_once __DIR__.'/LegacyConnexioWeb.php';
        $journal=IntranetStudentAuditJournal::open();$db=null;
        try {
            $journal->lock($id);$db=new LegacyConnexioWeb();$db->connectarBD();
            $conn=$db->connexio;
            if ($db->nomBD!=='web_dev' || !$conn->set_charset('utf8mb4') || !$conn->autocommit(true)
                || !$conn->query("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')")) {
                throw new RuntimeException('Auditoria no disponible',503);
            }
            // Qualify and bind the actual statement before creating UNKNOWN.
            // No mutation is possible until the journal intent is durable.
            $stmt=$db->prepare($plan['sql']);
            if (!$stmt) throw new RuntimeException('Edició no disponible',503);
            try {
                $params=$plan['params'];
                if (!$stmt->bind_param($plan['types'],...$params)) throw new RuntimeException('Edició no disponible',503);
                $journal->insert('GENERAL_V1',$request,$actor,$id,$scope,$record['fields'],$record['nonce'],$record['ciphertext'],null);
                // Interrupted from now until finalization: UNKNOWN; no retry.
                if (!$stmt->execute()) throw new RuntimeException('Edició no disponible',503);
                $affected=$stmt->affected_rows;
                if ($affected>1 || $affected<0) throw new RuntimeException('Resultat d’edició no verificat',503);
                $outcome=$affected===1?'APPLIED':'CONFLICT';
            } finally { $stmt->close(); }
            $journal->finish('GENERAL_V1',$request,$outcome);
            if ($outcome==='CONFLICT') throw new RuntimeException('Les dades han canviat o la matrícula necessita una revisió específica. Torna a obrir l’edició.',409);
            return ['request_key'=>$request];
        } finally {
            try {if ($db!==null && $db->connexio instanceof mysqli) $db->desconectarBD();} finally {$journal->desconectarBD();}
        }
    }
}
