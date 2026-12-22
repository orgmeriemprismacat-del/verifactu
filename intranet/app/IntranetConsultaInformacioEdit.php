<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetStudentPersonalEditor.php';
require_once __DIR__.'/IntranetConsultaInformacioCertificate.php';

/** Only the selected enrollment modal. No general profile, payment or lifecycle writer. */
final class IntranetConsultaInformacioEdit
{
    public const NOTE_FIELD='observacions_humanes';
    public static function enabled(): bool
    {
        return getenv('SIF_ENV')==='development' && getenv('INTRA_CONSULTA_INFO_EDIT_DEV')==='1';
    }
    private static function secret(): string
    {
        $secret=(string)getenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET');
        if (!self::enabled() || strlen($secret)<32 || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            throw new RuntimeException('Auditoria de matrícula no disponible',503);
        }
        return $secret;
    }

    /** Durable journal is committed before the MyISAM-compatible CAS. */
    public static function envelope(string $secret,string $request,string $actor,int $id,string $dni,array $plan): array
    {
        if (strlen($secret)<32 || !preg_match('/^[a-f0-9]{32}$/D',$request) || trim($actor)==='' || strlen($actor)>255 || $id<1)
            throw new RuntimeException('Auditoria no disponible',503);
        $fields=json_encode($plan['fields'],JSON_THROW_ON_ERROR);
        $aad=json_encode(['v1',$request,$actor,$id,'enrollment',$fields],JSON_THROW_ON_ERROR);
        $key=hash_hmac('sha256','intranet-consulta-info-edit-audit/v1',$secret,true);
        $nonce=random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        try {
            $cipher=sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
                json_encode(['dni'=>$dni,'changes'=>$plan['changes'],'params'=>$plan['params']],JSON_THROW_ON_ERROR),$aad,$nonce,$key);
        } finally { sodium_memzero($key); }
        return [$fields,bin2hex($nonce),base64_encode($cipher)];
    }

    private static function connect(): LegacyConnexioWeb
    {
        self::secret();
        require_once __DIR__.'/LegacyConnexioWeb.php';
        $db=new LegacyConnexioWeb();
        try {
            $db->connectarBD();
            $conn=$db->connexio;
            if ($db->nomBD!=='web_dev' || !$conn->set_charset('utf8mb4') || !$conn->autocommit(true)
                || !$conn->query("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')")) {
                throw new RuntimeException('Edició de matrícula no disponible',503);
            }
            $r=$conn->query("SELECT ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_consulta_info_edit_audit'");
            if (!$r || $r->num_rows!==1 || ($r->fetch_row()[0]??null)!=='InnoDB') {
                if ($r) $r->free();
                throw new RuntimeException('Auditoria de matrícula no disponible',503);
            }
            $r->free();
            return $db;
        } catch(Throwable $e) {
            if ($db->connexio instanceof mysqli) $db->desconectarBD();
            throw $e;
        }
    }

    private static function execute(mysqli $db,string $sql,string $types,array $params): mysqli_stmt
    {
        $stmt=$db->prepare($sql);
        if (!$stmt) throw new RuntimeException('Operació de matrícula no disponible',503);
        if (!$stmt->bind_param($types,...$params) || !$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Operació de matrícula no disponible',503);
        }
        return $stmt;
    }

    private static function exact(mysqli $db,int $id,string $dni): array
    {
        $stmt=self::execute($db,'SELECT ID,ANY,MES,CURS,Grup,`INSC CURS`,GENERAT,USUARI,CERTIFICAT,`OBS CERT`,
            correu_curs_superat,OBSERVACIONS_HUMANES FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2','is',[$id,$dni]);
        try {
            if (!$stmt->store_result() || $stmt->num_rows!==1) throw new RuntimeException('La matrícula ha canviat',409);
            $row=array_fill(0,12,null);
            $refs=[];foreach($row as &$v)$refs[]=&$v;unset($v);
            if (!$stmt->bind_result(...$refs) || $stmt->fetch()!==true) throw new RuntimeException('Lectura no disponible',503);
            return $row;
        } finally {$stmt->close();}
    }

    private static function anchor(array $row,string $dni,string $actor): string
    {
        // Note changes and certification state invalidate the prior editor.
        return hash_hmac('sha256',json_encode([$actor,$dni,$row],JSON_THROW_ON_ERROR),self::secret());
    }

    private static function text(mixed $value,bool $old=false): ?string
    {
        if ($old && $value===null) return null;
        if (!is_string($value) || strlen($value)>16000 || preg_match('//u',$value)!==1
            || preg_match_all('/./us',$value)>4000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)
            || strpbrk($value,'<>')!==false) throw new RuntimeException('Observació humana invàlida',422);
        if (self::technical($value)) throw new RuntimeException('No es permeten marcadors tècnics en notes humanes',422);
        return $old?$value:trim($value);
    }
    private static function technical(mixed $s): bool
    {
        return is_string($s) && (preg_match('/(?:^|[^A-Z0-9_])(?:PACK(?:_[A-Z0-9_]+)?|RID|RH1)\|/i',$s)===1
            || stripos($s,'CURS REGAL')!==false || stripos($s,'REVISAT DUPLICAT')!==false);
    }

    public static function snapshot(string $actor,int $id,string $dni): array
    {
        $db=self::connect();
        try {
            $row=self::exact($db->connexio,$id,$dni);
            $data=IntranetStudentPersonalEditor::snapshot('enrollment',$id,$dni);
            // Legacy observations can be machine-readable. Keep original bytes read-only.
            $data['fields']=array_values(array_filter($data['fields'],static fn(array $f):bool=>
                $f['key']!=='observacions' && !($f['key']==='comentaris' && self::technical($f['value']??null))));
            $note=$row[11]===null?null:(string)$row[11];
            $editable=true;try {self::text($note,true);} catch(RuntimeException $e){$editable=false;}
            $data['fields'][]=['key'=>self::NOTE_FIELD,'label'=>'Observacions humanes','value'=>$editable?$note:null,
                'editable'=>$editable,'multiline'=>true,'required'=>false,'max'=>4000,'append_only'=>false];
            // Optional, explicitly requested certification correction is an independent action.
            try {
                $proof=IntranetConsultaInformacioCertificate::proposal($db->connexio,$id,$dni,$row);
                if ($proof!==null) $data['fields'][]=[
                    'key'=>IntranetConsultaInformacioCertificate::FIELD,'label'=>'Corregeix resultat acadèmic acreditat',
                    'value'=>$row[8],'editable'=>true,'multiline'=>false,'required'=>false,'max'=>20,
                    'append_only'=>false,'action_label'=>$proof['desired']===''?'Marca com a superat':'Marca com a no aprovat'];
            } catch(Throwable $error) {
                // Missing owner ACL/config or evidence does not block unrelated safe edit fields.
            }
            $data['edit_token']=self::anchor($row,$dni,$actor);
            return $data;
        } finally {$db->desconectarBD();}
    }

    /** The only SQL plan admitted for this gate. Reuse existing validation for personal fields
     * and certificate-note append, never the identity or economic fields.
     */
    public static function plan(int $id,string $dni,array $changes,array $row): array
    {
        if ($id<1 || $dni==='' || $changes===[] || array_is_list($changes) || count($changes)>12 || count($row)!==12 || (string)$row[0]!== (string)$id)
            throw new RuntimeException('Canvis invàlids',422);
        ksort($changes);
        $base=$changes;$note=$base[self::NOTE_FIELD]??null;unset($base[self::NOTE_FIELD]);
        if (array_key_exists('observacions',$base)) throw new RuntimeException('Observacions originals protegides',422);
        if (array_key_exists('comentaris',$base) && (!is_array($base['comentaris']) || self::technical($base['comentaris']['old']??null) || self::technical($base['comentaris']['value']??null)))
            throw new RuntimeException('Comentari tècnic protegit',422);
        $sets=[];$new=[];$where=[];$old=[];
        if ($base!==[]) {
            $p=IntranetStudentPersonalEditor::plan('enrollment',$id,$dni,$base);
            $prefix='UPDATE inscripcions i SET ';
            $parts=explode(' WHERE ',substr($p['sql'],strlen($prefix)),2);
            $pos=isset($parts[1])?strpos($parts[1],' AND (BINARY CONVERT('):false;
            if (!str_starts_with($p['sql'],$prefix) || $pos===false
                || !in_array(substr($parts[1],0,$pos),['i.ID = ? AND i.DNI = ?','i.ID = ? AND BINARY i.DNI = BINARY ?'],true))
                throw new LogicException('Contracte de l’editor modificat');
            [$set,$rest]=$parts;
            $n=substr_count($set,'?');
            if ($n<1 || count($p['params'])!==2*$n+2 || $p['params'][$n]!==$id || $p['params'][$n+1]!==$dni)
                throw new LogicException('Contracte de paràmetres modificat');
            $sets[]=$set;
            $new=array_slice($p['params'],0,$n);
            $where[]=substr($rest,$pos+5);
            $old=array_slice($p['params'],$n+2);
        }
        if (array_key_exists(self::NOTE_FIELD,$changes)) {
            if (!is_array($note)||count($note)!==2||!array_key_exists('old',$note)||!array_key_exists('value',$note))
                throw new RuntimeException('Observació humana invàlida',422);
            $before=self::text($note['old'],true);$after=self::text($note['value']);
            if ($before!==($row[11]===null?null:(string)$row[11])) throw new RuntimeException('Observació modificada',409);
            if ($before!==$after && !($before===null && $after==='')) {
                $sets[]='i.OBSERVACIONS_HUMANES=?';$new[]=$after;
                $where[]='(BINARY i.OBSERVACIONS_HUMANES <=> BINARY ?)';$old[]=$before;
            }
        }
        if (!$sets) throw new RuntimeException('No hi ha canvis per desar',422);
        // Bind all identity/lifecycle/certificate context, not only changed fields.
        $anchor=['ANY','MES','CURS','Grup','INSC CURS','GENERAT','USUARI','CERTIFICAT','OBS CERT','correu_curs_superat','OBSERVACIONS_HUMANES'];
        foreach ($anchor as $i=>$col) {
            $where[]='(BINARY CONVERT(i.`'.$col.'` USING utf8mb4) <=> BINARY ?)';
            $old[]=$row[$i+1]===null?null:(string)$row[$i+1];
        }
        return ['sql'=>'UPDATE inscripcions i SET '.implode(', ',$sets).' WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND '.implode(' AND ',$where),
            'types'=>str_repeat('s',count($new)).'is'.str_repeat('s',count($old)),
            'params'=>array_merge($new,[$id,$dni],$old),'fields'=>array_keys($changes),'changes'=>$changes];
    }

    public static function save(string $actor,int $id,string $dni,array $changes,string $token): void
    {
        $secret=self::secret();$db=self::connect();$lock=null;
        try {
            $conn=$db->connexio;
            // Serialize this modal's own writes; the SQL CAS remains the fence against other circuits.
            $lock='intra_consulta_info_edit:'.$id;
            $stmt=self::execute($conn,'SELECT GET_LOCK(?, 3)','s',[$lock]);
            try {
                $locked=null;
                if (!$stmt->bind_result($locked)||$stmt->fetch()!==true||(int)$locked!==1)
                    throw new RuntimeException('Edició de matrícula en curs',409);
            } finally {$stmt->close();}
            $stmt=self::execute($conn,"SELECT request_key FROM intra_consulta_info_edit_audit
                WHERE enrollment_id=? AND outcome='UNKNOWN' LIMIT 1",'i',[$id]);
            try {
                if(!$stmt->store_result()) throw new RuntimeException('Auditoria no disponible',503);
                if($stmt->num_rows!==0) throw new RuntimeException('Hi ha una edició anterior sense confirmar. Cal revisar l’auditoria abans de continuar.',409);
            } finally {$stmt->close();}
            $row=self::exact($conn,$id,$dni);
            if (!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals(self::anchor($row,$dni,$actor),$token))
                throw new RuntimeException('La matrícula ha canviat. Torna a obrir l’edició.',409);
            $certificate=array_key_exists(IntranetConsultaInformacioCertificate::FIELD,$changes);
            $writer=null;
            if ($certificate) {
                $change=$changes[IntranetConsultaInformacioCertificate::FIELD];
                if(count($changes)!==1 || !is_array($change) || count($change)!==2 || !array_key_exists('old',$change)
                    || $change['old']!==$row[8] || ($change['value']??null)!=='correct')
                    throw new RuntimeException('Desa la correcció acadèmica separadament',422);
                $proof=IntranetConsultaInformacioCertificate::proposal($conn,$id,$dni,$row);
                if ($proof===null) throw new RuntimeException('Resultat acadèmic no acreditat',409);
                $plan=IntranetConsultaInformacioCertificate::plan($id,$dni,$row,$proof);
                $writer=IntranetConsultaInformacioCertificate::writer($conn,(string)$db->nomUsuari);
            } else {
                $plan=self::plan($id,$dni,$changes,$row);
            }
            $request=bin2hex(random_bytes(16));
            [$fields,$nonce,$cipher]=self::envelope($secret,$request,$actor,$id,$dni,$plan);
            $stmt=self::execute($conn,"INSERT INTO intra_consulta_info_edit_audit
                (request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,outcome)
                VALUES (?,?,?,'enrollment',?,?,?,'UNKNOWN')",'ssisss',[$request,$actor,$id,$fields,$nonce,$cipher]);
            try {if($stmt->affected_rows!==1) throw new RuntimeException('Auditoria no disponible',503);}
            finally {$stmt->close();}
            // UNKNOWN is durable: never claim rollback on MyISAM or automatically retry.
            if ($writer!==null) {
                $query=$writer->prepare($plan['sql']);
                $query->execute($plan['params']);
                $affected=$query->rowCount();
            } else {
                $stmt=self::execute($conn,$plan['sql'],$plan['types'],$plan['params']);
                try {$affected=$stmt->affected_rows;}
                finally {$stmt->close();}
            }
            if (!in_array($affected,[0,1],true)) throw new RuntimeException('Resultat no verificat',503);
            $outcome=$affected===1?'APPLIED':'CONFLICT';
            $stmt=self::execute($conn,"UPDATE intra_consulta_info_edit_audit SET outcome=?,finished_at=CURRENT_TIMESTAMP
                WHERE request_key=? AND outcome='UNKNOWN'",'ss',[$outcome,$request]);
            try {if($stmt->affected_rows!==1) throw new RuntimeException('Resultat d’auditoria no verificat',503);}
            finally {$stmt->close();}
            if ($outcome==='CONFLICT') throw new RuntimeException('La matrícula ha canviat. Torna a obrir l’edició.',409);
        } finally {
            if ($lock!==null) {
                try { $release=self::execute($db->connexio,'SELECT RELEASE_LOCK(?)','s',[$lock]); $release->close(); }
                catch(Throwable $ignored) { /* Connection close is the fallback. */ }
            }
            $db->desconectarBD();
        }
    }
}
