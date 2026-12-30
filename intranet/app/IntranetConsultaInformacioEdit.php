<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetStudentPersonalEditor.php';
require_once __DIR__.'/IntranetStudentAuditJournal.php';
require_once __DIR__.'/IntranetConsultaInformacioCertificate.php';
require_once __DIR__.'/IntranetConsultaInformacioPostal.php';

/** Non-sensitive stage for the authenticated operator; previous error stays private. */
final class IntranetConsultaInfoEditUnavailable extends RuntimeException
{
    public readonly string $stage;
    public function __construct(string $stage,Throwable $previous)
    {
        $this->stage=in_array($stage,['AUDIT_SECRET','PAYMENT_AUDIT_SECRET','WRITER_SCOPE','WRITER_GATE','WRITER_CONFIG','WRITER_CONNECTION','WRITER_SESSION','WRITER_SERVER',
            'WRITER_EXPLAIN_PREPARE','WRITER_EXPLAIN_BIND','WRITER_EXPLAIN_EXECUTE','WRITER_EXPLAIN_RESULT',
            'WRITER_DML_PREPARE','WRITER_DML_BIND','WRITER_DML_UNKNOWN','AUDIT_JOURNAL',
            'AUDIT_JOURNAL_ENVIRONMENT','AUDIT_JOURNAL_CONFIG_MISSING','AUDIT_JOURNAL_CONFIG_NOT_INDEPENDENT',
            'AUDIT_JOURNAL_CONNECTION','AUDIT_JOURNAL_SESSION','AUDIT_JOURNAL_TABLE_ENGINE','AUDIT_JOURNAL_SCHEMA_SELECT',
            'AUDIT_JOURNAL_SCHEMA_INSERT','AUDIT_JOURNAL_SCHEMA_UPDATE','AUDIT_CONNECTION','OPTIONAL_SCHEMA','EXACT_ROW','PERSONAL_ROW','POSTAL','PERSONAL_SNAPSHOT','REVALIDATION'],true)?$stage:'UNKNOWN';
        parent::__construct('Edició de matrícula no disponible',503,$previous);
    }
    /** Safe correlated diagnostics, including the underlying driver/PHP error.
     * Exception messages and traces may contain personal values or credentials. */
    public static function diagnostic(Throwable $error): string
    {
        $parts=[];
        for ($depth=0;$error!==null&&$depth<4;$depth++,$error=$error->getPrevious()) {
            if ($error instanceof self) $parts[]='edit_stage='.$error->stage;
            if ($error instanceof IntranetStudentAuditJournalUnavailable) $parts[]='journal_stage='.$error->stage;
            $file=basename($error->getFile());
            if (!preg_match('/^[A-Za-z0-9_.-]{1,100}[.]php$/D',$file)) $file='unknown';
            $class=get_class($error);
            if (!preg_match('/^[A-Za-z0-9_\\\\]{1,120}$/D',$class)) $class='Throwable';
            $parts[]='cause'.$depth.'='.$class.'@'.$file.':'.$error->getLine();
            if ($error instanceof mysqli_sql_exception) {
                $state=$error->getSqlState();
                $parts[]='cause'.$depth.'_mysql_errno='.(int)$error->getCode();
                if (preg_match('/^[A-Z0-9]{5}$/D',$state)) $parts[]='cause'.$depth.'_sqlstate='.$state;
            } elseif ($error instanceof RuntimeException && $error->getMessage()==='WEB driver failure') {
                $parts[]='cause'.$depth.'_mysql_errno='.(int)$error->getCode();
            }
            if ($error instanceof Error) {
                $message=$error->getMessage();
                $kind=match(true) {
                    str_starts_with($message,'Call to undefined method ')=>'MISSING_METHOD',
                    str_starts_with($message,'Call to undefined function ')=>'MISSING_FUNCTION',
                    preg_match('/^(?:Class|Interface|Trait) .+ not found$/D',$message)===1=>'MISSING_TYPE',
                    str_starts_with($message,'Failed opening required ')=>'REQUIRE_FAILED',
                    str_starts_with($message,'Undefined constant ')=>'MISSING_CONSTANT',
                    $error instanceof TypeError=>'TYPE_ERROR',
                    $error instanceof ParseError=>'PARSE_ERROR',
                    default=>'OTHER_PHP_ERROR',
                };
                $parts[]='cause'.$depth.'_php_kind='.$kind;
            }
        }
        return implode(' ',$parts);
    }

