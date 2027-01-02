<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetStudentIdentityEditor.php';

/** #2023: academic-only append journal. The historical WEB row is never modified. */
final class IntranetAcademicIdentityProjection
{
    public const TABLE = 'academic_identity_projection_history';
    public const LOCK = 'prisma:academic-identity-projection';
    public const ANCHOR = "SHA2(CAST(JSON_ARRAY(CAST(i.ID AS CHAR),HEX(i.DNI),HEX(i.CORREU),
        HEX(i.TIPUS_DOCUMENT),HEX(i.PAIS_EMISSOR_DOCUMENT),CAST(i.DATA_INSC AS CHAR),
        CAST(i.IDPAG AS CHAR)) AS CHAR),256)";
    private const COLUMN_SQL = "SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
        AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')";
    private const CURRENT = 'NOT EXISTS (SELECT 1 FROM academic_identity_projection_history n
        WHERE n.ENROLLMENT_ID=p.ENROLLMENT_ID AND n.REVISION>p.REVISION)';
    private const INSERT_SQL = 'INSERT INTO '.self::TABLE.' (ENROLLMENT_ID,REVISION,ANCHOR_SHA256,HISTORICAL_DNI,HISTORICAL_EMAIL,HISTORICAL_IDPAG,
        ACADEMIC_DNI,ACADEMIC_EMAIL,DOCUMENT_TYPE,ISSUER_COUNTRY,SCOPE_NAME,ACTOR_ID,CHANGE_REASON)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)';

    public static function readable(): bool
    {
        return getenv('SIF_ENV')==='development' && getenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED')==='1';
    }

    public static function writable(): bool
    {
        return self::readable() && getenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_WRITE_ENABLED')==='1';
    }

    private static function conflict(): never
    {
        throw new RuntimeException('Les referències històriques han canviat o són ambigües. Cal revisar la matrícula.',409);
    }

    /** The original bootstrap predates UC087 classification columns.
     * Missing columns are genuinely unknown, not a guessed type or country.
     * Only these two fixed identifier names may be interpolated. */
    public static function sourceColumns(array $columns): array
    {
        $type=in_array('TIPUS_DOCUMENT',$columns,true)?'i.TIPUS_DOCUMENT':'NULL';
        $country=in_array('PAIS_EMISSOR_DOCUMENT',$columns,true)?'i.PAIS_EMISSOR_DOCUMENT':'NULL';
        $anchor=str_replace(['i.TIPUS_DOCUMENT','i.PAIS_EMISSOR_DOCUMENT'],[$type,$country],self::ANCHOR);
        return ['select'=>'i.ID,i.DNI,i.CORREU,'.$type.' AS TIPUS_DOCUMENT,'.$country.' AS PAIS_EMISSOR_DOCUMENT,i.IDPAG,'.$anchor.' AS ANCHOR_SHA256',
            'anchor'=>$anchor];
    }

    private static function mysqliSource(mysqli $db): array
    {
        return self::sourceColumns(array_column(self::rows($db,self::COLUMN_SQL,'',[]),'COLUMN_NAME'));
    }

    public static function sourceAnchorSql(mysqli $db): string
    {
        return self::mysqliSource($db)['anchor'];
    }

    private static function current(array $source, ?array $history): array
    {
        if ($history!==null) {
            if ($source['DNI']!==$history['HISTORICAL_DNI']
                || $source['IDPAG']!==$history['HISTORICAL_IDPAG']
                || $source['CORREU']!==$history['HISTORICAL_EMAIL']
                || !is_string($source['ANCHOR_SHA256'])
                || !hash_equals($source['ANCHOR_SHA256'],$history['ANCHOR_SHA256'])) self::conflict();
            return ['dni'=>$history['ACADEMIC_DNI'],'correu'=>$history['ACADEMIC_EMAIL'],
                'document_type'=>$history['DOCUMENT_TYPE'],'issuer_country'=>$history['ISSUER_COUNTRY']];
        }
        return ['dni'=>$source['DNI'],'correu'=>$source['CORREU'],
            'document_type'=>$source['TIPUS_DOCUMENT'],'issuer_country'=>$source['PAIS_EMISSOR_DOCUMENT']];
    }

    public static function validate(array $current,array $expected,array $proposed): array
    {
        $keys=['dni','correu','document_type','issuer_country'];
        foreach ([$expected,$proposed] as $input) {
            if (count($input)!==4 || array_diff($keys,array_keys($input)) || !is_string($input['dni']))
                throw new RuntimeException('Camps acadèmics invàlids',422);
            foreach (array_slice($keys,1) as $key) {
                if ($input[$key]!==null && !is_string($input[$key])) throw new RuntimeException('Camp acadèmic invàlid',422);
            }
        }
        foreach ($keys as $key) if ($current[$key]!==$expected[$key]) self::conflict();
        $change=$current;
        if ($proposed['dni']!==$current['dni'] || $proposed['document_type']!==$current['document_type']
            || $proposed['issuer_country']!==$current['issuer_country']) {
            $change['document_type']=strtoupper(trim((string)$proposed['document_type']));
            $change['issuer_country']=strtoupper(trim((string)$proposed['issuer_country']));
            $change['dni']=IntranetStudentIdentityEditor::document($proposed['dni'],$change['document_type'],$change['issuer_country'],30);
        }
        if ($proposed['correu']!==$current['correu']) {
            $change['correu']=IntranetStudentIdentityEditor::email((string)$proposed['correu'],254);
        }
        if ($change===$current) throw new RuntimeException('No hi ha canvis per revisar',422);
        return $change;
    }

    private static function read(callable $work): mixed
    {
        require_once __DIR__.'/ConnexioWeb.php';
        $legacy=new ConnexioWeb();
        $legacy->connectarBD();
        try {
            $db=$legacy->connexio;
            if (!$db instanceof mysqli || !$db->set_charset('utf8mb4')) throw new RuntimeException('Lectura acadèmica no disponible',503);
            $result=$db->query('SELECT DATABASE() AS db');
            if (!$result instanceof mysqli_result) throw new RuntimeException('Lectura acadèmica no disponible',503);
            try { $schema=$result->fetch_assoc(); } finally { $result->free(); }
            if (($schema['db']??null)!=='web_dev') throw new RuntimeException('Esquema acadèmic no disponible',503);
            return $work($db);
        } finally { if ($legacy->connexio instanceof mysqli) $legacy->desconectarBD(); }
    }

    private static function rows(mysqli $db,string $sql,string $types,array $args): array
    {
        return IntranetStudentIdentityEditor::rows($db,$sql,$types,$args);
    }

    /** Single-statement read of source and latest correction; no independent identity lookup. */
    private static function projectedSql(mysqli $db): string
    {
        return 'SELECT '.self::mysqliSource($db)['select'].', p.REVISION,p.HISTORICAL_DNI,p.HISTORICAL_EMAIL,p.HISTORICAL_IDPAG,
            p.ANCHOR_SHA256 AS JOURNAL_ANCHOR,p.ACADEMIC_DNI,p.ACADEMIC_EMAIL,p.DOCUMENT_TYPE,p.ISSUER_COUNTRY
            FROM inscripcions i LEFT JOIN '.self::TABLE.' p ON p.ENROLLMENT_ID=i.ID AND '.self::CURRENT;
    }

    private static function effective(array $row): array
    {
        $history=$row['REVISION']===null?null:array_replace($row,['ANCHOR_SHA256'=>$row['JOURNAL_ANCHOR']]);
        return ['revision'=>(int)($row['REVISION']??0),'historical_dni'=>$row['DNI'],
            'historical_email'=>$row['CORREU'],'anchor'=>$row['ANCHOR_SHA256'],'id'=>(string)$row['ID'],'current'=>self::current($row,$history)];
    }

    public static function enrollment(int $id,string $dni): array
    {
        return self::read(static function(mysqli $db) use($id,$dni):array {
            $rows=self::rows($db,self::projectedSql($db).' WHERE i.ID=? AND BINARY i.DNI=BINARY ?','is',[$id,$dni]);
            if (count($rows)!==1) self::conflict();
            return self::effective($rows[0]);
        });
    }

    public static function snapshot(string $scope,int $id,string $dni): array
    {
        if (!self::writable()) throw new RuntimeException('Correcció acadèmica no disponible',503);
        if (!in_array($scope,['general','enrollment'],true)) throw new RuntimeException('Àmbit invàlid',422);
        $row=self::enrollment($id,$dni);
        if ($scope==='general') self::read(static function(mysqli $db) use($dni,$id):void {
            $latest=self::rows($db,'SELECT ID FROM inscripcions WHERE DNI=? AND BINARY DNI=BINARY ? ORDER BY DATA_INSC DESC,ID DESC LIMIT 1','ss',[$dni,$dni]);
            if (($latest[0]['ID']??null)!==(string)$id) self::conflict();
        });
        $linkedAvailable=false;
        try {
            require_once __DIR__.'/IntranetLinkedAcademicIdentityWriter.php';
            $linkedAvailable=IntranetLinkedAcademicIdentityWriter::available();
        } catch (Throwable $error) {
            error_log('INTRA_ACADEMIC_LINKED_OWNER_UNAVAILABLE class='.get_class($error));
        }
        return $row+['ok'=>true,'scope'=>$scope,'mode'=>'ACADEMIC_PROJECTION','can_save'=>false,
            'limits'=>['dni'=>30,'correu'=>254],'document_editable'=>true,'linked_available'=>$linkedAvailable];
    }

    public static function searchAliases(string $field,string $value): array
    {
        $result=self::searchAliasEvidence($field,$value);
        if ($result['partial']) self::conflict();
        return $result['ids'];
    }

    /** Keep verified alias matches when a different historical anchor is stale. */
    public static function searchAliasEvidence(string $field,string $value):array
    {
        if (!self::readable() || !in_array($field,['dni','email'],true)) return ['ids'=>[],'partial'=>false];
        return self::read(static function(mysqli $db) use($field,$value):array {
            $predicate=$field==='dni'?'p.ACADEMIC_DNI LIKE ?':'LOWER(p.ACADEMIC_EMAIL) LIKE LOWER(?)';
            $rows=self::rows($db,self::projectedSql($db)." WHERE $predicate LIMIT 2001",'s',['%'.$value.'%']);
            if (count($rows)>2000) throw new RuntimeException('Acota la cerca de correccions acadèmiques',413);
            return self::aliasEvidence($rows);
        });
    }

    private static function aliasEvidence(array $rows):array
    {
        $ids=[];$partial=false;
        foreach ($rows as $row) {
            try { $ids[]=self::effective($row)['historical_dni']; }
            catch (RuntimeException $error) {
                if ($error->getCode()!==409) throw $error;
                $partial=true;
            }
        }
        return ['ids'=>array_values(array_unique($ids)),'partial'=>$partial];
    }

    private static function query(PDO $db,string $sql,array $args=[]): PDOStatement
    {
        $stmt=$db->prepare($sql); $stmt->execute($args); return $stmt;
    }

    private static function writer(bool $linked=false): PDO
    {
        if (!self::writable()) throw new RuntimeException('Correcció acadèmica no disponible',503);
        $prefix=$linked?'INTRA_ACADEMIC_LINKED_DEV_':'INTRA_ACADEMIC_PROJECTION_DEV_';
        $dsn=getenv($prefix.'DSN');
        $user=getenv($prefix.'USER');
        $password=getenv($prefix.'PASSWORD');
        if (!is_string($dsn)||!str_starts_with($dsn,'mysql:')||!is_string($user)||$user===''||!is_string($password)||$password==='')
            throw new RuntimeException('Connexió acadèmica dedicada no disponible',503);
        if ($linked) {
            foreach (['INTRA_ACADEMIC_PROJECTION_DEV_USER','INTRA_ACADEMIC_IDENTITY_DEV_USER','INTRA_LEGACY_WEB_DB_USER',
                'SIF_DB_USER','WEB_DB_USER'] as $name) {
                if ($user===getenv($name)) throw new RuntimeException('Cal un compte vinculat dedicat.',503);
            }
        }
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_PERSISTENT=>false,PDO::ATTR_STRINGIFY_FETCHES=>true,PDO::ATTR_TIMEOUT=>3]);
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new RuntimeException('Esquema acadèmic no disponible',503);
        require_once __DIR__.'/IntranetStudentIdentityWriter.php';
        IntranetStudentIdentityWriter::assertConfiguredAuthority($db);
        $db->exec('SET NAMES utf8mb4');
        $db->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')");
        $db->exec('SET SESSION innodb_lock_wait_timeout=3');
        $db->exec('SET SESSION lock_wait_timeout=3');
        return $db;
    }

    private static function auditKey(): string
    {
        $key=getenv('INTRA_ACADEMIC_PROJECTION_AUDIT_KEY');
        if (!is_string($key)||strlen($key)<32) throw new RuntimeException('Auditoria acadèmica no disponible',503);
        return $key;
    }

    private static function engines(PDO $db): array
    {
        $engines=[];
        foreach (['inscripcions',self::TABLE] as $table) {
            $engines[$table]=self::query($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn();
        }
        if ($engines[self::TABLE]!=='InnoDB'||!in_array($engines['inscripcions'],['InnoDB','MyISAM'],true))
            throw new RuntimeException('Autoritat transaccional acadèmica no disponible',503);
        return $engines;
    }

    /** CLI-only native statement preparation; no enrollment data is read,
     * no locks are acquired and no identity or audit entry is inserted. */
    public static function preflightRead(): void
    {
        if (PHP_SAPI!=='cli'||!self::readable()) throw new RuntimeException('Lectura acadèmica no habilitada',503);
        self::read(static function(mysqli $db):void {
            $stmt=$db->prepare(self::projectedSql($db).' WHERE i.ID=? AND BINARY i.DNI=BINARY ?');
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Lectura acadèmica no disponible',503);
            $stmt->close();
        });
    }

    /** Verify the actual configured, dedicated writer and its schema without
     * executing a single DML statement or claiming write/lock qualification. */
    public static function preflightWrite(): string
    {
        if (PHP_SAPI!=='cli'||!self::writable()) throw new RuntimeException('Correcció acadèmica no habilitada',503);
        self::auditKey();
        $db=self::writer(false);
        $engines=self::engines($db);
        $sourceSql=self::sourceColumns(self::query($db,self::COLUMN_SQL)->fetchAll(PDO::FETCH_COLUMN))['select'];
        $share=$engines['inscripcions']==='InnoDB'?' FOR SHARE':'';
        foreach ([
            'SELECT '.$sourceSql.' FROM inscripcions i WHERE i.ID=?'.$share,
            'SELECT i.ID FROM inscripcions i WHERE i.DNI=? AND BINARY i.DNI=BINARY ? ORDER BY i.DATA_INSC DESC,i.ID DESC LIMIT 1'.$share,
            'SELECT i.ID FROM inscripcions i WHERE i.DNI=? AND BINARY i.DNI<>BINARY ? LIMIT 1'.$share,
            'SELECT p.* FROM '.self::TABLE.' p WHERE p.ENROLLMENT_ID=? ORDER BY p.REVISION DESC LIMIT 1'.$share,
            'SELECT p.ENROLLMENT_ID FROM '.self::TABLE.' p WHERE p.ACADEMIC_DNI=? AND BINARY p.HISTORICAL_DNI<>BINARY ? AND '.self::CURRENT.' LIMIT 1'.$share,
            self::INSERT_SQL,
            'SELECT p.* FROM '.self::TABLE.' p WHERE p.ENROLLMENT_ID=? AND p.REVISION=?'.$share,
        ] as $sql) {
            $stmt=$db->prepare($sql);
            if (!$stmt instanceof PDOStatement) throw new RuntimeException('Preparació acadèmica no disponible',503);
            $stmt->closeCursor();
        }
        return $engines['inscripcions'];
    }

    public static function ticket(array $command,int $expires,string $key): string
    {
        return $expires.'.'.hash_hmac('sha256',json_encode(['academic-projection-v1',$expires,$command],JSON_THROW_ON_ERROR),$key);
    }

    public static function matches(string $ticket,array $command,int $now,string $key): bool
    {
        if (preg_match('/^([0-9]{10})\.[a-f0-9]{64}$/D',$ticket,$match)!==1) return false;
        $expires=(int)$match[1];
        return $expires>=$now && $expires<=$now+300 && hash_equals(self::ticket($command,$expires,$key),$ticket);
    }

    public static function run(string $scope,int $id,string $dni,array $expected,array $proposed,string $reason,string $actor,?string $ticket=null,bool $linked=false): array
    {
        IntranetStudentIdentityEditor::assertReason($reason);
        if (!in_array($scope,['general','enrollment'],true)||$id<1||$actor===''||strlen($actor)>150)
            throw new RuntimeException('Àmbit acadèmic invàlid',422);
        $key=self::auditKey();
        if ($linked) require_once __DIR__.'/IntranetLinkedAcademicIdentityWriter.php';
        $db=self::writer($linked);
        if ((int)self::query($db,'SELECT GET_LOCK(?,3)',[self::LOCK])->fetchColumn()!==1) self::conflict();
        $tableLocked=false;
        $manualTransaction=false;
        $linkedLocks=[];
        try {
            $engines=self::engines($db);
            if ($linked) {
                $discovery=IntranetLinkedAcademicIdentityWriter::lockPlan($db,$id);
                foreach ($discovery['locks'] as $name) {
                    if ((int)self::query($db,'SELECT GET_LOCK(?,3)',[$name])->fetchColumn()!==1) self::conflict();
                    $linkedLocks[]=$name;
                }
            }
            $sourceSql=self::sourceColumns(self::query($db,self::COLUMN_SQL)->fetchAll(PDO::FETCH_COLUMN))['select'];
            $share=' FOR SHARE';
            if ($engines['inscripcions']==='MyISAM') {
                // In the legacy schema FOR SHARE is not a transaction fence.
                // Keep a physical READ lock on WEB, and lock the InnoDB
                // journals and PAY tables needed by the linked owner. Explicit aliases match every query.
                // No legacy UPDATE, table conversion or economic write.
                $db->exec('SET autocommit=0');
                $manualTransaction=true;
                $tables='inscripcions AS i READ, '.self::TABLE.' WRITE, '.self::TABLE.' AS p WRITE, '.self::TABLE.' AS n WRITE';
                if ($linked) $tables.=', '.IntranetLinkedAcademicIdentityWriter::physicalTables($discovery);
                $db->exec('LOCK TABLES '.$tables);
                $tableLocked=true;
                if ($linked) IntranetLinkedAcademicIdentityWriter::physicalOwner($db);
                foreach (['inscripcions','academic_identity_projection_history'] as $table) {
                    if (self::query($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn()!==$engines[$table]) self::conflict();
                }
                $share='';
            } else {
                $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $db->beginTransaction();
                foreach (['inscripcions',self::TABLE] as $table) {
                    $db->query("SELECT 1 FROM `$table` LIMIT 0");
                    if (self::query($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn()!=='InnoDB')
                        throw new RuntimeException('Autoritat transaccional acadèmica no disponible',503);
                }
            }
            $source=self::query($db,'SELECT '.$sourceSql.' FROM inscripcions i WHERE i.ID=?'.$share,[$id])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($source)||$source['DNI']!==$dni||!is_string($source['ANCHOR_SHA256'])) self::conflict();
            // The general profile edits exactly the latest enrollment, never its entire group.
            if ($scope==='general' && self::query($db,'SELECT i.ID FROM inscripcions i WHERE i.DNI=? AND BINARY i.DNI=BINARY ? ORDER BY i.DATA_INSC DESC,i.ID DESC LIMIT 1'.$share,[$dni,$dni])->fetchColumn()!==(string)$id) self::conflict();
            if (self::query($db,'SELECT i.ID FROM inscripcions i WHERE i.DNI=? AND BINARY i.DNI<>BINARY ? LIMIT 1'.$share,[$dni,$dni])->fetchColumn()!==false) self::conflict();
            $history=self::query($db,'SELECT p.* FROM '.self::TABLE.' p WHERE p.ENROLLMENT_ID=? ORDER BY p.REVISION DESC LIMIT 1'.$share,[$id])->fetch(PDO::FETCH_ASSOC)?:null;
            $current=self::current($source,$history);
            $change=self::validate($current,$expected,$proposed);
            // Never unify another legacy group or usurp an academic alias.
            if (self::query($db,'SELECT i.ID FROM inscripcions i WHERE i.DNI=? AND BINARY i.DNI<>BINARY ? LIMIT 1'.$share,[$change['dni'],$dni])->fetchColumn()!==false
                || self::query($db,'SELECT p.ENROLLMENT_ID FROM '.self::TABLE.' p WHERE p.ACADEMIC_DNI=? AND BINARY p.HISTORICAL_DNI<>BINARY ? AND '.self::CURRENT.' LIMIT 1'.$share,[$change['dni'],$dni])->fetchColumn()!==false) self::conflict();
            $revision=(int)($history['REVISION']??0);
            if ($revision>=2147483647) self::conflict();
            $command=[$scope,$id,$dni,$source['ANCHOR_SHA256'],$revision,$actor,$current,$change,$reason];
            $response=['ok'=>true,'id'=>(string)$id,'scope'=>$scope,'mode'=>'ACADEMIC_PROJECTION','historical_dni'=>$dni];
            if ($linked) {
                $plan=IntranetLinkedAcademicIdentityWriter::prepare($db,$id,$source,$change,$revision,$discovery);
                $command[]=['linked'=>true,'binding'=>$plan['binding']];
                $response+=['linked_effects'=>['pay_recipient_changes'=>$plan['pay_recipient_changes']],
                    'pay_contact'=>$plan['pay_contact']];
            }
            if ($ticket===null) {
                // Finally rolls back either lock mode; preview never inserts.
                return $response+['can_save'=>true,'ticket'=>self::ticket($command,time()+300,$key),'proposed'=>$change,'blockers'=>[]];
            }
            if (!self::matches($ticket,$command,time(),$key)) self::conflict();
            $insert=self::query($db,self::INSERT_SQL,[$id,$revision+1,$source['ANCHOR_SHA256'],$dni,$source['CORREU'],$source['IDPAG'],
                $change['dni'],$change['correu'],$change['document_type'],$change['issuer_country'],$scope,$actor,$reason]);
            if ($insert->rowCount()!==1) throw new RuntimeException('Resultat acadèmic no confirmat',503);
            $after=self::query($db,'SELECT p.* FROM '.self::TABLE.' p WHERE p.ENROLLMENT_ID=? AND p.REVISION=?'.$share,[$id,$revision+1])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($after)||self::current($source,$after)!==$change||$after['ACTOR_ID']!==$actor
                ||$after['SCOPE_NAME']!==$scope||$after['CHANGE_REASON']!==$reason)
                throw new RuntimeException('No es pot verificar l’auditoria acadèmica',503);
            if ($linked) {
                $confirmed=IntranetLinkedAcademicIdentityWriter::commit($db,$id,$source,$change,$revision+1,$actor,$plan);
                $response['linked_committed']=$confirmed;
            }
            if ($manualTransaction) {
                $db->exec('COMMIT');
                $manualTransaction=false;
            } elseif (!$db->commit()) throw new RuntimeException('Resultat acadèmic no confirmat',503);
            $result=$response+['saved'=>true,'current'=>$change,'revision'=>$revision+1];
            return $result;
        } finally {
            // Non-persistent connection is abandoned even if cleanup fails.
            // UNLOCK TABLES may implicitly commit: never issue it after a
            // failed rollback. A failed cleanup closes the dedicated session.
            if ($manualTransaction) $db->exec('ROLLBACK');
            elseif ($db->inTransaction()) $db->rollBack();
            if ($tableLocked) $db->exec('UNLOCK TABLES');
            if ($linked) IntranetLinkedAcademicIdentityWriter::physicalOwner(null);
            foreach (array_reverse($linkedLocks) as $name) {
                try { self::query($db,'SELECT RELEASE_LOCK(?)',[$name]); } catch (Throwable $ignored) {}
            }
            try { self::query($db,'SELECT RELEASE_LOCK(?)',[self::LOCK]); } catch (Throwable $ignored) {}
        }
    }

    /** Keep historical navigation identifiers and financial HTML intact. */
    public static function summary(array $data): string
    {
        if (!$data['revision']) return '';
        $e=static fn($value):string=>htmlspecialchars((string)($value??'—'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return '<section class="prisma-academic-identity-summary border rounded p-2 mb-2 w-100"><strong>Identitat acadèmica corregida · matrícula '
            .$e($data['id']).'</strong><p class="mb-1">DNI acadèmic: '.$e($data['current']['dni']).' · Correu acadèmic: '.$e($data['current']['correu'])
            .'</p><p class="small mb-0">Referència històrica preservada: '.$e($data['historical_dni']).' · '.$e($data['historical_email']).'</p></section>';
    }

    public static function summaryUnavailable(): string
    {
        return '<section class="prisma-academic-identity-summary alert alert-warning w-100" role="status">No s’ha pogut verificar la identitat acadèmica corregida. Es mostren les referències històriques. Revisa la incidència abans d’emetre certificats.</section>';
    }

    /** An ambiguous historical anchor never invalidates other verified corrections. */
    private static function summarizeRows(array $rows): string
    {
        $html=''; $conflicts=0;
        foreach ($rows as $row) {
            try { $html.=self::summary(self::effective($row)); }
            catch (RuntimeException $error) {
                if ($error->getCode()!==409) throw $error;
                $conflicts++;
            }
        }
        if ($conflicts>0) $html.=self::summaryUnavailable();
        return $html;
    }

    public static function profileSummaries(string $dni): string
    {
        return self::read(static function(mysqli $db) use($dni):string {
            $rows=self::rows($db,self::projectedSql($db).' WHERE BINARY i.DNI=BINARY ? AND p.REVISION IS NOT NULL ORDER BY i.DATA_INSC DESC,i.ID DESC','s',[$dni]);
            return self::summarizeRows($rows);
        });
    }
}
