<?php
declare(strict_types=1);
require_once __DIR__.'/SifInternalApiClient.php';
require_once __DIR__.'/IntranetDevOwnerConnection.php';
require_once __DIR__.'/Cur010WebEditionAdmission.php';
require_once __DIR__.'/Cur010CommandDiagnostics.php';

final class Cur010RootPayFailure extends DomainException
{
    public function __construct(string $reason,public readonly string $payAction,public readonly int $payHttp,
        public readonly ?string $paySource=null)
    {parent::__construct($reason,409);}
}

/** The INTRA request holds the exact existing MySQL edition and request
 * locks on its disposable WEB connection. No SIF PDO, private path or PAY
 * source is loaded. On separate MySQL servers the preflight fails closed. */
final class Cur010IntranetEconomicPort
{
    private array $lease;
    private array $names=[];
    private bool $active=false;
    private bool $admissionVerified=false;
    public function __construct(private PDO $web,private SifInternalApiClient $client,private string $actor,private array $roles,private array $scope)
    {
        $row=$web->query('SELECT DATABASE(),@@server_uuid,CONNECTION_ID()')->fetch(PDO::FETCH_NUM);
        if (!is_array($row)||$row[0]!=='web_dev'||!is_string($row[1])||$row[1]===''||!preg_match('/^[1-9][0-9]*$/D',(string)$row[2]))
            throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);
        $this->lease=['server'=>$row[1],'connection'=>(string)$row[2]];
    }
    public static function readiness(PDO $web,SifInternalApiClient $client,string $actor,array $roles):bool
    {
        $uuid=$web->query('SELECT @@server_uuid')->fetchColumn();
        if (!is_string($uuid)||$uuid==='') throw new RuntimeException('INTRA_DEV_OWNER_CONNECTION_INVALID',503);
        $r=$client->courseStatusEconomics($actor,$roles,['action'=>'readiness','server'=>$uuid]);
        if (($r['_http_status']??null)!==200||($r['ok']??null)!==true||!is_bool($r['result']['ready']??null)) {
            $code=$r['code']??null;
            throw new RuntimeException(in_array($code,['CUR010_PAY_GATE','CUR010_PAY_ACL','CUR010_PAY_CONNECTION'],true)
                ?$code:'CUR010_ECONOMIC_API_UNAVAILABLE',503);
        }
        return $r['result']['ready'];
    }
    /** Advisory only, with the same HMAC ACL. The new ready response must
     * be explicit; older/partial PAY releases still fail closed. */
    public static function cancellationReadiness(PDO $web,SifInternalApiClient $client,string $actor,array $roles):bool
    {return self::cancellationStatus($web,$client,$actor,$roles)['ready'];}
    public static function cancellationStatus(PDO $web,SifInternalApiClient $client,string $actor,array $roles):array
    {
        try {
            $uuid=$web->query('SELECT @@server_uuid')->fetchColumn();
            if (!is_string($uuid)||$uuid==='') return ['ready'=>false,'diagnostic'=>'No s’ha pogut identificar el servidor WEB DEV.'];
            return self::cancellationResponse($client->courseStatusEconomics($actor,$roles,
                ['action'=>'cancellation_readiness','server'=>$uuid]),$actor);
        } catch (Throwable $e) {
            // Differentiate the local scoped client from a transport/JSON failure;
            // do not display upstream exception messages, credentials or SQL.
            $scopeDenied=$e instanceof RuntimeException && $e->getCode()===403;
            error_log('CUR010_CANCELLATION_READINESS_FAILED cause='.($scopeDenied?'LOCAL_SCOPE':'TRANSPORT'));
            return ['ready'=>false,'diagnostic'=>$scopeDenied
                ?'El client HMAC d’INTRANET ha rebutjat la consulta abans d’enviar-la a PAY DEV. Revisa SifInternalApiClient.php.'
                :'No s’ha pogut obtenir una resposta JSON de PAY DEV. Revisa el log de l’API interna.'];
        }
    }

    private static function cancellationResponse(array $r,string $actor):array
    {
        $http=$r['_http_status']??null;
        $result=$r['result']??null;
        if ($http!==200||($r['ok']??null)!==true) {
            $reason=match($r['code']??null) {
                'CUR010_PAY_GATE'=>'Requisits del circuit PAY DEV no disponibles.',
                'CUR010_PAY_ACL'=>'PAY DEV ha rebutjat el permís o la signatura HMAC.',
                'CUR010_PAY_CONNECTION'=>'PAY DEV no ha verificat les connexions.',
                'CUR010_PAY_SCHEMA_UNAVAILABLE'=>'Falta un element real de l’esquema a PAY DEV.',
                default=>'PAY DEV ha rebutjat la consulta d’admissió.',
            };
            return ['ready'=>false,'diagnostic'=>$reason.(is_int($http)&&$http>=100&&$http<=599?' (HTTP '.$http.').':'')];
        }
        if (!is_array($result)||!is_bool($result['ready']??null)) {
            return ['ready'=>false,'diagnostic'=>is_array($result)&&array_key_exists('qualified',$result)
                ?'PAY DEV encara respon amb el contracte antic d’acreditació. Actualitza Cur010HmacEconomics.php i les dependències de la PR #2606.'
                :'La resposta de PAY DEV no conté la disponibilitat d’admissió esperada.'];
        }
        $status=['ready'=>$result['ready']];
        if ($actor==='meriem_developer') {
            $status['diagnostic']=match($result['diagnostic']??null) {
                'RUNTIME_READY'=>'Admissió tècnica PHP disponible. Acreditació operativa ajornada.',
                'SCHEMA_INVALID'=>'L’esquema WEB DEV o els índexs requerits no coincideixen (resposta d’una versió anterior de PAY).',
                'SCHEMA_ENVIRONMENT'=>'L’admissió només està disponible a DEV.',
                'SCHEMA_METADATA_UNAVAILABLE'=>'PAY DEV no pot consultar les metadades de WEB DEV.',
                'CUR010_WEB_SCHEMA_UNAVAILABLE'=>'La connexió PAY no apunta a web_dev.',
                'CUR010_WEB_MARKER_KEY_ANY'=>'La definició de ANY al marcador auxiliar no coincideix amb curs.',
                'CUR010_WEB_MARKER_KEY_MES'=>'La definició de MES al marcador auxiliar no coincideix amb curs.',
                'CUR010_WEB_MARKER_KEY_CURS'=>'La definició de CURS al marcador auxiliar no coincideix amb curs.',
                'CUR010_WEB_LEGACY_MARKER'=>'Existeix el marcador antic CUR010_ADMISSION_REQUEST a curs; cal reconciliar-lo.',
                'CUR010_WEB_MARKER_SCHEMA'=>'REQUEST_ID del marcador auxiliar no és CHAR(32) ASCII binari NOT NULL.',
                'CUR010_WEB_MARKER_PK'=>'El marcador auxiliar no té la clau primària ANY/MES/CURS.',
                'CUR010_WEB_COURSE_ID_KEY'=>'curs no té una clau única ID_CURS ni ANY/MES/CURS.',
                'CUR010_WEB_ENROLLMENT_ID_KEY'=>'inscripcions no té una clau única ID.',
                'CUR010_WEB_TABLE_MISSING_CURS'=>'Falta la taula curs o no és visible per PAY.',
                'CUR010_WEB_TABLE_MISSING_CURSOS'=>'Falta la taula cursos o no és visible per PAY.',
                'CUR010_WEB_TABLE_MISSING_AULA'=>'Falta la taula aula o no és visible per PAY.',
                'CUR010_WEB_TABLE_MISSING_INSCRIPCIONS'=>'Falta la taula inscripcions o no és visible per PAY.',
                'CUR010_WEB_TABLE_MISSING_INTRA_CUR010_EDITION_ADMISSION'=>'Falta la taula intra_cur010_edition_admission o no és visible per PAY.',
                'CUR010_WEB_ENGINE_CURS'=>'La taula curs no és InnoDB.',
                'CUR010_WEB_ENGINE_CURSOS'=>'La taula cursos no és InnoDB.',
                'CUR010_WEB_ENGINE_AULA'=>'La taula aula no és InnoDB.',
                'CUR010_WEB_ENGINE_INSCRIPCIONS'=>'La taula inscripcions no és InnoDB.',
                'CUR010_WEB_ENGINE_INTRA_CUR010_EDITION_ADMISSION'=>'La taula intra_cur010_edition_admission no és InnoDB.',
                'SERVER_MISMATCH'=>'WEB i PAY no comparteixen el mateix servidor MySQL.',
                default=>'PAY DEV no ha retornat un diagnòstic detallat.',
            };
        }
        return $status;
    }
    private function scalar(string $sql,array $args=[]):mixed
    {$q=$this->web->prepare($sql);if (!$q||!$q->execute($args)) throw new RuntimeException('CUR010_WEB_LEASE_UNAVAILABLE',503);return $q->fetchColumn();}
    public static function editionLock(string $e):string
    {
        if (!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$e)) throw new DomainException('CUR010_EDITION',422);
        return 'cur010:'.substr(hash('sha256','edition:'.$e),0,56);
    }
    public function held():bool
    {
        if (!$this->active||!CourseStatusExecutionBridge::configured()) return false;
        try {
            if ((string)$this->scalar('SELECT CONNECTION_ID()')!==$this->lease['connection']
                ||$this->scalar('SELECT @@server_uuid')!==$this->lease['server']) return false;
            foreach ($this->names as $n)
                if ((string)$this->scalar('SELECT IS_USED_LOCK(?)',[$n])!==$this->lease['connection']) return false;
            return true;
        } catch (Throwable) {return false;}
    }
    public function call(string $action,array $args=[]):array
    {
        if (!$this->held()) throw new DomainException('CUR010_LEASE_LOST',409);
        $roles=$this->roles;
        if (str_starts_with($action,'specialist_')||in_array($action,['child_ready','ordinary_fac044_scope','ordinary_fac044'],true)
            ||($action==='open'&&($args['candidate']['manifest']['children']??[])!==[])) {
            require_once __DIR__.'/PendingRefundInbox.php';
            if (!PendingRefundInbox::writable($this->actor,$roles))
                throw new DomainException(getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')!=='1'
                    ?'CUR010_OWNER_INTRA_FAC044_DISABLED':'CUR010_OWNER_INTRA_FAC044_ACL',409);
            $roles=array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE'])));
        }
        $r=$this->client->courseStatusEconomics($this->actor,$roles,
            ['action'=>$action,'scope'=>$this->scope,'lease'=>$this->lease,'args'=>$args]);
        if (!$this->held()) throw new DomainException('CUR010_LEASE_LOST',409);
        if (($r['_http_status']??null)!==200||($r['ok']??null)!==true||!is_array($r['result']??null)) {
            $code=$r['code']??null;
            $safe=in_array($code,['CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE','CUR010_CHILD_OWNER_UNAVAILABLE','CUR010_OWNER_PAY_FAC044_ACL',
                'CUR010_OWNER_PAY_FAC044_DISABLED','CUR010_OWNER_PAY_SPECIALIST_SCHEMA','CUR010_OWNER_WEB_CHILD_SCHEMA','CUR010_LEASE_LOST',
                'CUR010_ADMISSION_LOST','CUR010_ADMISSION_BUSY','CUR010_EDITION_IDENTITY_UNVERIFIED','CUR010_ROOT_IDENTITY_UNVERIFIED','CUR010_ROOT_PREVIOUS_STATE_MISMATCH','CUR010_ORIGINAL_ROOT_MISSING','CUR010_ECONOMIC_SCOPE','CUR010_ROSTER_CHANGED','CUR010_SPECIALIST_LEASE_LOST','CUR010_NATIVE_SOURCE_REVIEW','CUR010_NATIVE_APPROVAL_REVIEW','CUR010_NATIVE_ACADEMIC_REVIEW','CUR010_NATIVE_SCOPE_REVIEW','CUR010_NATIVE_ACK_REVIEW','CUR010_NATIVE_PAYMENT_REVIEW','CUR010_NATIVE_STEP_REVIEW','CUR010_NATIVE_JOURNAL_UNAVAILABLE','CUR010_CHILD_BINDING_UNVERIFIED','CUR010_PAY_GATE','CUR010_PAY_ACL','CUR010_PAY_CONNECTION','CUR010_PAY_SCHEMA_UNAVAILABLE','CUR010_FAC044_EVIDENCE_REVIEW','CUR010_FAC044_READ_UNAVAILABLE','CUR010_ORIGINAL_RECOVERY_REQUIRED','CUR010_RECOVERY_DEVELOPER_ONLY'],true)
                ?$code:'CUR010_ECONOMIC_API_UNAVAILABLE';
            $status=$r['_http_status']??null;
            error_log('CUR010_PAY_REPLY action='.$action.' request='.$this->scope['request_id'].' http='.(int)$status.' reason='.$safe);
            if ($status===409) {
                $source=$r['source']??null;
                $source=$this->actor==='meriem_developer'&&is_string($source)
                    &&preg_match('/^[A-Za-z0-9_.-]{1,100}:[0-9]+$/D',$source)?$source:null;
                throw new Cur010RootPayFailure($safe,$action,409,$source);
            }
            throw new RuntimeException($safe,in_array($status,[401,403],true)?403:503);
        }
        return $r['result'];
    }
    private function acquire(string $name):void
    {
        if ($this->scalar('SELECT IS_USED_LOCK(?)',[$name])!==null) throw new DomainException('CUR010_EDITION_BUSY',409);
        $this->names[]=$name;
        if ((string)$this->scalar('SELECT GET_LOCK(?,0)',[$name])!=='1') throw new DomainException('CUR010_EDITION_BUSY',409);
    }
    public function run(Closure $run):array
    {
        if ($this->active||$this->web->inTransaction()||!self::readiness($this->web,$this->client,$this->actor,$this->roles))
            throw new RuntimeException('CUR010_SHARED_MYSQL_UNVERIFIED',503);
        try {
            $this->acquire(self::editionLock($this->scope['edition_id']));
            $this->acquire('cur010:'.substr(hash('sha256','request:'.$this->scope['request_id']),0,56));
            $this->active=true;
            if (!$this->held()) throw new DomainException('CUR010_LEASE_LOST',409);
            return $run();
        } finally {
            $this->active=false;
            $this->admissionVerified=false;
            if ($this->web->inTransaction()) $this->web->rollBack();
            foreach (array_reverse($this->names) as $n) {
                try {
                    if ((string)$this->scalar('SELECT CONNECTION_ID()')===$this->lease['connection']
                        &&(string)$this->scalar('SELECT IS_USED_LOCK(?)',[$n])===$this->lease['connection'])
                        $this->scalar('SELECT RELEASE_LOCK(?)',[$n]);
                } catch (Throwable) {error_log('CUR010 local lease cleanup uncertain');}
            }
            $this->names=[];
        }
    }
    /** Hold all sibling edition and WEB member locks until the actual
     * academic operation and its economic ACK finish. PAY rechecks them. */
    public function withCommercial(array $scope,Closure $run):void
    {
        if (!$this->held()||$this->web->inTransaction()||!is_array($scope['editions']??null)||!is_array($scope['members']??null))
            throw new DomainException('CUR010_COMMERCIAL_LEASE',409);
        $base=count($this->names);
        try {
            foreach ($scope['editions'] as $e) if ($e!==$this->scope['edition_id']) $this->acquire(self::editionLock($e));
            Cur010WebEditionAdmission::assertCommercialMarkers($this->web,$scope['editions'],$this->scope['edition_id'],$this->scope['request_id']);
            $ids=array_keys($scope['members']);sort($ids,SORT_NUMERIC);
            foreach ($ids as $id) {
                if (!is_int($id)||$id<1) throw new DomainException('CUR010_COMMERCIAL_LEASE',409);
                $this->acquire('intra-cancel-2008:'.$id);
            }
            if (!$this->held()) throw new DomainException('CUR010_COMMERCIAL_LEASE',409);
            $run();
            Cur010WebEditionAdmission::assertCommercialMarkers($this->web,$scope['editions'],$this->scope['edition_id'],$this->scope['request_id']);
        } finally {
            if ($this->web->inTransaction()) $this->web->rollBack();
            foreach (array_reverse(array_slice($this->names,$base)) as $n)
                if ((string)$this->scalar('SELECT IS_USED_LOCK(?)',[$n])===$this->lease['connection'])
                    $this->scalar('SELECT RELEASE_LOCK(?)',[$n]);
            $this->names=array_slice($this->names,0,$base);
        }
    }

    /** Read-only preflight on the same connection. Never create or bypass the fence. */
    public function assertAdmissionTable():void
    {
        if (!$this->held()) throw new DomainException('CUR010_LEASE_LOST',409);
        try {
            $q=$this->web->query('SELECT REQUEST_ID FROM intra_cur010_edition_admission WHERE 1=0');
            if (!$q) throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503);
            $q->closeCursor();
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1]??0)===1146)
                throw new RuntimeException('CUR010_ADMISSION_TABLE_REQUIRED',503,$e);
            if ((int)($e->errorInfo[1]??0)===1054)
                throw new RuntimeException('CUR010_WEB_SCHEMA_UNAVAILABLE',503,$e);
            throw $e;
        }
    }
    private function marker(bool $lock=false):?string
    {
        return Cur010WebEditionAdmission::marker($this->web,$this->scope['edition_id'],$lock?'UPDATE':null);
    }
    private function change(bool $claim):void
    {
        if (!$this->held()||$this->web->inTransaction()||!$this->web->beginTransaction()) throw new DomainException('CUR010_ADMISSION',409);
        try {
            $old=$this->marker(true);$request=$this->scope['request_id'];$wanted=$claim?$request:null;
            if ($old!==null&&$old!==$request) throw new DomainException('CUR010_ADMISSION_BUSY',409);
            if ($old!==$wanted) {
                $args=explode(':',$this->scope['edition_id'],3);
                $q=$this->web->prepare($claim
                    ?'INSERT INTO intra_cur010_edition_admission (`ANY`,MES,CURS,REQUEST_ID) VALUES (?,?,?,?)'
                    :'DELETE FROM intra_cur010_edition_admission WHERE `ANY`=? AND MES=? AND CURS=? AND REQUEST_ID=?');
                $q->execute([...$args,$request]);
                if ($q->rowCount()!==1||$this->marker(true)!==$wanted) throw new DomainException('CUR010_ADMISSION',409);
            }
            if (!$this->held()||!$this->web->commit()) throw new DomainException('CUR010_ADMISSION',409);
        } catch (Throwable $e) {if ($this->web->inTransaction()) $this->web->rollBack();throw $e;}
    }
    /** PENDENT/ACTIU do not create a cancellation admission. The same
     * canonical edition/request lease and SIF ingress proof are mandatory.
     * On a pre-CUR010 WEB schema there cannot be a persisted admission marker;
     * allow only the ordinary ACTIU/PENDENT pair, never reopen/cancel on that
     * schema. If the auxiliary table exists, no marker row may exist.
     * An inaccessible/invalid table or any other SQL error is not absence. */
    public function ordinaryAvailable(string $from,string $to):bool
    {
        if (!$this->held()||!in_array($to,['ACTIU','PENDENT'],true)) return false;
        if ($this->call('ingress')!==['available'=>true]||!$this->held()) return false;
        return self::ordinaryAdmissionClear($this->web,$this->scope['edition_id'],$from,$to)
            &&$this->held();
    }

    /** Read-only local half; the caller owns the verified SIF ingress + lease. */
    public static function ordinaryAdmissionClear(PDO $web,string $edition,string $from,string $to):bool
    {
        if (!in_array($to,['ACTIU','PENDENT'],true)||!in_array($from,['ACTIU','PENDENT','ANUL·LAT'],true)
            ||$from===$to||!preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)
            ||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') return false;
        // A prior column-based installation must be reconciled, never ignored.
        if ((string)$web->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")->fetchColumn()!=='0') return false;
        $args=explode(':',$edition,3);
        try {
            $q=$web->prepare('SELECT a.REQUEST_ID FROM curs c LEFT JOIN intra_cur010_edition_admission a ON a.`ANY`=c.`ANY` AND a.MES=c.MES AND a.CURS=c.CURS WHERE c.`ANY`=? AND c.MES=? AND c.CURS=?');
            $q->execute($args);
            return $q->fetchAll(PDO::FETCH_COLUMN)===[null];
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1]??0)!==1146||!in_array($from,['ACTIU','PENDENT'],true)) throw $e;
            $count=$web->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_cur010_edition_admission'")->fetchColumn();
            if ((string)$count!=='0') throw $e;
            $q=$web->prepare('SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=?');
            $q->execute($args);
            return $q->fetchAll(PDO::FETCH_COLUMN)===[$from==='ACTIU'?'1':'P'];
        }
    }

    /** Cancellation always needs the compatible physical marker and real leases.
     * Check before any root, marker, economic action or academic mutation. */
    public function assertCancellationAdmission():void
    {
        if (!$this->held()) throw new DomainException('CUR010_LEASE_LOST',409);
        if ($this->admissionVerified) return;
        $this->assertAdmissionTable();
        try {
            if ((string)$this->scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='curs' AND COLUMN_NAME='CUR010_ADMISSION_REQUEST'")!=='0')
                throw new RuntimeException('CUR010_ADMISSION_SCHEMA_REQUIRED',503);
            $status=$this->call('admission_readiness');
            if (!is_bool($status['ready']??null)) throw new RuntimeException('CUR010_ECONOMIC_API_UNAVAILABLE',503);
            $ready=$status['ready'];
        } catch (PDOException $e) {
            if (in_array((int)($e->errorInfo[1]??0),[1054,1146,1305],true))
                throw new RuntimeException('CUR010_ADMISSION_SCHEMA_REQUIRED',503,$e);
            throw $e;
        }
        if ($ready!==true) throw new RuntimeException('CUR010_ADMISSION_SCHEMA_REQUIRED',503);
        $this->admissionVerified=true;
    }
    /** Private scoped UC006 request. PAY independently verifies both live
     * named locks, the admission row, original root and frozen child. */
    public function ordinaryCommandContext():array
    {
        if (!$this->admitted()) throw new DomainException('CUR010_LEASE_LOST',409);
        return ['scope'=>$this->scope,'lease'=>$this->lease];
    }
    public function admitted():bool
    {
        // Same lease and real marker on the WEB owner PDO. PAY independently
        // checks physical readiness on each scoped economic action; do not
        // issue HMAC reads from inside a locked WEB write transaction.
        try {return $this->admissionVerified&&$this->held()&&$this->marker()===$this->scope['request_id'];}
        catch (Throwable) {return false;}
    }
    public function cancellation(Closure $run,bool $resume):array
    {
        if (!$this->held()||$this->web->inTransaction()) throw new DomainException('CUR010_LEASE_LOST',409);
        $this->assertCancellationAdmission();
        if ($resume && $this->actor!=='meriem_developer') throw new RuntimeException('CUR010_RECOVERY_DEVELOPER_ONLY',403);
        $root=$this->call('lookup')['root'];
        if ($root!==null && !$resume) throw new DomainException('CUR010_ORIGINAL_RECOVERY_REQUIRED',409);
        if ($root===null) {
            // An exact lookup proved there is no root for THIS reference.
            // A second reference rejected by ingress must not be presented
            // as recoverable nor override the original edition marker.
            Cur010CommandDiagnostics::stage('ROOT_INGRESS');
            try {$this->call('ingress');}
            catch (DomainException $e) {
                if ($resume && $e->getMessage()==='CUR010_ADMISSION_BUSY')
                    throw new DomainException('CUR010_ORIGINAL_ROOT_MISSING',409,$e);
                throw $e;
            }
            if ($resume) {
                if ($this->marker()===$this->scope['request_id']) $this->change(false);
                throw new DomainException('CUR010_ORIGINAL_ROOT_MISSING',409);
            }
            Cur010CommandDiagnostics::stage('CANCELLATION_EXECUTION');
        }
        $this->change(true);
        try {if (!$this->admitted()) throw new DomainException('CUR010_ADMISSION',409);return $run($root);}
        finally {
            try {if ($this->held()&&!$this->web->inTransaction()) {$this->call('ingress');$this->change(false);}}
            catch (Throwable) {error_log('CUR010 admission retained for original reconciliation');}
        }
    }
}
