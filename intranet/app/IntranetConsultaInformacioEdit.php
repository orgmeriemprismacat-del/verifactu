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
        $this->stage=in_array($stage,['AUDIT_SECRET','PAYMENT_AUDIT_SECRET','WRITER_SCOPE','WRITER_GATE','WRITER_DEPLOYMENT','WRITER_PLAN','WRITER_CONFIG','WRITER_CONNECTION','WRITER_SESSION','WRITER_SERVER',
            'WRITER_EXPLAIN_PREPARE','WRITER_EXPLAIN_BIND','WRITER_EXPLAIN_EXECUTE','WRITER_EXPLAIN_RESULT',
            'WRITER_STORAGE','WRITER_DML_PREPARE','WRITER_DML_BIND','WRITER_DML_UNKNOWN','AUDIT_JOURNAL',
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
        return IntranetStudentAdminEnvironment::enabled('enrollment');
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
            IntranetMysqliConnection::requireReadOnly($db->connexio,IntranetStudentAdminEnvironment::webSchema());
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
        $context=[$actor,$dni,$row,$postal,$personal,$humanNotesAvailable,$certificateMailAvailable];
        if (getenv('SIF_ENV')!=='development') array_unshift($context,getenv('SIF_ENV'));
        return hash_hmac('sha256',json_encode($context,JSON_THROW_ON_ERROR),self::secret());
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
    // Validate before creating an UNKNOWN intent. A rejected strict-mode
    // conversion must not leave the enrollment awaiting manual review.
    public static function checkNoteStorage(string $value,string $charset,int $characters,int $bytes): void
    {
        self::checkTextStorage($value,$charset,$characters,$bytes,'Les observacions');
    }

    /** Count the characters and the bytes in the actual database encoding. */
    public static function checkTextStorage(string $value,string $charset,int $characters,int $bytes,string $subject): void
    {
        if ($characters<1 || $bytes<1) throw new RuntimeException('Esquema de text no disponible',503);
        if (preg_match('//u',$value)!==1) throw new RuntimeException($subject.': text invàlid.',422);
        $encoded=$value;
        if ($charset==='latin1') {
            if (!function_exists('iconv')) throw new RuntimeException('Validació de caràcters no disponible',503);
            $encoded=@iconv('UTF-8','Windows-1252',$value);
            if (is_string($encoded) && @iconv('Windows-1252','UTF-8',$encoded)!==$value) $encoded=false;
        } elseif (in_array($charset,['utf8','utf8mb3'],true)) {
            if (preg_match('/[\x{10000}-\x{10FFFF}]/u',$value)) $encoded=false;
        } elseif ($charset==='ascii') {
            if (preg_match('/[^\x00-\x7f]/',$value)) $encoded=false;
        } elseif ($charset!=='utf8mb4') {
            throw new RuntimeException('Codificació del camp no disponible',503);
        }
        if ($encoded===false)
            throw new RuntimeException($subject.': conté caràcters que aquesta matrícula no admet. Revisa el text.',422);
        if (strlen($encoded)>$bytes || preg_match_all('/./us',$value)>$characters)
            throw new RuntimeException($subject.': el text és massa llarg. Escurça’l.',422);
    }

    private static function validateNoteColumn(mysqli $db,string $value): void
    {
        $stmt=self::execute($db,"SELECT CHARACTER_SET_NAME, CHARACTER_MAXIMUM_LENGTH, CHARACTER_OCTET_LENGTH
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME=?",
            's',['OBSERVACIONS_HUMANES']);
        try {
            if (!$stmt->store_result() || $stmt->num_rows!==1 || !$stmt->bind_result($charset,$characters,$bytes)
                || $stmt->fetch()!==true || !$charset || !$characters || !$bytes)
                throw new RuntimeException('Esquema de les observacions no disponible',503);
            self::checkNoteStorage($value,$charset,(int)$characters,(int)$bytes);
        } finally {$stmt->close();}
    }

    private static function technical(mixed $s): bool
    {
        return is_string($s) && (preg_match('/(?:^|[^A-Z0-9_])(?:PACK(?:_[A-Z0-9_]+)?|RID|RH1)\|/i',$s)===1
            || stripos($s,'CURS REGAL')!==false || stripos($s,'REGAL SIF PENDENT')!==false || stripos($s,'REVISAT DUPLICAT')!==false);
    }

    public static function snapshot(string $actor,int $id,string $dni): array
    {
        $stage='AUDIT_CONNECTION';$db=null;
        try {
            $stage='AUDIT_SECRET';self::secret();
            $stage='AUDIT_JOURNAL';
            $journal=IntranetStudentAuditJournal::open();
            try { $journal->assertNoPending($id); }
            finally { $journal->desconectarBD(); }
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
                $proof=$certificateMailAvailable && getenv('SIF_ENV')==='development'?IntranetConsultaInformacioCertificate::proposal($db->connexio,$id,$dni,$row):null;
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
                // The anchor below compares the previous note in UTF-8, including for Latin1 tables.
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
                if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Correcció acadèmica no homologada en aquest entorn',403);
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
                if (isset($plan['effects'][self::NOTE_FIELD]))
                    self::validateNoteColumn($conn,$plan['effects'][self::NOTE_FIELD]['after']);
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

/** DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01.
 * Existing WEB DEV account, private connection, no generic SQL or raw statement
 * exposed. Every actual DML is generated by the existing bounded CAS planner,
 * natively EXPLAINed, prepared, bound, and journaled in INTRA before execution.
 */
final class IntranetStudentAdminWebWriter
{
    private const SESSION='SELECT DATABASE(),@@SESSION.autocommit,@@SESSION.transaction_read_only,@@SESSION.sql_mode,CURRENT_USER()';
    private const ADMIN_COLUMNS=[
        'nom'=>'NOM','cognoms'=>'COGNOMS','telefon'=>'TELEFON','adreca'=>'ADRECA','cp'=>'Codi_Postal','poblacio'=>'Poblacio',
        'perfil'=>'PERFIL','titulacio'=>'Titulacio','comentaris'=>'COMENTARIS','obs_cert'=>'OBS CERT',
        'observacions_humanes'=>'OBSERVACIONS_HUMANES','pais_domicili'=>'PAIS_DOMICILI',
    ];
    private const PAYMENT_COLUMNS=['pag_observacions'=>'pag_observacions','reclamat'=>'reclamat','data_reclamacio'=>'data_reclamacio'];

    private static function deny(string $stage,?Throwable $previous=null): never
    {
        throw new IntranetConsultaInfoEditUnavailable($stage,$previous??new RuntimeException('Editor WEB no qualificat',503));
    }

    private static function assertGate(string $scope): void
    {
        if (!IntranetStudentAdminEnvironment::enabled($scope)) self::deny('WRITER_GATE');
    }

    public static function columns(string $scope): array
    {
        return match($scope){
            'general'=>array_slice(self::ADMIN_COLUMNS,0,8,true),
            'enrollment'=>self::ADMIN_COLUMNS,
            'payment'=>self::PAYMENT_COLUMNS,
            default=>throw new InvalidArgumentException('Àmbit no admès'),
        };
    }

    /** Strict independent defence: reject any SET column outside the exact
     * logical owner, even if a future planner accidentally enlarges its scope. */
    public static function assertPlan(string $scope,int $id,string $dni,array $plan): void
    {
        $sql=$plan['sql']??'';$params=$plan['params']??null;$types=$plan['types']??null;
        if (!is_string($sql)||!is_array($params)||!is_string($types)||!array_is_list($params)
            ||$id<1||$dni===''||str_contains($sql,';')||str_contains($sql,'/*')||str_contains($sql,'--')
            ||!preg_match('/^UPDATE inscripcions i(?: LEFT JOIN inscripcions newer ON newer\.DNI = i\.DNI AND \(newer\.DATA_INSC > i\.DATA_INSC OR \(newer\.DATA_INSC = i\.DATA_INSC AND newer\.ID > i\.ID\)\))? SET (.+?) WHERE (.+)$/D',$sql,$m))
            self::deny('WRITER_SCOPE');
        $sets=explode(', ',$m[1]);$allowed=array_values(self::columns($scope));$seen=[];
        foreach ($sets as $set) {
            if (!preg_match('/^i\.(?:`([^`]+)`|([A-Z_]+))\s*=\s*\?$/D',$set,$column)) self::deny('WRITER_SCOPE');
            $name=$column[1]!==''?$column[1]:($column[2]??'');
            if (!in_array($name,$allowed,true)||in_array($name,$seen,true)) self::deny('WRITER_SCOPE');
            $seen[]=$name;
        }
        $n=count($sets);
        if (($params[$n]??null)!==$id||($params[$n+1]??null)!==$dni
            ||!preg_match('/^i\.ID\s*=\s*\? AND BINARY i\.DNI\s*=\s*BINARY \? AND /D',$m[2])
            ||($scope==='general')!==str_contains($sql,' LEFT JOIN inscripcions newer ')
            ||($scope==='general')!==str_contains($m[2],'newer.ID IS NULL AND ')
            ||substr_count($sql,'?')!==count($params)||strlen($types)!==count($params)
            ||$types!==str_repeat('s',$n).'is'.str_repeat('s',count($params)-$n-2)) self::deny('WRITER_SCOPE');
        $tail=preg_replace('/^i\.ID\s*=\s*\? AND BINARY i\.DNI\s*=\s*BINARY \? AND (?:newer\.ID IS NULL AND )?/D','',$m[2]);
        $casColumns=$scope==='enrollment'?array_merge($allowed,['ANY','MES','CURS','Grup','INSC CURS','GENERAT','USUARI','CERTIFICAT','correu_curs_superat']):$allowed;
        $compared=[];
        foreach (explode(' AND ',$tail) as $predicate) {
            if (!preg_match('/^\(BINARY CONVERT\(i\.\x60([^\x60]+)\x60 USING utf8mb4\) <=> BINARY \?\)$/D',$predicate,$match)
                ||!in_array($match[1],$casColumns,true)) self::deny('WRITER_SCOPE');
            $compared[]=$match[1];
        }
        if (array_diff($seen,$compared)!==[]) self::deny('WRITER_SCOPE');
    }

    private static function row(mysqli $db,string $sql): array
    {
        $r=$db->query($sql);
        if (!$r instanceof mysqli_result) throw new RuntimeException('WEB scope',(int)$db->errno);
        try {if ($r->num_rows!==1) self::deny('WRITER_SESSION');return $r->fetch_row()??[];}
        finally {$r->free();}
    }

    private static function session(mysqli $db,string $sql,string $user,string $schema): array
    {
        $row=self::row($db,$sql);$principal=(string)($row[4]??'');$at=strrpos($principal,'@');
        if (($row[0]??null)!==$schema||(string)($row[1]??'')!=='1'||(string)($row[2]??'')!=='0'
            ||$at===false||substr($principal,0,$at)!==$user) self::deny('WRITER_SESSION');
        return $row;
    }

    private static function sameServer(mysqli $db,array $settings,?mysqli $source=null): void
    {
        $reader=null;
        try {
            if ($source===null) {
                $reader=new ConnexioWeb();$reader->connectarBD();
                $source=$reader->connexio;
            }
            IntranetMysqliConnection::requireReadOnly($source,$settings['name']);
            $sql='SELECT DATABASE(),@@server_uuid';
            try {$a=self::row($db,$sql);$b=self::row($source,$sql);}
            catch(Throwable $e){
                // No UUID on MariaDB: require an exact canonical TCP endpoint as
                // well as the actual host, port and server id from both sessions.
                if ((int)$e->getCode()!==1193) throw $e;
                $dsn=(string)getenv('SIF_LEGACY_DB_DSN');$p=[];
                foreach(explode(';',substr($dsn,6)) as $part){$kv=explode('=',$part,2);if(count($kv)===2)$p[trim($kv[0])]=trim($kv[1]);}
                if (($p['host']??null)!==$settings['host']||(string)($p['port']??'3306')!==(string)$settings['port']) self::deny('WRITER_SERVER');
                $sql='SELECT DATABASE(),@@hostname,@@port,@@server_id';
                $a=self::row($db,$sql);$b=self::row($source,$sql);
            }
            if (($a[0]??null)!==$settings['name']||!is_string($a[1]??null)||$a[1]===''||$a!==$b) self::deny('WRITER_SERVER');
        } finally {if ($reader!==null) $reader->desconectarBD();}
    }

    /** The modal only needs the canonical WEB reader configuration. The
     * general profile retains its own deployment requirement. */
    public static function assertDeployment(string $scope='enrollment'): void
    {
        try {
            if ($scope==='general' && !in_array(getenv('SIF_ENV'),['preproduction','production'],true)) {
                require_once __DIR__.'/TransitionalDedicatedWebWriter.php';
                if (!method_exists(TransitionalDedicatedWebWriter::class,'studentAdminDevSettings'))
                    throw new RuntimeException('WEB writer dependency outdated',503);
                return;
            }
            if (!in_array($scope,['general','enrollment','payment'],true)) self::deny('WRITER_SCOPE');
            if (in_array(getenv('SIF_ENV'),['preproduction','production'],true)) {
                if (!is_callable([IntranetStudentAdminEnvironment::class,'preparedWebWriter'])) self::deny('WRITER_DEPLOYMENT');
                return;
            }
            require_once __DIR__.'/IntranetLegacyDatabaseConfig.php';
            if (!is_callable([IntranetLegacyDatabaseConfig::class,'read']))
                throw new RuntimeException('WEB configuration unavailable',503);
        } catch(Throwable $e) {
            if ($e instanceof IntranetConsultaInfoEditUnavailable) throw $e;
            self::deny('WRITER_DEPLOYMENT',$e);
        }
    }

    /** DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01. One source only.
     * Keep credential isolation even when the shared profile catalogue
     * is absent or older than the editor. Never try another account. */
    private static function modalSettings(string $scope): array
    {
        $dev=getenv('SIF_ENV')==='development';
        if (!in_array($scope,$dev?['enrollment','payment']:['general','enrollment','payment'],true)) self::deny('WRITER_SCOPE');
        self::assertGate($scope);
        $base=$dev?IntranetLegacyDatabaseConfig::read('WEB'):IntranetStudentAdminEnvironment::preparedWebWriter();
        self::assertGate($scope);
        if (($dev && $base['name']!=='web_dev')||str_starts_with(strtolower($base['host']),'p:')
            ||getenv('SIF_AEAT_ENABLED')!=='0'||getenv('SIF_FISCAL_QR_ENABLED')!=='0'
            ||($dev && getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1'
                &&(getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
                    ||getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1'))) self::deny('WRITER_CONFIG');

        // WEB_DB and SIF_LEGACY_DB are validated by the canonical reader
        // (including the binding to the same web_dev DSN).
        $prefixes=['SIF_DB','SIF_LEGACY_INTRANET_DB','SIF_LEGACY_HISTORY_DB','INTRA_STUDENT_AUDIT_DB',
            'SIF_UC002_WEB_WRITER','SIF_CLAIM_WEB_WRITER','SIF_REDSYS_WEB_WRITER','SIF_UC047_WEB_WRITE',
            'SIF_UC116_WEB_WRITE','SIF_NOVICE_WEB_WRITE','SIF_ENROLLMENT_CANCELLATION_WEB',
            'SIF_UC020B_WEB_WRITE','SIF_UC071_WEB_WRITE'];
        // Explicit catalogue also covers SAPI variables not enumerated by getenv().
        $profiles=['LEGACY_SHARED','GIFT_RESERVATION','GIFT_REDEMPTION','ENROLLMENT_JOURNAL',
            'WEB_ALLOCATOR','INTRA_ALLOCATOR','SENSITIVE_ENROLLMENT','EQUAL_CHANGE','COURSE_CHANGE_INTRA',
            'COURSE_CHANGE_SIF','COURSE_TERMS','CERTIFICATE','CANCELLATION','USOC_CHANGE',
            'DISCOUNT_DOCUMENTARY','DISCOUNT_SENSITIVE','DISCOUNT_NOVICE'];
        foreach ($profiles as $profile) foreach (['DEV','PRE','PROD'] as $env)
            $prefixes[]='SIF_TRANSITIONAL_'.$profile.'_'.$env;
        foreach (array_keys(getenv()) as $key) {
            if (preg_match('/^(SIF_TRANSITIONAL_[A-Z0-9_]+_(?:DEV|PRE|PROD))_(?:USER|PASSWORD)$/D',$key,$m))
                $prefixes[]=$m[1];
        }
        foreach (array_unique($prefixes) as $prefix) {
            $user=getenv($prefix.'_USER');$password=getenv($prefix.'_PASSWORD');
            if ((is_string($user)&&strcasecmp($user,$base['user'])===0)
                ||(is_string($password)&&hash_equals($base['password'],$password))) self::deny('WRITER_CONFIG');
        }
        return $base;
    }

    private static function open(string $scope,?mysqli $source=null): mysqli
    {
        self::assertGate($scope);self::assertDeployment($scope);$stage='WRITER_CONFIG';$db=null;
        try {
            if ($scope==='general' && getenv('SIF_ENV')==='development') $s=TransitionalDedicatedWebWriter::studentAdminDevSettings();
            else $s=self::modalSettings($scope);
            $stage='WRITER_CONNECTION';
            $db=IntranetMysqliConnection::open($s['host'],$s['user'],$s['password'],$s['name'],$s['port'],'utf8mb4');
            $stage='WRITER_SESSION';$sql=self::SESSION;
            try {$row=self::session($db,$sql,$s['user'],$s['name']);}
            catch(Throwable $e){if ((int)$e->getCode()!==1193)throw $e;$sql=str_replace('transaction_read_only','tx_read_only',$sql);$row=self::session($db,$sql,$s['user'],$s['name']);}
            // STRICT_ALL_TABLES is required for legacy nontransactional rows.
            if (!in_array('STRICT_ALL_TABLES',explode(',',(string)$row[3]),true)) {
                if ($db->query("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')")!==true) self::deny($stage);
                $row=self::session($db,$sql,$s['user'],$s['name']);
                if (!in_array('STRICT_ALL_TABLES',explode(',',(string)$row[3]),true)) self::deny($stage);
            }
            $stage='WRITER_SERVER';self::sameServer($db,$s,$source);return $db;
        } catch(Throwable $e){
            // Cleanup must never hide the cause that denied the writer.
            if ($db instanceof mysqli) {try {$db->close();} catch(Throwable) {}}
            if($e instanceof IntranetConsultaInfoEditUnavailable)throw $e;
            self::deny($stage,$e);
        }
    }

    /** Preserve driver code even with mysqli reporting disabled. No SQL or values in logs. */
    private static function driverFailure(string $stage,mysqli|mysqli_stmt $driver): never
    {
        self::deny($stage,new RuntimeException('WEB driver failure',(int)$driver->errno));
    }

    /** Native EXPLAIN with the real statement's parameters, never DML. */
    private static function explain(mysqli $db,string $sql,string $types,array $params): void
    {
        $stage='WRITER_EXPLAIN_PREPARE';
        try {
            $stmt=$db->prepare('EXPLAIN '.$sql);
            if (!$stmt instanceof mysqli_stmt) self::driverFailure($stage,$db);
            try {
                $stage='WRITER_EXPLAIN_BIND';
                if (!$stmt->bind_param($types,...$params)) self::driverFailure($stage,$stmt);
                $stage='WRITER_EXPLAIN_EXECUTE';
                if (!$stmt->execute()) self::driverFailure($stage,$stmt);
                $stage='WRITER_EXPLAIN_RESULT';
                if (!$stmt->store_result()||$stmt->num_rows<1) self::driverFailure($stage,$stmt);
            } finally {$stmt->close();}
        } catch(Throwable $e){if($e instanceof IntranetConsultaInfoEditUnavailable)throw $e;self::deny($stage,$e);}
    }

    /** Pure non-mutating readiness plan. EXPLAIN the exact CAS shape with
     * verified current bytes, not NULL fabricated for every NOT NULL field.
     * Only the fixed administrative columns may enter this probe. */
    public static function probePlan(string $scope,int $id,string $dni,array $fields): ?array
    {
        $columns=self::columns($scope);$sets=[];$cas=[];$values=[];$seen=[];
        foreach($fields as $field){
            $key=$field['key']??null;
            if (($field['editable']??false)!==true || !is_string($key)||!isset($columns[$key])) continue;
            if (isset($seen[$key])||!array_key_exists('value',$field)
                ||($field['value']!==null&&!is_string($field['value']))) self::deny('WRITER_SCOPE');
            $seen[$key]=true;
            $column='i.`'.$columns[$key].'`';
            $sets[]=$column.' = ?';
            $cas[]='(BINARY CONVERT('.$column.' USING utf8mb4) <=> BINARY ?)';
            $values[]=$field['value'];
        }
        if ($sets===[]) return null;
        $sql='UPDATE inscripcions i'.($scope==='general'?' LEFT JOIN inscripcions newer ON newer.DNI = i.DNI AND (newer.DATA_INSC > i.DATA_INSC OR (newer.DATA_INSC = i.DATA_INSC AND newer.ID > i.ID))':'')
            .' SET '.implode(', ',$sets).' WHERE i.ID = ? AND BINARY i.DNI = BINARY ?'.($scope==='general'?' AND newer.ID IS NULL':'')
            .' AND '.implode(' AND ',$cas);
        $types=str_repeat('s',count($sets)).'is'.str_repeat('s',count($sets));
        $plan=['sql'=>$sql,'types'=>$types,'params'=>array_merge($values,[$id,$dni],$values)];
        self::assertPlan($scope,$id,$dni,$plan);
        return $plan;
    }

    /** Check all writable columns offered by the authenticated snapshot. No
     * test mutation, no intent, and no credentials supplied by the caller. */
    public static function probe(string $scope,int $id,string $dni,array $fields,?mysqli $source=null,bool $validateBoundStorage=false): void
    {
        $stage='WRITER_PLAN';$db=null;
        try {
            $plan=self::probePlan($scope,$id,$dni,$fields);
            if ($plan===null) return;
            $stage='WRITER_CONNECTION';$db=self::open($scope,$source);
            if ($validateBoundStorage) {$stage='WRITER_STORAGE';self::validateStorage($db,$scope,$id,$dni,$plan);}
            $stage='WRITER_EXPLAIN_PREPARE';self::explain($db,$plan['sql'],$plan['types'],$plan['params']);
        } catch(Throwable $e) {
            if ($e instanceof IntranetConsultaInfoEditUnavailable) throw $e;
            self::deny($stage,$e);
        } finally {
            if ($db instanceof mysqli) {try {$db->close();} catch(Throwable) {}}
        }
    }

    public static function applyPersonal(string $scope,int $id,string $dni,array $changes,IntranetStudentAuditJournal $journal,
        string $request,string $actor,string $fields,?string $nonce,?string $cipher,?string $digest): int
    {
        if (!in_array($scope,['general','payment'],true)) self::deny('WRITER_SCOPE');
        $plan=IntranetStudentPersonalEditor::plan($scope,$id,$dni,$changes);
        return self::apply($scope,$id,$dni,$plan,$journal,$request,$actor,$scope==='general'?'GENERAL_V1':'PAYMENT_NOTE_V1',$fields,$nonce,$cipher,$digest);
    }

    public static function applyModal(int $id,string $dni,array $changes,array $row,?array $postal,bool $human,bool $mail,
        IntranetStudentAuditJournal $journal,string $request,string $actor,string $fields,string $nonce,string $cipher,mysqli $source): int
    {
        $plan=IntranetConsultaInformacioEdit::plan($id,$dni,$changes,$row,$postal,$human,$mail);
        return self::apply('enrollment',$id,$dni,$plan,$journal,$request,$actor,'MODAL_V1',$fields,$nonce,$cipher,null,$source);
    }

    /** Map the exact bound SET values, not the raw user submission or journal.
     * Always verify the bounded CAS before examining a plan. */
    public static function storageValues(string $scope,int $id,string $dni,array $plan): array
    {
        self::assertPlan($scope,$id,$dni,$plan);
        preg_match('/ SET (.+?) WHERE /D',$plan['sql'],$match);
        $values=[];
        foreach (explode(', ',$match[1]) as $index=>$set) {
            preg_match('/^i\.(?:`([^`]+)`|([A-Z_]+))\s*=\s*\?$/D',$set,$column);
            $name=$column[1]!==''?$column[1]:$column[2];
            $value=$plan['params'][$index];
            if ($value!==null && !is_string($value)) self::deny('WRITER_SCOPE');
            $values[$name]=$value;
        }
        return $values;
    }

    /** Pure validation of a real column's storage contract. No truncation,
     * numeric coercion, generated column, or unknown storage type. */
    public static function assertStorageValue(string $scope,string $column,?string $value,array $schema): void
    {
        $key=array_search($column,self::columns($scope),true);
        if ($key===false) self::deny('WRITER_SCOPE');
        $label=IntranetStudentPersonalEditor::fields($scope)[$key][1]??match($key){
            'observacions_humanes'=>'Observacions humanes','pais_domicili'=>'País del domicili',default=>'Camp administratiu',
        };
        if (!array_is_list($schema) || count($schema)!==7) self::deny('WRITER_STORAGE');
        [$type,$charset,$characters,$bytes,$nullable,$extra,$columnType]=$schema;
        if (!is_string($extra) || preg_match('/(?:VIRTUAL|STORED|PERSISTENT) GENERATED/i',$extra)===1
            || !in_array($nullable,['YES','NO'],true)) self::deny('WRITER_STORAGE');
        if ($value===null && $nullable!=='YES')
            throw new RuntimeException($label.': el camp no es pot deixar buit.',422);
        if (in_array($type,['char','varchar','tinytext','text','mediumtext','longtext'],true)
            && is_string($charset) && (int)$characters>0 && (int)$bytes>0) {
            if ($value!==null) IntranetConsultaInformacioEdit::checkTextStorage($value,$charset,(int)$characters,(int)$bytes,$label);
            return;
        }
        // The original telephone may be stored as a signed SQL integer.
        // Its planner is already stricter than int/bigint; honour narrower columns too.
        $limits=['tinyint'=>[127,255],'smallint'=>[32767,65535],'mediumint'=>[8388607,16777215],
            'int'=>[2147483647,2147483647],'bigint'=>[2147483647,2147483647]];
        if ($column==='TELEFON' && $charset===null && isset($limits[$type]) && is_string($columnType)) {
            if ($value!==null && (!preg_match('/^[1-9][0-9]{0,9}$/D',$value)
                || (int)$value>$limits[$type][stripos($columnType,'unsigned')!==false?1:0]))
                throw new RuntimeException($label.': valor fora del rang del camp.',422);
            return;
        }
        // DATE would silently drop the time, TIMESTAMP has a different range.
        if ($column==='data_reclamacio' && $type==='datetime' && $charset===null) return;
        self::deny('WRITER_STORAGE');
    }

    private static function validateStorage(mysqli $db,string $scope,int $id,string $dni,array $plan): void
    {
        $values=self::storageValues($scope,$id,$dni,$plan);
        $schema=[];
        try {
            // Metadata only. Check on the same writer connection that will execute.
            $result=$db->query("SELECT COLUMN_NAME,DATA_TYPE,CHARACTER_SET_NAME,CHARACTER_MAXIMUM_LENGTH,
                CHARACTER_OCTET_LENGTH,IS_NULLABLE,EXTRA,COLUMN_TYPE FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'");
            if (!$result instanceof mysqli_result) self::driverFailure('WRITER_STORAGE',$db);
            try {
                while ($row=$result->fetch_row()) {
                    $name=strtolower((string)array_shift($row));
                    if (isset($schema[$name])) self::deny('WRITER_STORAGE');
                    $schema[$name]=$row;
                }
            } finally {$result->free();}
            foreach ($values as $column=>$value) {
                if (!isset($schema[strtolower($column)])) self::deny('WRITER_STORAGE');
                self::assertStorageValue($scope,$column,$value,$schema[strtolower($column)]);
            }
        } catch(Throwable $error) {
            throw IntranetConsultaInfoEditUnavailable::wrap('WRITER_STORAGE',$error);
        }
    }

    private static function apply(string $scope,int $id,string $dni,array $plan,IntranetStudentAuditJournal $journal,
        string $request,string $actor,string $kind,string $fields,?string $nonce,?string $cipher,?string $digest,?mysqli $source=null): int
    {
        self::assertPlan($scope,$id,$dni,$plan);$db=self::open($scope,$source);
        try {
            self::validateStorage($db,$scope,$id,$dni,$plan);
            self::explain($db,$plan['sql'],$plan['types'],$plan['params']);
            try { $stmt=$db->prepare($plan['sql']); }
            catch(Throwable $e) { self::deny('WRITER_DML_PREPARE',$e); }
            if (!$stmt instanceof mysqli_stmt) self::driverFailure('WRITER_DML_PREPARE',$db);
            try {
                $params=$plan['params'];
                try { $bound=$stmt->bind_param($plan['types'],...$params); }
                catch(Throwable $e) { self::deny('WRITER_DML_BIND',$e); }
                if (!$bound) self::driverFailure('WRITER_DML_BIND',$stmt);
                // Caller holds the enrollment lock on this separate INTRA
                // connection. No successful DML without a durable UNKNOWN.
                $journal->insert($kind,$request,$actor,$id,$scope,$fields,$nonce,$cipher,$digest);
                try { $executed=$stmt->execute(); }
                catch(Throwable $e) { self::deny('WRITER_DML_UNKNOWN',$e); }
                if (!$executed) self::driverFailure('WRITER_DML_UNKNOWN',$stmt);
                $affected=$stmt->affected_rows;
                if (!in_array($affected,[0,1],true)) self::deny('WRITER_DML_UNKNOWN');
                return $affected;
            } finally {$stmt->close();}
        } finally {$db->close();}
    }
}
