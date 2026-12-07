<?php

declare(strict_types=1);

require __DIR__.'/../app/inc/UC020bPendingEnrollmentWriter.php';

// PREPARED fixture only for the UC087 compatibility change. Native execution
// remains deferred; these PDO doubles never connect to an actual database.

final class Uc020bPendingWriterFakeDb extends PDO
{
    public bool $active=false,$locked=false,$failInsert=false,$failReceipt=false,$failBegin=false,$failCommit=false,$failRelease=false,$failLock=false;
    public string $schema='web_dev';
    public array $engines=[['TABLE_NAME'=>'inscripcions','ENGINE'=>'InnoDB'],['TABLE_NAME'=>'uc020b_pending_enrollment_request','ENGINE'=>'InnoDB']];
    public array $documentColumns=[
        ['COLUMN_NAME'=>'DNI','DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>30,'IS_NULLABLE'=>'NO','EXTRA'=>''],
        ['COLUMN_NAME'=>'TIPUS_DOCUMENT','DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>24,'IS_NULLABLE'=>'YES','EXTRA'=>''],
        ['COLUMN_NAME'=>'PAIS_EMISSOR_DOCUMENT','DATA_TYPE'=>'char','CHARACTER_MAXIMUM_LENGTH'=>2,'IS_NULLABLE'=>'YES','EXTRA'=>''],
    ];
    public array $informacio=[['TITOL'=>'Curso','TIPUS_CURS'=>'C']];
    public array $courses=[['ID_PREU'=>10,'HORES'=>'20']];
    public array $prices=[['IMPORT'=>'100.00']];
    public array $discounts=[['PREU'=>'80.00']];
    public array $enrollments=[],$receipts=[],$queries=[],$archivedReceipts=[];
    public int $commits=0,$rollbacks=0,$inserts=0,$lastId=0;
    public ?string $emptyReadSql=null,$prepareFailureSql=null,$executeFailureSql=null,$fetchFailureSql=null;
    public ?string $failCloseCursorSql=null;
    public ?array $optionalReadErrorInfo=null;
    public ?string $readState='00000';
    public bool $throwReadState=false;
    public ?string $commitFailure=null;
    public ?string $duplicateInsertPhase=null,$duplicateInsertKey=null;
    public bool $failRollback=false,$throwRollback=false;
    private array $save=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool {
        if($this->failBegin)return false;
        if($this->active)throw new RuntimeException('nested');
        $this->save=[$this->enrollments,$this->receipts,$this->lastId,$this->inserts];
        $this->active=true;return true;
    }
    public function commit():bool {
        if($this->commitFailure==='before')throw new PDOException('SYNTHETIC_COMMIT_BEFORE');
        if($this->failCommit)return false;
        ++$this->commits;$this->active=false;
        if($this->commitFailure==='after')throw new PDOException('SYNTHETIC_COMMIT_AFTER');
        return true;
    }
    public function rollBack():bool {
        if($this->throwRollback)throw new PDOException('SYNTHETIC_ROLLBACK');
        if($this->failRollback)return false;
        [$this->enrollments,$this->receipts,$this->lastId,$this->inserts]=$this->save;
        ++$this->rollbacks;$this->active=false;return true;
    }
    public function lastInsertId(?string $name=null):string|false{return (string)$this->lastId;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        if($this->prepareFailureSql!==null && str_contains($query,$this->prepareFailureSql))throw new PDOException('SYNTHETIC_PREPARE');
        return new Uc020bPendingWriterFakeStmt($this,$query);
    }
}
final class Uc020bPendingWriterFakeStmt extends PDOStatement
{
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc020bPendingWriterFakeDb $db,private string $sql){}
    public function execute(?array $params=null):bool{
        $p=$params??[];$this->rows=[];$this->affected=0;
        if($this->db->executeFailureSql!==null && str_contains($this->sql,$this->db->executeFailureSql))return false;
        if(str_contains($this->sql,'SELECT DATABASE()')){
            $this->rows=[['schema_name'=>$this->db->schema]];
        } elseif(str_contains($this->sql,'GET_LOCK(')){
            $value=$this->db->failLock?0:1;
            if($value===1)$this->db->locked=true;
            $this->rows=[['acquired'=>$value]];
        } elseif(str_contains($this->sql,'RELEASE_LOCK(')){
            $value=$this->db->failRelease?0:1;
            if($value===1)$this->db->locked=false;
            $this->rows=[['released'=>$value]];
        } elseif(str_contains($this->sql,'IS_USED_LOCK')){
            $this->rows=[['owned'=>$this->db->locked?1:0]];
        } elseif(str_contains($this->sql,'information_schema.TABLES')){
            $this->rows=$this->db->engines;
        } elseif(str_contains($this->sql,'information_schema.COLUMNS')){
            if(preg_match('/SELECT\s+COLUMN_NAME\s+FROM\s+information_schema\.COLUMNS/',$this->sql)){
                foreach($this->db->documentColumns as $column){
                    if(in_array($column['COLUMN_NAME']??null,['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],true)){
                        $this->rows[]=['COLUMN_NAME'=>$column['COLUMN_NAME']];
                    }
                }
            }else $this->rows=$this->db->documentColumns;
        } elseif(str_contains($this->sql,'FROM informacio')){
            $this->rows=$this->db->informacio;
        } elseif(str_contains($this->sql,'FROM curs WHERE')){
            $this->rows=$this->db->courses;
        } elseif(str_contains($this->sql,'FROM preu WHERE')){
            $this->rows=$this->db->prices;
        } elseif(str_contains($this->sql,'FROM descomptes')){
            $this->rows=$this->db->discounts;
        } elseif(str_contains($this->sql,'FROM uc020b_orphan_receipt_quarantine')){
            foreach($this->db->archivedReceipts as $archived){
                if($archived['REQUEST_HASH']===$p[0])$this->rows[]=$archived;
            }
        } elseif(str_contains($this->sql,'FROM uc020b_pending_enrollment_request')){
            foreach($this->db->receipts as $receipt){
                if(str_contains($this->sql,'WHERE ACADEMIC_KEY=?')){
                    if($receipt['ACADEMIC_KEY']===$p[0])$this->rows[]=$receipt;
                }elseif($receipt['REQUEST_HASH']===$p[0])$this->rows[]=$receipt;
            }
        } elseif(str_contains($this->sql,'FROM inscripcions WHERE ID=?')){
            foreach($this->db->enrollments as $row)if($row['ID']===$p[0]){
                // Model optional column projection. A legacy old-schema query
                // cannot accidentally obtain fields it did not select.
                if(!str_contains($this->sql,'TIPUS_DOCUMENT')){
                    unset($row['TIPUS_DOCUMENT'],$row['PAIS_EMISSOR_DOCUMENT']);
                }
                $this->rows[]=$row;
            }
        } elseif(str_contains($this->sql,'FROM inscripcions WHERE DNI=?')){
            foreach($this->db->enrollments as $row){
                if($row['DNI']===$p[0]&&$row['CURS']===$p[1]&&$row['ANY']===$p[2]&&$row['MES']===$p[3])$this->rows[]=['ID'=>$row['ID']];
            }
        } elseif(str_starts_with($this->sql,'INSERT INTO inscripcions')){
            if($this->db->duplicateInsertPhase==='ENROLLMENT'){
                $error=new PDOException('SYNTHETIC_INTEGRITY_CONFLICT');
                $error->errorInfo=['23000',1062,
                    "Duplicate entry SECRET-123 for key '".$this->db->duplicateInsertKey."'"];
                throw $error;
            }
            if($this->db->duplicateInsertPhase==='ENROLLMENT_OTHER'){
                $error=new PDOException('SYNTHETIC_DATABASE_FAILURE');
                $error->errorInfo=['HY000',1205,'Synthetic lock wait timeout'];
                throw $error;
            }
            if($this->db->failInsert)throw new RuntimeException('FAKE_INSERT_ENROLLMENT_FAIL');
            if(!$this->db->active||!$this->db->locked)throw new RuntimeException('Fake INSERT without academic lock and transaction');
            if(!str_contains($this->sql,'DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT'))throw new RuntimeException('Fake rejects a new unclassified pending enrollment');
            $this->db->lastId++;
            $names=['ANY','MES','CURS','NOM','COGNOMS','CORREU','DNI','TIPUS_DOCUMENT',
                'PAIS_EMISSOR_DOCUMENT','ADRECA','Codi_Postal','POBLACIO','PERFIL','TITULACIO',
                'TELEFON','OBSERVACIONS','COMENTARIS','FRACCIONAT','INSC_MAILING','A_PAGAR',
                'USUARI','IDPAG','PAGAMENT','PERENNE','CONEGUT','TIPUS_DESC','VALID_DESC'];
            if(count($p)!==count($names))throw new RuntimeException('Fake pending columns not in sync');
            $values=array_combine($names,$p);
            $this->db->enrollments[]=array_merge(['ID'=>$this->db->lastId],$values);
            $this->affected=1;$this->db->inserts++;
        } elseif(str_starts_with($this->sql,'INSERT INTO uc020b_pending_enrollment_request')){
            if($this->db->duplicateInsertPhase==='RECEIPT'){
                $error=new PDOException('SYNTHETIC_INTEGRITY_CONFLICT');
                $error->errorInfo=['23000',1062,
                    "Duplicate entry SECRET-456 for key '".$this->db->duplicateInsertKey."'"];
                throw $error;
            }
            if($this->db->failReceipt)throw new RuntimeException('FAKE_INSERT_RECEIPT_FAIL');
            if(!$this->db->active||!$this->db->locked)throw new RuntimeException('Fake receipt without lock');
            $this->db->receipts[]=['REQUEST_HASH'=>$p[0],'ACADEMIC_KEY'=>$p[1],'ID_INSC'=>$p[2],
                'QUOTE_FINGERPRINT'=>$p[3],'DISCOUNT_TYPE'=>$p[4],
                'GROSS_AMOUNT'=>$p[5],'NET_AMOUNT'=>$p[6]];
            $this->affected=1;$this->db->inserts++;
        }else throw new RuntimeException('Unexpected SQL: '.substr($this->sql,0,180));
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if($this->db->fetchFailureSql!==null && str_contains($this->sql,$this->db->fetchFailureSql))throw new PDOException('SYNTHETIC_FETCH');
        if($this->db->emptyReadSql!==null && str_contains($this->sql,$this->db->emptyReadSql))return false;
        return $this->rows[0]??false;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if($this->db->fetchFailureSql!==null && str_contains($this->sql,$this->db->fetchFailureSql))throw new PDOException('SYNTHETIC_FETCH_ALL');
        if($this->db->emptyReadSql!==null && str_contains($this->sql,$this->db->emptyReadSql))return [];
        return $this->rows;
    }
    public function errorCode():?string{
        if($this->db->emptyReadSql!==null && str_contains($this->sql,$this->db->emptyReadSql)){
            if($this->db->throwReadState)throw new PDOException('SYNTHETIC_SQLSTATE');
            return $this->db->readState;
        }
        return '00000';
    }
    public function errorInfo():array{
        if(preg_match('/SELECT\s+COLUMN_NAME\s+FROM\s+information_schema\.COLUMNS/',$this->sql)
            && $this->db->optionalReadErrorInfo!==null)return $this->db->optionalReadErrorInfo;
        return [$this->errorCode(),null,null];
    }
    public function closeCursor():bool{
        return $this->db->failCloseCursorSql===null
            || !str_contains($this->sql,$this->db->failCloseCursorSql);
    }
    public function rowCount():int{return $this->affected;}
}

function post():array{
    return ['tipusDescompte'=>'5','codiCurs'=>'COURSE_A','any'=>'2026','edicio'=>'O1',
      'dni'=>'12345678Z','tipus_document'=>'DNI','pais_emissor_document'=>'ES',
      'nom'=>'Alumne','cog'=>'Teste','poblacio'=>'Barcelona',
      'adreca'=>'Carrer Major 3','codiPostal'=>'08001',
      'perfil'=>'Docent','perfilAltres'=>'','titulacio'=>'Magisteri',
      'titulacioAltres'=>'','titulacioSecundaria'=>'','titulacioEstudiant'=>'',
      'tbTitulacio'=>'','conegut'=>'Cercador','comentaris'=>'',
      'mailing'=>'registred','email'=>'student@example.com','telf'=>'600000000','requestToken'=>str_repeat('a',64),
      'preuCar'=>'100.00','preuDescompte'=>'80.00','checkDiscapacitat'=>'1',
      'checkFamNum'=>'0','checkFamMono'=>'0','checkVictViolencia'=>'0',
      'checkUSOC'=>'0','aplicarSaldo'=>'0','pagFrac'=>'no','novell'=>'no',
      'promocioAplicada'=>'','promocioATrobadaplicada'=>'',
    ];
}
function writer(Uc020bPendingWriterFakeDb $db):UC020bPendingEnrollmentWriter{
    return new UC020bPendingEnrollmentWriter($db,['5'=>['COURSE_A']],static fn():int=>901);
}
function legacyPost():array{
    $value=post();unset($value['tipus_document'],$value['pais_emissor_document']);return $value;
}
function pendingFingerprint(array $posted,int $idpag,?array $document):string{
    $number=$document['number']??strtoupper(trim($posted['dni']));
    $key=Uc107EnrollmentMutex::normalize(['dni'=>$number,'curs'=>$posted['codiCurs'],
        'any'=>$posted['any'],'mes'=>$posted['edicio']]);
    $snapshot=['academic_lock'=>Uc107EnrollmentMutex::lockName($key,'web_dev'),
        'request_hash'=>hash('sha256',$posted['requestToken']),'course'=>$posted['codiCurs'],
        'year'=>(int)$posted['any'],'edition'=>$posted['edicio'],'type'=>(int)$posted['tipusDescompte'],
        'gross'=>'100.00','net'=>'80.00','idpag'=>$idpag];
    if(in_array($posted['pagFrac']??'no',['yes','Yes','YES','1'],true))$snapshot['fractionated']=1;
    if($document!==null)$snapshot['academic_document']=[
        'number'=>$document['number'],'type'=>$document['type'],'country'=>$document['country']];
    return hash('sha256',json_encode($snapshot,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
}
function seedLegacyPending(Uc020bPendingWriterFakeDb $db,bool $withDocumentColumns=false):void{
    // A committed historical row/receipt, created without classification.
    // It is never produced by submit() in this prepared fixture.
    if(!$withDocumentColumns)$db->documentColumns=[];
    $posted=legacyPost();$key=Uc107EnrollmentMutex::normalize(['dni'=>$posted['dni'],
        'curs'=>$posted['codiCurs'],'any'=>$posted['any'],'mes'=>$posted['edicio']]);
    $db->enrollments=[['ID'=>1,'ANY'=>2026,'MES'=>'O1','CURS'=>'COURSE_A',
        'NOM'=>'ALUMNE','COGNOMS'=>'TESTE','CORREU'=>'student@example.com','DNI'=>'12345678Z',
        'POBLACIO'=>'BARCELONA','TELEFON'=>600000000,'A_PAGAR'=>'80.00','USUARI'=>0,
        'IDPAG'=>901,'PAGAMENT'=>'0.00','TIPUS_DESC'=>5,'VALID_DESC'=>0]];
    $db->receipts=[['REQUEST_HASH'=>hash('sha256',$posted['requestToken']),
        'ACADEMIC_KEY'=>Uc107EnrollmentMutex::lockName($key,'web_dev'),'ID_INSC'=>1,
        'QUOTE_FINGERPRINT'=>pendingFingerprint($posted,901,null),'DISCOUNT_TYPE'=>5,
        'GROSS_AMOUNT'=>'100.00','NET_AMOUNT'=>'80.00']];
    $db->lastId=1;
}
$pass=0;$fail=0;
function check(bool $ok,string $label):void{global $pass,$fail;if($ok){++$pass;echo '[PASS] '.$label.PHP_EOL;}else{++$fail;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}}
function err(int $status,callable $cb,string $label):void{
    try{$cb();check(false,$label);}catch(Throwable $e){check((int)$e->getCode()===$status,$label.' code '.$e->getCode());}
}
check(pendingFingerprint(legacyPost(),901,null)==='3b38c4d48afabc97017ab2ac9acdd4487fea7cdbef2a8a4013500ef4a2b8164f',
    'legacy pending digest retains independently derived original bytes');
check(pendingFingerprint(post(),901,['number'=>'12345678Z','type'=>'DNI','country'=>'ES'])
    ==='af151ce5d8b5b5b8e3139777f47010511c4a21587dd767b4ff839297d0c8f8d4',
    'typed pending digest binds the ordered academic document object');
$db=new Uc020bPendingWriterFakeDb();$res=writer($db)->submit(post());
check($res['status']==='PENDING_SIF'&&!$res['payment_enabled']&&!$res['sif_case_created'],'receipt is pending SIF, not a payment');
check($res['id_insc']===1 && count($db->enrollments)===1,'only one pending WEB enrollment');
check(count($db->receipts)===1&&$db->commits===1&&$db->inserts===2,'enrollment and receipt committed in same transaction');
check(!$db->locked&&!$db->active,'academic named lock and transaction released on success');
check($db->enrollments[0]['IDPAG']===901 && $db->enrollments[0]['PAGAMENT']==='0.00','canonical IDPAG reserved without payment intent');
check($db->enrollments[0]['USUARI']===0
    && $db->enrollments[0]['OBSERVACIONS']==='Carnet de discapacitat',
    'no Moodle account and original category observation retained');
check($db->enrollments[0]['ADRECA']==='Carrer Major 3'
    && $db->enrollments[0]['Codi_Postal']==='08001'
    && $db->enrollments[0]['PERFIL']==='Docent'
    && $db->enrollments[0]['TITULACIO']==='Magisteri'
    && $db->enrollments[0]['INSC_MAILING']==='X'
    && $db->enrollments[0]['CONEGUT']==='Cercador',
    'original WEB registration fields preserved for future notice context');
check($db->enrollments[0]['TIPUS_DOCUMENT']==='DNI' && $db->enrollments[0]['PAIS_EMISSOR_DOCUMENT']==='ES',
    'new pending enrollment commits academic classification with its number');
check($db->receipts[0]['QUOTE_FINGERPRINT']===pendingFingerprint(post(),901,
    ['number'=>'12345678Z','type'=>'DNI','country'=>'ES']),
    'new pending receipt binds the typed academic snapshot');
check(!array_key_exists('DNI',$db->receipts[0])&&!array_key_exists('CORREU',$db->receipts[0]),'opaque receipt stores no plaintext PII');
$replay=writer($db)->submit(post());
check($replay['idempotency_reused']===true && $replay['id_insc']===1,'matching request replay safe');
check(count($db->enrollments)===1&&count($db->receipts)===1,'replay creates no duplicate rows');
$bad=post();$bad['email']='changed@example.com';err(409,fn()=>writer($db)->submit($bad),'replay with another email rejected');
$bad=post();$bad['adreca']='Altra adreça 7';err(409,fn()=>writer($db)->submit($bad),
    'replay with different original address rejected');
$bad=post();$bad['mailing']='no';err(409,fn()=>writer($db)->submit($bad),
    'replay with different consent rejected');
$bad=post();$bad['requestToken']=str_repeat('b',64);err(409,fn()=>writer($db)->submit($bad),'different request for same academic key rejected');
// The UNIQUE academic receipt must block a second enrollment even if the
// original WEB academic row is missing/has a historical status not matched
// by the ordinary inscripcions WHERE condition.
$db=new Uc020bPendingWriterFakeDb();writer($db)->submit(post());
$db->enrollments=[];$oldReceipts=serialize($db->receipts);
$another=post();$another['requestToken']=str_repeat('b',64);
err(409,fn()=>writer($db)->submit($another),
    'different request token cannot bypass an existing academic receipt');
check(serialize($db->receipts)===$oldReceipts && $db->enrollments===[] && $db->inserts===2
    && !$db->active && !$db->locked,
    'existing academic receipt detected before IDPAG or INSERT; no write is made');

// When a manual audit quarantines an orphan, old request hashes must remain
// unclaimable even though the original receipt is no longer in the active table.
$db=new Uc020bPendingWriterFakeDb();
$db->engines[]=['TABLE_NAME'=>'uc020b_orphan_receipt_quarantine','ENGINE'=>'InnoDB'];
$db->archivedReceipts=[['REQUEST_HASH'=>hash('sha256',post()['requestToken']),'ID_INSC'=>125400]];
err(409,fn()=>writer($db)->submit(post()),
    'archived original request token cannot create a new enrollment');
check($db->enrollments===[] && $db->receipts===[] && $db->inserts===0
    && !$db->active && !$db->locked,
    'archived capability is denied before IDPAG allocation and INSERT');
$another=post();$another['requestToken']=str_repeat('b',64);
$newReceipt=writer($db)->submit($another);
check($newReceipt['status']==='PENDING_SIF' && count($db->enrollments)===1,
    'new capability may enroll after orphan quarantine without recycling original hash');
$db=new Uc020bPendingWriterFakeDb();
$db->engines[]=['TABLE_NAME'=>'uc020b_orphan_receipt_quarantine','ENGINE'=>'MyISAM'];
err(503,fn()=>writer($db)->submit(post()),
    'existing quarantine table must be transactional InnoDB');

$db=new Uc020bPendingWriterFakeDb();$db->schema='gestio';err(503,fn()=>writer($db)->submit(post()),'production schema not accepted in DEV');
$db=new Uc020bPendingWriterFakeDb();$db->engines[0]['ENGINE']='MyISAM';err(503,fn()=>writer($db)->submit(post()),'MyISAM enrollment blocked');
$db=new Uc020bPendingWriterFakeDb();$db->engines=[];err(503,fn()=>writer($db)->submit(post()),'missing receipt DDL blocked');
$db=new Uc020bPendingWriterFakeDb();$db->discounts=[];err(409,fn()=>writer($db)->submit(post()),'unknown category tariff blocked');
$db=new Uc020bPendingWriterFakeDb();$db->discounts[]=$db->discounts[0];err(409,fn()=>writer($db)->submit(post()),'ambiguous tariff blocked');
$db=new Uc020bPendingWriterFakeDb();$db->courses=[];err(409,fn()=>writer($db)->submit(post()),'unknown academic edition blocked');
$db=new Uc020bPendingWriterFakeDb();$db->informacio[0]['TIPUS_CURS']='S';err(409,fn()=>writer($db)->submit(post()),'subsidized course not sensitive');
$db=new Uc020bPendingWriterFakeDb();$db->prices[0]['IMPORT']='80.00';err(409,fn()=>writer($db)->submit(post()),'discount does not reduce base');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['preuDescompte']='79.99';err(409,fn()=>writer($db)->submit($bad),'client price cannot override quote');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['tipusDescompte']='8';
$bad['checkDiscapacitat']='0';$bad['checkVictViolencia']='1';
err(503,fn()=>writer($db)->submit($bad),'coherent unapproved sensitive category blocked');
check($db->enrollments===[],'unapproved category creates no enrollment');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkUSOC']='1';err(409,fn()=>writer($db)->submit($bad),'USOC stacking blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkFamNum']='1';err(409,fn()=>writer($db)->submit($bad),'other sensitive category stacking blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['promocioAplicada']='PROMO';err(409,fn()=>writer($db)->submit($bad),'promotion stacking blocked');
$db=new Uc020bPendingWriterFakeDb();$frac=post();$frac['pagFrac']='yes';
$accepted=writer($db)->submit($frac);
check($db->enrollments[0]['FRACCIONAT']===1 && $accepted['payment_enabled']===false
    && $db->enrollments[0]['PAGAMENT']==='0.00',
    'installment preference persisted but no charge or invoice issued');
check($db->receipts[0]['QUOTE_FINGERPRINT']===pendingFingerprint($frac,901,
    ['number'=>'12345678Z','type'=>'DNI','country'=>'ES']),
    'installment preference bound to WEB quote fingerprint');
check(writer($db)->submit($frac)['idempotency_reused']===true
    && count($db->enrollments)===1,'same installment request is idempotent');
$changed=post();err(409,fn()=>writer($db)->submit($changed),
    'replay cannot change from installments to single payment');
$db->enrollments[0]['FRACCIONAT']=0;
err(409,fn()=>writer($db)->submit($frac),'persisted installment mutation denied');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['pagFrac']='maybe';
err(409,fn()=>writer($db)->submit($bad),'unknown installment value blocked before any WEB writes');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkCarnet']='1';
err(409,fn()=>writer($db)->submit($bad),'Carnet Jove cannot stack with sensitive pending case');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['checkNovell']='1';
err(409,fn()=>writer($db)->submit($bad),'novell discount cannot stack with sensitive pending case');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['pagFrac']='NO';
$reconfirmed=writer($db)->submit($bad);
check($reconfirmed['status']==='PENDING_SIF' && $reconfirmed['payment_enabled']===false,
    'accepted alternate non-fractional spelling does not start payment');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['requestToken']=str_repeat('0',64);err(422,fn()=>writer($db)->submit($bad),'zero request capability denied');
$db=new Uc020bPendingWriterFakeDb();$db->failLock=true;err(409,fn()=>writer($db)->submit(post()),'academic lock unavailable');
$db=new Uc020bPendingWriterFakeDb();$db->failBegin=true;err(503,fn()=>writer($db)->submit(post()),'WEB BEGIN false does not write');
$db=new Uc020bPendingWriterFakeDb();$db->failInsert=true;err(503,fn()=>writer($db)->submit(post()),'enrollment insert failure surfaced');
check($db->enrollments===[]&&$db->receipts===[]&&!$db->active,'enrollment failure rolls back');
$db=new Uc020bPendingWriterFakeDb();$db->failReceipt=true;err(503,fn()=>writer($db)->submit(post()),'receipt insert failure surfaced');
check($db->enrollments===[]&&$db->receipts===[]&&!$db->active,'receipt failure rolls back enrollment');
// A real PDO 1062 must be a classified review state, with a full rollback,
 // and never expose raw duplicate values through the exception code.
foreach([
    ['ENROLLMENT','PRIMARY','UC020B_PENDING_ENROLLMENT_DUPLICATE_PRIMARY_ID'],
    ['ENROLLMENT','uq_inscripcions_idpag','UC020B_PENDING_ENROLLMENT_DUPLICATE_IDPAG'],
    ['RECEIPT','PRIMARY','UC020B_PENDING_RECEIPT_DUPLICATE_REQUEST_HASH'],
    ['RECEIPT','uq_uc020b_pending_academic','UC020B_PENDING_RECEIPT_DUPLICATE_ACADEMIC_KEY'],
    ['RECEIPT','uq_uc020b_pending_insc','UC020B_PENDING_RECEIPT_DUPLICATE_ID_INSC'],
    ['RECEIPT','some_other_index','UC020B_PENDING_RECEIPT_DUPLICATE_OTHER_UNIQUE'],
] as [$phase,$index,$expected]){
    $db=new Uc020bPendingWriterFakeDb();
    $db->duplicateInsertPhase=$phase;
    $db->duplicateInsertKey=$index;
    try {writer($db)->submit(post());check(false,'1062 should be rejected '.$phase);}
    catch (RuntimeException $e) {
        check($e->getCode()===409 && $e->getMessage()===$expected
            && $e->getPrevious() instanceof PDOException,
            '1062 is a precise 409 REVIEW without exposing raw values '.$phase.'/'.$index);
    }
    check($db->enrollments===[] && $db->receipts===[] && !$db->active && !$db->locked
        && $db->rollbacks===1,'1062 rolls back both tables under UC107 lock '.$phase.'/'.$index);
}
$db=new Uc020bPendingWriterFakeDb();$db->duplicateInsertPhase='ENROLLMENT_OTHER';
err(503,fn()=>writer($db)->submit(post()),'non-1062 PDO error remains technical 503');
check($db->enrollments===[] && $db->receipts===[] && !$db->active,
    'other PDO errors roll back without partial enrollment');
$db=new Uc020bPendingWriterFakeDb();$db->failCommit=true;err(409,fn()=>writer($db)->submit(post()),'WEB COMMIT false requires reconciliation');
check($db->enrollments===[]&&$db->receipts===[]&&$db->rollbacks===1,'COMMIT false triggers best-effort rollback');
$db=new Uc020bPendingWriterFakeDb();$db->failRelease=true;err(409,fn()=>writer($db)->submit(post()),'academic lock release failure never reports success');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['nom']='';err(422,fn()=>writer($db)->submit($bad),'missing student name blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();unset($bad['adreca']);
err(422,fn()=>writer($db)->submit($bad),'new pending enrollment requires original address');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['mailing']='unknown';
err(422,fn()=>writer($db)->submit($bad),'unrecognized mailing consent rejected');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['comentaris']=['unsafe'];
err(422,fn()=>writer($db)->submit($bad),'non-text comments rejected');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['email']="bad\r\nBcc:test";err(422,fn()=>writer($db)->submit($bad),'mail injection blocked');
$db=new Uc020bPendingWriterFakeDb();$bad=post();$bad['dni']=true;err(422,fn()=>writer($db)->submit($bad),'boolean identity blocked');
$db=new Uc020bPendingWriterFakeDb();
$allWriter=new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],static fn():int=>901);
$allReply=$allWriter->submit(post());
check($allReply['status']==='PENDING_SIF'&&!$allReply['payment_enabled'],
    'TOTS category uses existing WEB course price row without a per-course grant');
$db=new Uc020bPendingWriterFakeDb();$db->discounts=[];
err(409,fn()=>(new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],static fn():int=>901))->submit(post()),
    'TOTS cannot invent a missing active course tariff');
$db=new Uc020bPendingWriterFakeDb();err(503,fn()=>new UC020bPendingEnrollmentWriter($db,[]),'empty commercial catalog not approved');
// Silent read failures must not become an absent idempotency receipt or an
// absent academic duplicate, even if the SELECT successfully executed.
foreach(['FROM uc020b_pending_enrollment_request','FROM inscripcions WHERE DNI=?'] as $sql){
    foreach(['HY000',null,''] as $state){
        $db=new Uc020bPendingWriterFakeDb();$db->emptyReadSql=$sql;$db->readState=$state;
        err(503,fn()=>writer($db)->submit(post()),'empty read with untrusted SQLSTATE fails closed');
        check(!array_filter($db->queries,fn($q)=>str_starts_with($q,'INSERT INTO inscripcions')),
            'failed duplicate or receipt read attempts no enrollment INSERT');
        check(!$db->active&&!$db->locked,'failed read releases transaction and academic mutex');
    }
}
foreach(['00000','02000'] as $state){
    $db=new Uc020bPendingWriterFakeDb();$db->emptyReadSql='FROM uc020b_pending_enrollment_request';$db->readState=$state;
    check(writer($db)->submit(post())['idempotency_reused']===false,'legitimate no-row SQLSTATE remains usable');
}
$db=new Uc020bPendingWriterFakeDb();$db->emptyReadSql='FROM inscripcions WHERE DNI=?';$db->throwReadState=true;
err(503,fn()=>writer($db)->submit(post()),'SQLSTATE retrieval exception is technical 503');
foreach(['SELECT DATABASE()','FROM inscripcions WHERE DNI=?'] as $sql){
    $db=new Uc020bPendingWriterFakeDb();$db->prepareFailureSql=$sql;
    err(503,fn()=>writer($db)->submit(post()),'prepare PDOException normalized before or inside transaction');
    $db=new Uc020bPendingWriterFakeDb();$db->fetchFailureSql=$sql;
    err(503,fn()=>writer($db)->submit(post()),'fetch PDOException normalized before or inside transaction');
}
foreach(['before','after'] as $phase){
    $db=new Uc020bPendingWriterFakeDb();$db->commitFailure=$phase;
    err(409,fn()=>writer($db)->submit(post()),'COMMIT exception requires reconciliation regardless of durable outcome');
    check(!$db->active&&!$db->locked,'uncertain COMMIT releases local resources');
    check(count($db->receipts)===($phase==='after'?1:0),'test models actual durable COMMIT outcome');
    $db->commitFailure=null;
    $reply=writer($db)->submit(post());
    check($reply['idempotency_reused']===($phase==='after'),'same request recovers after uncertain COMMIT');
    check(count($db->enrollments)===1&&count($db->receipts)===1,'recovery creates no duplicate enrollment or receipt');
}
$db=new Uc020bPendingWriterFakeDb();writer($db)->submit(post());$db->commitFailure='after';
err(409,fn()=>writer($db)->submit(post()),'replay COMMIT exception also requires reconciliation');
check(count($db->enrollments)===1&&count($db->receipts)===1,'uncertain replay never inserts a second row');
foreach(['failRollback','throwRollback'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$db->commitFailure='before';$db->$fault=true;
    err(409,fn()=>writer($db)->submit(post()),'rollback failure cannot hide uncertain COMMIT');
    check($db->active&&!$db->locked,'test exposes unresolved transaction without leaking academic mutex');
    $db->$fault=false;$db->rollBack();
}
foreach(['prepareFailureSql','fetchFailureSql'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$db->$fault='SELECT RELEASE_LOCK';
    err(409,fn()=>writer($db)->submit(post()),'release exception after durable commit requires reconciliation');
    check(count($db->receipts)===1&&count($db->enrollments)===1,'release uncertainty never erases committed receipt');
    $db->$fault=null;
    check(writer($db)->submit(post())['idempotency_reused']===true,'release failure recovers same request without duplicate');
}
$db=new Uc020bPendingWriterFakeDb();$allocations=0;
$allocate=static function()use(&$allocations):int{++$allocations;return 901;};
$boundWriter=new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],$allocate);
$boundWriter->submit(post());$boundWriter->submit(post());
check($allocations===1&&count($db->enrollments)===1,'idempotent enrollment reserves exactly one canonical IDPAG');
foreach([null,static fn()=>0,static fn()=>-1,static fn()=>2147483648,static fn()=>true,static fn()=>'901'] as $allocator){
    $db=new Uc020bPendingWriterFakeDb();
    err(503,fn()=>(new UC020bPendingEnrollmentWriter($db,['5'=>['TOTS']],$allocator))->submit(post()),'missing or malformed canonical IDPAG allocation blocks enrollment');
    check($db->enrollments===[]&&$db->receipts===[]&&!$db->active&&!$db->locked,'invalid allocation releases locks without partial enrollment');
}
// UC087 compatibility: all academic formats use the already-approved validator.
foreach([
    [' 12.345-678 z ','DNI','ES','12345678Z'],
    [' z-1234.567 r ','NIE','ES','Z1234567R'],
    [' ab1 ','PASSAPORT','FR','AB1'],
    [' ab.cd/12-34 ','DOC_ID_ESTRANGER','FR','AB.CD/12-34'],
    [str_repeat('a',30),'ALTRE_ACREDITATIU','DE',str_repeat('A',30)],
] as [$raw,$kind,$issuer,$canonical]){
    $db=new Uc020bPendingWriterFakeDb();$posted=post();
    $posted['dni']=$raw;$posted['tipus_document']=$kind;$posted['pais_emissor_document']=$issuer;
    $original=$posted;$result=writer($db)->submit($posted);$row=$db->enrollments[0];
    check($row['DNI']===$canonical && $row['TIPUS_DOCUMENT']===$kind
        && $row['PAIS_EMISSOR_DOCUMENT']===$issuer,'approved academic number/type/issuer stored atomically: '.$kind);
    check($posted===$original,'typed admission leaves original raw capability payload unchanged: '.$kind);
    check($row['USUARI']===0 && $result['payment_enabled']===false && $result['mail_sent']===false,
        'typed document does not enable account/payment/notification: '.$kind);
    check($db->receipts[0]['QUOTE_FINGERPRINT']===pendingFingerprint($posted,901,
        ['number'=>$canonical,'type'=>$kind,'country'=>$issuer]),'typed fingerprint exact ordered snapshot: '.$kind);
    check(writer($db)->submit($posted)['idempotency_reused'] && count($db->enrollments)===1,
        'typed raw payload replays without another enrollment: '.$kind);
}
$db=new Uc020bPendingWriterFakeDb();writer($db)->submit(post());$changed=post();
$changed['tipus_document']='PASSAPORT';$changed['pais_emissor_document']='FR';
err(409,fn()=>writer($db)->submit($changed),'same capability cannot change academic classification');
check(count($db->enrollments)===1 && $db->inserts===2,'classification mismatch never rewrites or adds an enrollment');
$db=new Uc020bPendingWriterFakeDb();$foreign=post();$foreign['dni']='AB1';
$foreign['tipus_document']='PASSAPORT';$foreign['pais_emissor_document']='FR';writer($db)->submit($foreign);
$foreign['pais_emissor_document']='DE';err(409,fn()=>writer($db)->submit($foreign),'same capability cannot change academic issuer');
$db=new Uc020bPendingWriterFakeDb();writer($db)->submit(post());
$db->enrollments[0]['TIPUS_DOCUMENT']='PASSAPORT';
err(409,fn()=>writer($db)->submit(post()),'typed replay also checks stored row classification against receipt');
$db=new Uc020bPendingWriterFakeDb();writer($db)->submit(post());
err(409,fn()=>writer($db)->submit(legacyPost()),'new typed receipt cannot downgrade to legacy formula');
foreach(['missing-type','missing-issuer','empty-type','invalid-issuer','wrong-checksum'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$bad=post();
    if($fault==='missing-type')unset($bad['tipus_document']);
    if($fault==='missing-issuer')unset($bad['pais_emissor_document']);
    if($fault==='empty-type')$bad['tipus_document']='';
    if($fault==='invalid-issuer')$bad['pais_emissor_document']='ZZ';
    if($fault==='wrong-checksum')$bad['dni']='12345678A';
    err(422,fn()=>writer($db)->submit($bad),'incomplete or invalid typed declaration refused: '.$fault);
    check($db->queries===[] && $db->enrollments===[] && $db->receipts===[],
        'invalid typed declaration performs no schema/lock/write work: '.$fault);
}
$db=new Uc020bPendingWriterFakeDb();err(422,fn()=>writer($db)->submit(legacyPost()),'unproven legacy request cannot create a new pending row');
check(!array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')) && $db->inserts===0,
    'missing legacy proof refuses before academic mutex and new effects');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->receipts[]=$db->receipts[0];
err(409,fn()=>writer($db)->submit(legacyPost()),'ambiguous historical receipt is not proof of a replay');
check(!array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
    'ambiguous historical proof refuses before academic mutex');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->documentColumns=[];
$historical=serialize([$db->enrollments,$db->receipts]);$reply=writer($db)->submit(legacyPost());
check($reply['idempotency_reused'] && $reply['id_insc']===1 && $db->inserts===0,
    'proven historical pending request retains original no-new-write replay');
check(serialize([$db->enrollments,$db->receipts])===$historical,
    'historical replay does not reclassify the old enrollment or replace its fingerprint');
check(!array_filter($db->queries,fn($sql)=>str_contains($sql,'CHARACTER_MAXIMUM_LENGTH')
    || (str_contains($sql,'FROM inscripcions WHERE ID=?') && str_contains($sql,'TIPUS_DOCUMENT'))),
    'proven old-schema legacy replay probes names without selecting absent classification values');
foreach([
    ['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'],
    ['TIPUS_DOCUMENT'=>'DNI'],
    ['PAIS_EMISSOR_DOCUMENT'=>'ES'],
    ['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>null],
    ['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>'ES'],
] as $classification){
    $db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db,true);
    $db->enrollments[0]=array_replace($db->enrollments[0],$classification);
    $historical=serialize([$db->enrollments,$db->receipts]);
    err(409,fn()=>writer($db)->submit(legacyPost()),
        'legacy fingerprint does not authorize a fully or partially classified historical row');
    check($db->commits===0 && $db->inserts===0
        && serialize([$db->enrollments,$db->receipts])===$historical,
        'classified legacy mismatch refuses before commit and leaves historical snapshot unchanged');
    check(!$db->active && !$db->locked,'classified legacy mismatch releases transaction and mutex');
}
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db,true);
$db->enrollments[0]['TIPUS_DOCUMENT']=null;$db->enrollments[0]['PAIS_EMISSOR_DOCUMENT']=null;
check(writer($db)->submit(legacyPost())['idempotency_reused'] && $db->inserts===0,
    'historical row with both classification columns unknown retains legacy proof-only replay');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db,true);
err(409,fn()=>writer($db)->submit(legacyPost()),'selected optional classification keys cannot be absent from a new-schema legacy row');
check($db->commits===0 && $db->inserts===0,'missing selected classification keys refuse before commit or new effects');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db,true);
$db->enrollments[0]['TIPUS_DOCUMENT']=null;
err(409,fn()=>writer($db)->submit(legacyPost()),'one missing selected classification key is not unknown legacy classification');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->documentColumns=[];
$db->receipts[0]['QUOTE_FINGERPRINT']=str_repeat('f',64);
err(409,fn()=>writer($db)->submit(legacyPost()),'historical receipt existence cannot replace original fingerprint proof');
check($db->inserts===0 && count($db->enrollments)===1,
    'invalid historical fingerprint never falls through to new enrollment');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->enrollments=[];
err(409,fn()=>writer($db)->submit(legacyPost()),'historical receipt without its original enrollment is not a replay');
check($db->inserts===0,'orphaned legacy receipt cannot create a replacement enrollment');
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db,true);
$db->enrollments[0]['TIPUS_DOCUMENT']=null;$db->enrollments[0]['PAIS_EMISSOR_DOCUMENT']=null;
err(409,fn()=>writer($db)->submit(post()),'old legacy receipt is not upgraded by a new typed payload');
foreach(['partial-columns','duplicate-columns'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db,true);
    if($fault==='partial-columns')$db->documentColumns=array_slice($db->documentColumns,0,2);
    else $db->documentColumns[]=$db->documentColumns[1];
    err(503,fn()=>writer($db)->submit(legacyPost()),'uncertain optional classification schema refuses legacy proof: '.$fault);
    check($db->commits===0 && $db->inserts===0
        && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
        'partial or ambiguous column names refuse before academic lock: '.$fault);
}
$optionalProbe='SELECT COLUMN_NAME FROM information_schema.COLUMNS';
foreach(['prepareFailureSql','executeFailureSql','fetchFailureSql'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->$fault=$optionalProbe;
    err(503,fn()=>writer($db)->submit(legacyPost()),'legacy optional metadata query fault refuses safely: '.$fault);
    check($db->inserts===0 && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
        'legacy optional metadata query fault refuses before mutex: '.$fault);
}
foreach(['HY000','02000',null,''] as $state){
    $db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->emptyReadSql=$optionalProbe;$db->readState=$state;
    err(503,fn()=>writer($db)->submit(legacyPost()),'legacy optional metadata requires explicit successful SQLSTATE');
    check($db->inserts===0 && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
        'untrusted optional metadata SQLSTATE refuses before mutex');
}
foreach([[],['HY000',null,null],['00000',1,null],['00000',null,'SYNTHETIC_FETCH_ERROR']] as $info){
    $db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->optionalReadErrorInfo=$info;
    err(503,fn()=>writer($db)->submit(legacyPost()),'legacy optional metadata requires complete successful errorInfo');
    check($db->inserts===0 && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
        'uncertain optional metadata errorInfo refuses before mutex');
}
$db=new Uc020bPendingWriterFakeDb();seedLegacyPending($db);$db->failCloseCursorSql=$optionalProbe;
err(503,fn()=>writer($db)->submit(legacyPost()),'legacy optional metadata close failure cannot prove an old schema');
check($db->inserts===0 && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
    'optional metadata close failure refuses before mutex');
foreach(['missing','short-number','wrong-number-type','nullable-number','short-type','required-type','short-issuer','required-issuer','generated'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$allocations=0;
    if($fault==='missing')$db->documentColumns=[];
    if($fault==='short-number')$db->documentColumns[0]['CHARACTER_MAXIMUM_LENGTH']=20;
    if($fault==='wrong-number-type')$db->documentColumns[0]['DATA_TYPE']='char';
    if($fault==='nullable-number')$db->documentColumns[0]['IS_NULLABLE']='YES';
    if($fault==='short-type')$db->documentColumns[1]['CHARACTER_MAXIMUM_LENGTH']=23;
    if($fault==='required-type')$db->documentColumns[1]['IS_NULLABLE']='NO';
    if($fault==='short-issuer')$db->documentColumns[2]['CHARACTER_MAXIMUM_LENGTH']=1;
    if($fault==='required-issuer')$db->documentColumns[2]['IS_NULLABLE']='NO';
    if($fault==='generated')$db->documentColumns[0]['EXTRA']='STORED GENERATED';
    $allocator=static function()use(&$allocations):int{++$allocations;return 901;};
    err(503,fn()=>(new UC020bPendingEnrollmentWriter($db,['5'=>['COURSE_A']],$allocator))->submit(post()),
        'incompatible typed schema refuses safely: '.$fault);
    check($allocations===0 && $db->inserts===0 && !$db->active && !$db->locked
        && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
        'schema refusal precedes mutex, IDPAG and INSERT: '.$fault);
}
foreach(['prepareFailureSql','executeFailureSql','fetchFailureSql'] as $fault){
    $db=new Uc020bPendingWriterFakeDb();$db->$fault='information_schema.COLUMNS';
    err(503,fn()=>writer($db)->submit(post()),'metadata read failure is technical and creates no typed row: '.$fault);
    check($db->inserts===0 && !array_filter($db->queries,fn($sql)=>str_contains($sql,'GET_LOCK(')),
        'metadata failure refuses before mutex: '.$fault);
}
echo 'UC020b pending WEB enrollment writer: '.$pass.' PASS / '.$fail.' FAIL'.PHP_EOL;
exit($fail>0?1:0);