    /** The generic legacy tripwire's 409 is a configuration denial for these
     * known admin writers, not an optimistic-concurrency conflict. No change
     * to the shared guard or the authorization it enforces. */
    public static function legacyWriterDenied(Throwable $error): bool
    {
        return $error instanceof RuntimeException && $error->getCode()===409
            && $error->getMessage()==='Legacy economic or unqualified SQL blocked; use the authorized SIF operation';
    }
    public static function wrap(string $stage,Throwable $error):Throwable
    {
        if (in_array($stage,['WRITER_CONFIG','WRITER_CONNECTION','WRITER_SESSION'],true)
            && self::legacyWriterDenied($error)) return new self('WRITER_SCOPE',$error);
        if ($error instanceof self || (!($error instanceof mysqli_sql_exception) && in_array($error->getCode(),[401,403,404,409,422],true))) return $error;
        if ($error instanceof IntranetStudentAuditJournalUnavailable) $stage='AUDIT_JOURNAL_'.$error->stage;
        return new self($stage,$error);
    }
}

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
                json_encode(['dni'=>$dni,'changes'=>$plan['changes'],'params'=>$plan['params'],'effects'=>$plan['effects']??null],JSON_THROW_ON_ERROR),$aad,$nonce,$key);
        } finally { sodium_memzero($key); }
        return [$fields,bin2hex($nonce),base64_encode($cipher)];
    }

    /** Private operator inspection only. Authentication includes canonical JSON array;
     * MySQL JSON storage may add whitespace. Never return plaintext to an HTTP endpoint. */
    public static function openEnvelope(string $secret,string $request,string $actor,int $id,string $fields,string $nonce,string $cipher): array
    {
        if (strlen($secret)<32 || !preg_match('/^[a-f0-9]{32}$/D',$request) || !preg_match('/^[a-f0-9]{48}$/D',$nonce)
            || $id<1 || trim($actor)==='' || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt'))
            throw new RuntimeException('Auditoria no disponible',503);
        $list=json_decode($fields,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($list)||!array_is_list($list)||!$list||!array_reduce($list,static fn(bool $ok,mixed $v):bool=>$ok&&is_string($v),true))
            throw new RuntimeException('Auditoria no disponible',503);
        $aad=json_encode(['v1',$request,$actor,$id,'enrollment',json_encode($list,JSON_THROW_ON_ERROR)],JSON_THROW_ON_ERROR);
        $key=hash_hmac('sha256','intranet-consulta-info-edit-audit/v1',$secret,true);
        $raw=base64_decode($cipher,true);
        if ($raw===false) {sodium_memzero($key);throw new RuntimeException('Auditoria no disponible',503);}
        try {$clear=sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($raw,$aad,hex2bin($nonce),$key);}
        finally {sodium_memzero($key);}
        if ($clear===false) throw new RuntimeException('Auditoria no autenticada',503);
        try {$payload=json_decode($clear,true,512,JSON_THROW_ON_ERROR);}
        finally {sodium_memzero($clear);}
        if (!is_array($payload)||!is_string($payload['dni']??null)||!is_array($payload['changes']??null))
            throw new RuntimeException('Auditoria no disponible',503);
        return $payload;
    }

    private static function effectColumns(): array
    {
        $columns=[];
        foreach (IntranetStudentPersonalEditor::fields('enrollment') as $key=>$field)
            if ($key!=='observacions') $columns[$key]=$field[0];
        return $columns+IntranetConsultaInformacioPostal::COLUMNS+
            [self::NOTE_FIELD=>'OBSERVACIONS_HUMANES',IntranetConsultaInformacioCertificate::FIELD=>'CERTIFICAT'];
    }

    /** Evidence records actual normalized writes, not just user input. */
    private static function effects(array $sets,array $new,array $changes): array
    {
        $map=array_flip(self::effectColumns());$effects=[];
        foreach (explode(', ',implode(', ',$sets)) as $i=>$set) {
            if (!preg_match('/^i\.(?:`([^`]+)`|([A-Z_]+))\s*=\s*\?$/D',$set,$m))
                throw new LogicException('Contracte d’auditoria modificat');
            $column=$m[1]!==''?$m[1]:$m[2];
            $key=$map[$column]??null;
            if ($key===null || !array_key_exists($key,$changes) || !array_key_exists($i,$new))
                throw new LogicException('Contracte d’auditoria modificat');
            $effects[$key]=['before'=>$changes[$key]['old'],'after'=>$new[$i]];
        }
        return $effects;
    }

    public static function review(string $request): array
    {
        if (PHP_SAPI!=='cli'||!preg_match('/^[a-f0-9]{32}$/D',$request)) throw new RuntimeException('Operació no admesa',403);
        $journal=IntranetStudentAuditJournal::open();
        try {[$actor,$id,$fields,$nonce,$cipher,$outcome]=$journal->readModal($request);}
        finally {$journal->desconectarBD();}
        $db=self::connect();
        try {
            $payload=self::openEnvelope(self::secret(),$request,$actor,(int)$id,$fields,$nonce,$cipher);
            $result=['request'=>$request,'outcome'=>$outcome,'comparison'=>'LEGACY_ENVELOPE_NO_EFFECTS'];
            $effects=$payload['effects']??null;
            if (!is_array($effects)||!$effects) return $result;
            $map=self::effectColumns();$columns=[];
            foreach ($effects as $key=>$effect) {
                if (!isset($map[$key])||!is_array($effect)||count($effect)!==2
                    || !array_key_exists('before',$effect)||!array_key_exists('after',$effect))
                    throw new RuntimeException('Auditoria no disponible',503);
                $columns[]='`'.$map[$key].'`';
            }
            $stmt=self::execute($db->connexio,'SELECT '.implode(',',$columns).' FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2','is',[(int)$id,$payload['dni']]);
            try {
                if(!$stmt->store_result()) throw new RuntimeException('Auditoria no disponible',503);
                if($stmt->num_rows!==1) {$result['comparison']='ROW_NOT_FOUND_OR_AMBIGUOUS';return $result;}
                $row=array_fill(0,count($effects),null);$refs=[];
                foreach($row as &$v)$refs[]=&$v;unset($v);
                if(!$stmt->bind_result(...$refs)||$stmt->fetch()!==true) throw new RuntimeException('Auditoria no disponible',503);
            } finally {$stmt->close();}
            $before=true;$after=true;$i=0;
            foreach($effects as $effect) {
                $value=$row[$i++];
                $value=$value===null?null:(string)$value;
                $before=$before&&$value===$effect['before'];$after=$after&&$value===$effect['after'];
            }
            // Matching values are not proof that this request wrote them.
            $result['comparison']=$before&&$after?'MATCHES_BOTH':($after?'MATCHES_AFTER':($before?'MATCHES_BEFORE':'MIXED_OR_CHANGED'));
            return $result;
        } finally {$db->desconectarBD();}
    }

    /** Exact WEB reads use the read-only reader; the authorised administrative
     * mutation runs on its separate private writer and verifies the same owner. */
    private static function connect(): ConnexioWeb
    {
        $db=null;$stage='AUDIT_SECRET';
        try {
            self::secret();$stage='WRITER_CONNECTION';
            $db=new ConnexioWeb();$db->connectarBD();
            $stage='WRITER_SESSION';
            IntranetMysqliConnection::requireReadOnly($db->connexio,'web_dev');
            return $db;
        } catch(Throwable $e) {
            error_log('INTRA_CONSULTA_INFO_EDIT_CONNECT stage='.$stage.' '.IntranetConsultaInfoEditUnavailable::diagnostic($e));
            if ($db!==null) $db->desconectarBD();
            throw IntranetConsultaInfoEditUnavailable::wrap($stage,$e);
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

    private static function hasHumanNotes(mysqli $db): bool
    {
        return self::hasOptionalColumn($db,'OBSERVACIONS_HUMANES');
    }

    private static function hasOptionalColumn(mysqli $db,string $column): bool
    {
        if (!in_array($column,['OBSERVACIONS_HUMANES','correu_curs_superat'],true))
            throw new LogicException('Columna no admesa');
        $stmt=self::execute($db,"SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME=?",'s',[$column]);
        try {
            if (!$stmt->store_result() || $stmt->num_rows>1)
                throw new RuntimeException('Esquema de matrícula no disponible',503);
            return $stmt->num_rows===1;
        } finally {$stmt->close();}
    }

    /** Column absence is not a blank note. Only the optional column is excluded. */
    public static function exactSql(bool $humanNotesAvailable,bool $certificateMailAvailable=true): string
    {
        return 'SELECT ID,ANY,MES,CURS,Grup,`INSC CURS`,GENERAT,USUARI,CERTIFICAT,`OBS CERT`,
            '.($certificateMailAvailable?'correu_curs_superat':'NULL AS correu_curs_superat').','.($humanNotesAvailable?'OBSERVACIONS_HUMANES':'NULL AS OBSERVACIONS_HUMANES')
            .' FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2';
    }

    private static function exact(mysqli $db,int $id,string $dni,bool $humanNotesAvailable,bool $certificateMailAvailable=true): array
    {
        $stmt=self::execute($db,self::exactSql($humanNotesAvailable,$certificateMailAvailable),'is',[$id,$dni]);
        try {
            if (!$stmt->store_result() || $stmt->num_rows!==1) throw new RuntimeException('La matrícula ha canviat',409);
            $row=array_fill(0,12,null);
            $refs=[];foreach($row as &$v)$refs[]=&$v;unset($v);
            if (!$stmt->bind_result(...$refs) || $stmt->fetch()!==true) throw new RuntimeException('Lectura no disponible',503);
            return $row;
        } finally {$stmt->close();}
    }

    /** Read the shared editor's fixed allowlist using this exact verified
     * WEB DEV writer session; the value tuple is reread and anchored. */
    private static function personalValues(mysqli $db,int $id,string $dni): array
    {
        $fields=IntranetStudentPersonalEditor::fields('enrollment');
        $columns=array_map(static fn(array $f):string=>'i.`'.$f[0].'`',$fields);
        $stmt=self::execute($db,'SELECT '.implode(',',$columns).' FROM inscripcions i
            WHERE i.ID=? AND BINARY i.DNI=BINARY ? LIMIT 2','is',[$id,$dni]);
        try {
            if (!$stmt->store_result()||$stmt->num_rows!==1) throw new RuntimeException('La matrícula ha canviat',409);
            $values=array_fill_keys(array_keys($fields),null);$refs=[];
            foreach ($values as &$v) $refs[]=&$v;unset($v);
            if (!$stmt->bind_result(...$refs)||$stmt->fetch()!==true)
                throw new RuntimeException('Lectura no disponible',503);
            return array_map(static fn(mixed $v):?string=>$v===null?null:(string)$v,$values);
        } finally {$stmt->close();}
    }

    /** The field projection must exactly match all editable bytes from the
     * verified row and never omit, duplicate or invent fields. */
    public static function matchesPersonalSnapshot(array $data,array $values): bool
    {
        if (!is_array($data['fields']??null)) return false;
        $seen=[];
        foreach ($data['fields'] as $field) {
            $key=$field['key']??null;
            if (!is_string($key)||!array_key_exists($key,$values)||isset($seen[$key])
                || !is_bool($field['editable']??null)||!array_key_exists('value',$field)) return false;
            if ($field['editable'] && $field['value']!==$values[$key]) return false;
            $seen[$key]=true;
        }
        return count($seen)===count($values);
    }

    private static function anchor(array $row,string $dni,string $actor,?array $postal,array $personal,bool $humanNotesAvailable,bool $certificateMailAvailable): string
    {
        // Note, certification, address and personal field changes invalidate the prior editor.
        return hash_hmac('sha256',json_encode([$actor,$dni,$row,$postal,$personal,$humanNotesAvailable,$certificateMailAvailable],JSON_THROW_ON_ERROR),self::secret());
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
        $stage='AUDIT_CONNECTION';$db=null;
        try {
            $stage='AUDIT_SECRET';self::secret();
            $stage='AUDIT_JOURNAL';
            $journal=IntranetStudentAuditJournal::open();$journal->desconectarBD();
            $db=self::connect();
            $stage='OPTIONAL_SCHEMA';$humanNotesAvailable=self::hasHumanNotes($db->connexio);
            $certificateMailAvailable=self::hasOptionalColumn($db->connexio,'correu_curs_superat');
            $stage='EXACT_ROW';$row=self::exact($db->connexio,$id,$dni,$humanNotesAvailable,$certificateMailAvailable);
            $stage='PERSONAL_ROW';$personal=self::personalValues($db->connexio,$id,$dni);
            $stage='POSTAL';$postal=IntranetConsultaInformacioPostal::read($db->connexio,$id,$dni);
            $stage='PERSONAL_SNAPSHOT';$data=IntranetStudentPersonalEditor::snapshotFromExactValues('enrollment',$id,$personal);
            if (!self::matchesPersonalSnapshot($data,$personal))
                throw new RuntimeException('La matrícula ha canviat durant l’edició.',409);
            // Legacy observations can be machine-readable. Keep original bytes read-only.
            $data['fields']=array_values(array_filter($data['fields'],static fn(array $f):bool=>
                $f['key']!=='observacions' && !($f['key']==='comentaris' && self::technical($f['value']??null))));
            if (!$certificateMailAvailable) {
                // Missing certificate evidence cannot disable ordinary edits.
                // Keep all certificate changes unavailable until the schema is present.
                foreach ($data['fields'] as &$field) {
                    if ($field['key']==='obs_cert') {$field['editable']=false;$field['value']=null;}
                }
                unset($field);
            }
            $note=$row[11]===null?null:(string)$row[11];
            $editable=true;try {self::text($note,true);} catch(RuntimeException $e){$editable=false;}
            if ($humanNotesAvailable) $data['fields'][]=['key'=>self::NOTE_FIELD,'label'=>'Observacions humanes','value'=>$editable?$note:null,
                'editable'=>$editable,'multiline'=>true,'required'=>false,'max'=>4000,'append_only'=>false];
            // Optional, explicitly requested certification correction is an independent action.
            try {
                $proof=$certificateMailAvailable?IntranetConsultaInformacioCertificate::proposal($db->connexio,$id,$dni,$row):null;
                if ($proof!==null) $data['fields'][]=[
                    'key'=>IntranetConsultaInformacioCertificate::FIELD,'label'=>'Corregeix resultat acadèmic acreditat',
                    'value'=>$row[8],'editable'=>true,'multiline'=>false,'required'=>false,'max'=>20,
                    'append_only'=>false,'action_label'=>$proof['desired']===''?'Marca com a superat':'Marca com a no aprovat'];
            } catch(Throwable $error) {
                // Missing owner ACL/config or evidence does not block unrelated safe edit fields.
            }
            if ($postal!==null) {
                $data['fields']=array_values(array_filter($data['fields'],static fn(array $f):bool=>
                    !array_key_exists($f['key'],IntranetConsultaInformacioPostal::COLUMNS)));
                $data['fields']=array_merge($data['fields'],IntranetConsultaInformacioPostal::fields($postal));
            }
            $stage='REVALIDATION';
            if ($humanNotesAvailable!==self::hasHumanNotes($db->connexio)
                || $certificateMailAvailable!==self::hasOptionalColumn($db->connexio,'correu_curs_superat')
                || $row!==self::exact($db->connexio,$id,$dni,$humanNotesAvailable,$certificateMailAvailable)
                || $personal!==self::personalValues($db->connexio,$id,$dni)
                || $postal!==IntranetConsultaInformacioPostal::read($db->connexio,$id,$dni))
                throw new RuntimeException('La matrícula ha canviat durant l’edició.',409);
            $stage='WRITER_SCOPE';
            require_once __DIR__.'/IntranetStudentAdminWebWriter.php';
            IntranetStudentAdminWebWriter::probe('enrollment',$id,$dni,$data['fields'],$db->connexio);
            $data['edit_token']=self::anchor($row,$dni,$actor,$postal,$personal,$humanNotesAvailable,$certificateMailAvailable);
            return $data;
        } catch(Throwable $error) {
            error_log('INTRA_CONSULTA_INFO_EDIT_SNAPSHOT stage='.$stage.' '.IntranetConsultaInfoEditUnavailable::diagnostic($error));
            throw IntranetConsultaInfoEditUnavailable::wrap($stage,$error);
        } finally {if ($db!==null) $db->desconectarBD();}
    }

    /** The only SQL plan admitted for this gate. Reuse existing validation for personal fields
     * and certificate-note append, never the identity or economic fields.
     */
    public static function plan(int $id,string $dni,array $changes,array $row,?array $postal=null,bool $humanNotesAvailable=true,bool $certificateMailAvailable=true): array
    {
        if ($id<1 || $dni==='' || $changes===[] || array_is_list($changes) || count($changes)>12 || count($row)!==12 || (string)$row[0]!== (string)$id)
            throw new RuntimeException('Canvis invàlids',422);
        if (!$certificateMailAvailable && (array_key_exists('obs_cert',$changes)
            || array_key_exists(IntranetConsultaInformacioCertificate::FIELD,$changes)))
            throw new RuntimeException('Camps del certificat no disponibles en l’esquema actual',422);
        ksort($changes);
        $base=$changes;$note=$base[self::NOTE_FIELD]??null;unset($base[self::NOTE_FIELD]);
        if (array_key_exists('observacions',$base)) throw new RuntimeException('Observacions originals protegides',422);
        if (array_key_exists('comentaris',$base) && (!is_array($base['comentaris']) || self::technical($base['comentaris']['old']??null) || self::technical($base['comentaris']['value']??null)))
            throw new RuntimeException('Comentari tècnic protegit',422);
        $sets=[];$new=[];$where=[];$old=[];
        if ($postal!==null) {
            $postalChanges=array_intersect_key($base,IntranetConsultaInformacioPostal::COLUMNS);
            if ($postalChanges!==[]) {
                $address=IntranetConsultaInformacioPostal::plan($postal,$postalChanges,true);
                $sets=$address['sets'];$new=$address['new'];$where=$address['where'];$old=$address['old'];
                $base=array_diff_key($base,IntranetConsultaInformacioPostal::COLUMNS);
            }
        }
        $p=null;
        if ($base!==[]) {
            try {
                $p=IntranetStudentPersonalEditor::plan('enrollment',$id,$dni,$base);
            } catch (RuntimeException $error) {
                // A validated, unchanged personal block must not discard a note or address.
                // The shared planner exposes no distinct exception type for this case.
                if ($error->getCode()!==422 || $error->getMessage()!=='No hi ha canvis per desar') throw $error;
            }
        }
        if ($p!==null) {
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
            $new=array_merge($new,array_slice($p['params'],0,$n));
            $where[]=substr($rest,$pos+5);
            $old=array_merge($old,array_slice($p['params'],$n+2));
        }
        if (array_key_exists(self::NOTE_FIELD,$changes)) {
            if (!$humanNotesAvailable) throw new RuntimeException('Observacions humanes no disponibles en l’esquema actual',422);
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
            if ($col==='OBSERVACIONS_HUMANES' && !$humanNotesAvailable) continue;
            if ($col==='correu_curs_superat' && !$certificateMailAvailable) continue;
            $where[]='(BINARY CONVERT(i.`'.$col.'` USING utf8mb4) <=> BINARY ?)';
            $old[]=$row[$i+1]===null?null:(string)$row[$i+1];
        }
        $effects=self::effects($sets,$new,$changes);
        $changes=array_intersect_key($changes,$effects);
        return ['sql'=>'UPDATE inscripcions i SET '.implode(', ',$sets).' WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND '.implode(' AND ',$where),
            'types'=>str_repeat('s',count($new)).'is'.str_repeat('s',count($old)),
            'params'=>array_merge($new,[$id,$dni],$old),'fields'=>array_keys($changes),'changes'=>$changes,
            'effects'=>$effects];
    }

    public static function save(string $actor,int $id,string $dni,array $changes,string $token): void
    {
        $secret=self::secret();$journal=IntranetStudentAuditJournal::open();$db=null;$lock=null;
        try {
            $journal->lock($id);$db=self::connect();
            $conn=$db->connexio;
            // Serialize this modal's own writes; the SQL CAS remains the fence against other circuits.
            $lock='intra_consulta_info_edit:'.$id;
            $stmt=self::execute($conn,'SELECT GET_LOCK(?, 3)','s',[$lock]);
            try {
                $locked=null;
                if (!$stmt->bind_result($locked)||$stmt->fetch()!==true||(int)$locked!==1)
                    throw new RuntimeException('Edició de matrícula en curs',409);
            } finally {$stmt->close();}
            $humanNotesAvailable=self::hasHumanNotes($conn);
            $certificateMailAvailable=self::hasOptionalColumn($conn,'correu_curs_superat');
            $row=self::exact($conn,$id,$dni,$humanNotesAvailable,$certificateMailAvailable);
            $postal=IntranetConsultaInformacioPostal::read($conn,$id,$dni);
            $personal=self::personalValues($conn,$id,$dni);
            if (!preg_match('/^[a-f0-9]{64}$/D',$token)||!hash_equals(self::anchor($row,$dni,$actor,$postal,$personal,$humanNotesAvailable,$certificateMailAvailable),$token))
                throw new RuntimeException('La matrícula ha canviat. Torna a obrir l’edició.',409);
            $certificate=array_key_exists(IntranetConsultaInformacioCertificate::FIELD,$changes);
            $writer=null;
            if ($certificate) {
                if (!$certificateMailAvailable) throw new RuntimeException('Resultat acadèmic no acreditat',409);
                $change=$changes[IntranetConsultaInformacioCertificate::FIELD];
                if(count($changes)!==1 || !is_array($change) || count($change)!==2 || !array_key_exists('old',$change)
                    || $change['old']!==$row[8] || ($change['value']??null)!=='correct')
                    throw new RuntimeException('Desa la correcció acadèmica separadament',422);
                $proof=IntranetConsultaInformacioCertificate::proposal($conn,$id,$dni,$row);
                if ($proof===null) throw new RuntimeException('Resultat acadèmic no acreditat',409);
                $plan=IntranetConsultaInformacioCertificate::plan($id,$dni,$row,$proof);
                require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
                $writer=IntranetConsultaInformacioCertificate::writer($conn,IntranetLegacyDatabaseConfig::read('WEB')['user']);
            } else {
                $plan=self::plan($id,$dni,$changes,$row,$postal,$humanNotesAvailable,$certificateMailAvailable);
            }
            $request=bin2hex(random_bytes(16));
            [$fields,$nonce,$cipher]=self::envelope($secret,$request,$actor,$id,$dni,$plan);
            if ($writer!==null) {
                // The independent academic correction remains outside the new
                // administrative exception. Bind the real PDO CAS before UNKNOWN.
                $query=$writer->prepare($plan['sql']);
                if (!$query instanceof PDOStatement) throw new RuntimeException('Operació de matrícula no disponible',503);
                try {
                    foreach ($plan['params'] as $index=>$value) {
                        if (!$query->bindValue($index+1,$value,$value===null?PDO::PARAM_NULL:PDO::PARAM_STR))
                            throw new RuntimeException('No s’han pogut preparar les dades',503);
                    }
                    $journal->insert('MODAL_V1',$request,$actor,$id,'enrollment',$fields,$nonce,$cipher,null);
                    if (!$query->execute()) throw new RuntimeException('Resultat no verificat',503);
                    $affected=$query->rowCount();
                } finally {$query->closeCursor();}
            } else {
                require_once __DIR__.'/IntranetStudentAdminWebWriter.php';
                $affected=IntranetStudentAdminWebWriter::applyModal($id,$dni,$changes,$row,$postal,$humanNotesAvailable,
                    $certificateMailAvailable,$journal,$request,$actor,$fields,$nonce,$cipher,$conn);
            }
            if (!in_array($affected,[0,1],true)) throw new RuntimeException('Resultat no verificat',503);
            $outcome=$affected===1?'APPLIED':'CONFLICT';
            $journal->finish('MODAL_V1',$request,$outcome);
            if ($outcome==='CONFLICT') throw new RuntimeException('La matrícula ha canviat. Torna a obrir l’edició.',409);
        } finally {
            if ($lock!==null) {
                try { $release=self::execute($db->connexio,'SELECT RELEASE_LOCK(?)','s',[$lock]); $release->close(); }
                catch(Throwable $ignored) { /* Connection close is the fallback. */ }
            }
            try {if ($db!==null) $db->desconectarBD();} finally {$journal->desconectarBD();}
        }
    }
}
