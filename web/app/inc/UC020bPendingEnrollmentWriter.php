<?php

declare(strict_types=1);
require_once __DIR__ . '/WebRuntimeSecrets.php';
require_once __DIR__ . '/../PrismaWebLayout.php';


require_once PrismaWebLayout::path('inc/Uc107EnrollmentMutex.php');
if (!class_exists('Cur010PdoEditionLease', false)) require_once __DIR__.'/Cur010PdoEditionLease.php';
require_once PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php');
require_once PrismaWebLayout::path('inc/UC020bPendingSelectionGuard.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentDocumentInput.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentSchemaGuard.php');
require_once PrismaWebLayout::path('inc/UC020bPendingCatalogPolicy.php');
require_once PrismaWebLayout::path('inc/PostalAddressValidation.php');

/**
 * UC-020b dedicated WEB pending enrollment writer (NEVER a checkout).
 * Only callable under the explicit DEV admission switch. The requestable
 * categories 5–8 reuse the original WEB tariff scope (TOTS) by default; a
 * narrower private catalog may override it, but every request must still
 * pass the unique active price lookup. A canonical IDPAG is reserved;
 * no fiscal/payment intent, SMTP, capacity claim or Moodle
 * entitlement is ever created. The resulting WEB row must be staged in SIF
 * separately before a per-case document may be requested or reviewed.
 */
final class UC020bPendingEnrollmentWriter
{
    /** @var array<int,array<string,true>> */
    private array $approvedRequestableProducts = [];
    // Optional private quarantine is absent until an operator has created it.
    private bool $orphanQuarantineInstalled = false;

    /** @param array<string,list<string>> $approvedRequestableProducts */
    public function __construct(private PDO $db, array $approvedRequestableProducts, private ?Closure $reserveIdpag=null)
    {
        if ($approvedRequestableProducts === []) {
            throw new RuntimeException('UC020B_PENDING_CATALOG_NOT_CONFIGURED', 503);
        }
        foreach ($approvedRequestableProducts as $type => $courses) {
            if (!in_array((string)$type,['5','6','7','8'],true) || !is_array($courses)
                || !array_is_list($courses) || $courses === []) {
                throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503);
            }
            $allowed = [];
            foreach ($courses as $course) {
                if (!is_string($course) || preg_match('/^[A-Z0-9_.:-]{1,10}$/D',$course)!==1) {
                    throw new RuntimeException('UC020B_PENDING_CATALOG_INVALID', 503);
                }
                $allowed[$course] = true;
            }
            $this->approvedRequestableProducts[(int)$type] = $allowed;
        }
    }

    public static function fromEnvironment(PDO $db): self
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || WebRuntimeSecrets::databaseValue('WEB_DB_NAME') !== (getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')
            || getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') !== '1') {
            throw new RuntimeException('UC020B_PENDING_NOT_ENABLED',503);
        }
        return new self($db,UC020bPendingCatalogPolicy::fromEnvironment(),static function():int {
            require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
            return (new ConnexioBBDDSTMT('SENSITIVE_ENROLLMENT'))->reserveIdPag();
        });
    }

    /**
     * @return array{status:'PENDING_SIF',id_insc:int,idempotency_reused:bool,
     *   payment_enabled:false,document_approved:false,place_reserved:false,
     *   sif_case_created:false,mail_sent:false}
     */
    public function submit(array $posted): array
    {
        if ($this->db->inTransaction()) throw new RuntimeException('UC020B_EXTERNAL_WEB_TRANSACTION',409);
        $type = $posted['tipusDescompte'] ?? null;
        if ((!is_string($type) && !is_int($type)) || !in_array((string)$type,['5','6','7','8'],true)) {
            throw new RuntimeException('UC020B_DOCUMENTARY_TYPE_REQUIRED',422);
        }
        $type = (int)$type;
        UC020bPendingSelectionGuard::assertCompatible($posted,$type);
        $fractionated=UC020bPendingSelectionGuard::installmentRequested($posted);
        $course=self::field($posted,'codiCurs',10,'/^[A-Z0-9_.:-]{1,10}$/D');
        // 'TOTS' follows the original descomptes.CURS scope. The later
        // authoritativeQuote still requires exactly one active tariff for
        // this course/ID_PREU/edition; wildcard is NOT an automatic right.
        if (!isset($this->approvedRequestableProducts[$type][$course])
            && !isset($this->approvedRequestableProducts[$type]['TOTS'])) {
            throw new RuntimeException('UC020B_DOCUMENTARY_RULE_NOT_APPROVED',503);
        }
        $year=self::field($posted,'any',4,'/^[0-9]{4}$/D');
        $edition=self::field($posted,'edicio',2,'/^[A-Z0-9]{1,2}$/D');
        // Preserve the original request/capability bytes. Only the academic
        // snapshot and existing coarse mutex use the validated canonical value.
        try {
            $student=Uc087EnrollmentDocumentInput::fromRequest($posted);
        } catch (InvalidArgumentException $error) {
            throw new RuntimeException('UC087_PENDING_DOCUMENT_INVALID',422,$error);
        }
        $dni=$student===null
            ? self::field($posted,'dni',10,'/^[A-Z0-9-]{4,10}$/D')
            : $student['number'];
        $first=self::field($posted,'nom',50);
        $last=self::field($posted,'cog',50);
        // Older capability payloads may only replay existing receipts.
        $postalAddress=null;
        if (array_key_exists('paisDomicili',$posted)) {
            try {
                $postalAddress=PostalAddressValidation::validate($posted['paisDomicili'],$posted['codiPostal']??null,$posted['poblacio']??null);
            } catch (InvalidArgumentException $error) {
                throw new RuntimeException('UC020B_PENDING_ADDRESS_INVALID',422,$error);
            }
        }
        $city=$postalAddress===null?self::field($posted,'poblacio',50):$postalAddress['city'];
        $email=strtolower(self::field($posted,'email',80));
        if (filter_var($email,FILTER_VALIDATE_EMAIL)===false || strpbrk($email,"\r\n")!==false) {
            throw new RuntimeException('UC020B_ENROLLMENT_EMAIL_INVALID',422);
        }
        $telephone=self::field($posted,'telf',9,'/^[0-9]{6,9}$/D');
        // New UC020b applications must preserve the original WEB enrollment
        // form fields; historical replays may have been written before this
        // extension and must remain recoverable without duplicating rows.
        $details=self::legacyFormDetails($posted,$postalAddress);
        $requestToken=self::field($posted,'requestToken',64,'/^[a-f0-9]{64}$/D',false);
        if (preg_match('/^0{64}$/D',$requestToken))throw new RuntimeException('UC020B_INVALID_REQUEST_CAPABILITY',422);
        $requestHash=hash('sha256',$requestToken);
        // Use EXACTLY the academic mutex name of the normal UC-107 writer so
        // a competing ordinary enrollment cannot slip between duplicate test
        // and the pending INSERT. GET_LOCK belongs to this PDO connection.
        $identity=Uc107EnrollmentMutex::normalize(['dni'=>$dni,'curs'=>$course,'any'=>$year,'mes'=>$edition]);
        $schema=$this->one('SELECT DATABASE() AS schema_name',[]);
        if (($schema['schema_name']??null)!==(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev'))throw new RuntimeException('UC020B_WRONG_WEB_SCHEMA',503);
        // Postal schema is required before taking a lock or allocating IDPAG.
        $this->assertPostalSchema();
        if ($student!==null) {
            // Read-only deployment-order guard, before mutex/allocator/INSERT.
            // Historical proof-only replay uses the separate old0/new2 probe.
            $this->assertTypedDocumentSchema();
            $documentColumns=',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT';
        } else {
            $legacyReceipts=$this->all('SELECT * FROM uc020b_pending_enrollment_request WHERE REQUEST_HASH=? LIMIT 2',[$requestHash]);
            if (count($legacyReceipts)>1)throw new RuntimeException('UC020B_DUPLICATE_REQUEST_RECEIPT',409);
            if (count($legacyReceipts)!==1) {
                throw new RuntimeException('UC087_PENDING_DOCUMENT_FIELDS_REQUIRED',422);
            }
            // Eligibility is not proof: the original journal/row/fingerprint
            // are re-read and verified under the unchanged academic mutex.
            $documentColumns=$this->legacyDocumentColumnSuffix();
        }
        $lock=Uc107EnrollmentMutex::lockName($identity,(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev'));
        $locked=$this->one('SELECT GET_LOCK(?,5) AS acquired',[$lock]);
        if ((int)($locked['acquired']??0)!==1)throw new RuntimeException('UC020B_ACADEMIC_LOCK_BUSY',409);
        $primary=null;
        $editionLease=null;
        try {
            $editionLease=Cur010PdoEditionLease::forEdition($this->db,['ANY'=>$year,'MES'=>$edition,'CURS'=>$course]);
            $this->assertNamedLock($lock);
            $this->assertTransactionalSchema();
            if ($this->db->beginTransaction()!==true)throw new RuntimeException('UC020B_WEB_BEGIN_UNAVAILABLE',503);
            try {
                // No client supplied amount may enter the financial snapshot.
                $quote=$this->authoritativeQuote($course,(int)$year,$edition,$type,$posted);
                $fingerprintFor=static function(int $idpag)use($lock,$requestHash,$course,$year,$edition,$type,$quote,$student,$fractionated):string {
                    $snapshot=[
                        'academic_lock'=>$lock,'request_hash'=>$requestHash,'course'=>$course,
                        'year'=>(int)$year,'edition'=>$edition,'type'=>$type,
                        'gross'=>$quote['gross'],'net'=>$quote['net'],'idpag'=>$idpag,
                    ];
                    // Keep the old no-installment fingerprint byte-identical.
                    if ($fractionated===1) $snapshot['fractionated']=1;
                    if ($student!==null) {
                        $snapshot['academic_document']=[
                            'number'=>$student['number'],'type'=>$student['type'],'country'=>$student['country'],
                        ];
                    }
                    return hash('sha256',json_encode($snapshot,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
                };
                $receipts=$this->all('SELECT * FROM uc020b_pending_enrollment_request WHERE REQUEST_HASH=? FOR UPDATE',[$requestHash]);
                if (count($receipts)>1)throw new RuntimeException('UC020B_DUPLICATE_REQUEST_RECEIPT',409);
                if (count($receipts)===1) {
                    $saved=$receipts[0];
                    $id=(int)($saved['ID_INSC']??0);
                    $actual=$this->all('SELECT ID,DNI,CURS,ANY,MES,NOM,COGNOMS,CORREU,POBLACIO,TELEFON,IDPAG,PAGAMENT,TIPUS_DESC,VALID_DESC,A_PAGAR,'
                        .'ADRECA,Codi_Postal,PERFIL,TITULACIO,COMENTARIS,FRACCIONAT,INSC_MAILING,PERENNE,CONEGUT'
                         .',PAIS_DOMICILI'.$documentColumns.' FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id]);
                    if ($id<1 || count($actual)!==1
                        || ($saved['ACADEMIC_KEY']??null)!==$lock
                        || ($saved['QUOTE_FINGERPRINT']??null)!==$fingerprintFor((int)($actual[0]['IDPAG']??0))
                        || (int)($saved['DISCOUNT_TYPE']??0)!==$type
                        || (($actual[0]['PAIS_DOMICILI']??null) !== null
                            && ($postalAddress===null || $actual[0]['PAIS_DOMICILI']!==$postalAddress['country']
                                || (string)$actual[0]['Codi_Postal']!==$postalAddress['postal']))
                        || (($actual[0]['PAIS_DOMICILI']??null) === null && $postalAddress!==null && $postalAddress['country']!=='ES')
                        || !$this->samePending($actual[0],$identity,$type,$quote['net'],$first,$last,$email,$city,$telephone,$student,$documentColumns!=='',$details,$fractionated)) {
                        throw new RuntimeException('UC020B_PENDING_REQUEST_RECONCILIATION_REQUIRED',409);
                    }
                    $this->commitConfirmed();
                    return self::result($id,true,(int)$actual[0]['IDPAG']);
                }
                // An unclassified request can recover only its original
                // committed pending receipt, never create another enrollment.
                if ($student===null)throw new RuntimeException('UC087_PENDING_DOCUMENT_FIELDS_REQUIRED',422);
                $editionLease?->assertClear();
                // Never turn the original capability of a quarantined orphan
                // into a different registration. Only a NEW request token
                // may create a new WEB row after the operator's reconciliation.
                if ($this->orphanQuarantineInstalled) {
                    $archived=$this->all(
                        'SELECT ID_INSC FROM uc020b_orphan_receipt_quarantine WHERE REQUEST_HASH=? LIMIT 2 FOR UPDATE',
                        [$requestHash]
                    );
                    if ($archived!==[]) {
                        throw new RuntimeException('UC020B_PENDING_ARCHIVED_REQUEST_CONFLICT',409);
                    }
                }
                // The same academic lock is used by every normal UC-107 course writer.
                $existing=$this->all("SELECT ID FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=? "
                    ."AND (`INSC CURS`='0' OR `INSC CURS`='1') LIMIT 2 FOR UPDATE",
                    [$identity['dni'],$identity['curs'],$identity['any'],$identity['mes']]);
                if ($existing!==[])throw new RuntimeException('UC020B_ENROLLMENT_ALREADY_EXISTS',409);
                // The canonical academic receipt is independently UNIQUE.
                // Old WEB rows can have historic status values outside 0/1;
                // the ordinary enrollment SELECT alone cannot prove absence.
                // Under the same named academic lock, inspect the immutable
                // receipt BEFORE allocating a new IDPAG or inserting a row.
                $academicReceipts=$this->all(
                    'SELECT REQUEST_HASH FROM uc020b_pending_enrollment_request WHERE ACADEMIC_KEY=? LIMIT 2 FOR UPDATE',
                    [$lock]
                );
                if ($academicReceipts!==[]) {
                    throw new RuntimeException('UC020B_PENDING_ACADEMIC_RECEIPT_CONFLICT',409);
                }
                if ($postalAddress===null) throw new RuntimeException('UC020B_PENDING_ADDRESS_REQUIRED',422);
                if ($this->reserveIdpag===null)throw new RuntimeException('UC020B_CANONICAL_IDPAG_ALLOCATOR_MISSING',503);
                $idpag=($this->reserveIdpag)();
                if (!is_int($idpag)||$idpag<1||$idpag>2147483647)throw new RuntimeException('UC020B_IDPAG_RESERVATION_INVALID',503);
                $fingerprint=$fingerprintFor($idpag);
                if ($details===null) {
                    // Old minimal payload is recovery-only, not a new enrollment.
                    throw new RuntimeException('UC020B_PENDING_ORIGINAL_FIELDS_REQUIRED',422);
                }
                // Column names are fixed constants, never derived from POST.
                // Retain the full original WEB enrollment facts alongside the
                // pending state without granting a payment/Moodle entitlement.
                $columns=['ANY','MES','CURS','NOM','COGNOMS','CORREU','DNI',
                    'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','ADRECA','Codi_Postal',
                    'PAIS_DOMICILI','POBLACIO','PERFIL','TITULACIO','TELEFON','OBSERVACIONS',
                    'COMENTARIS','FRACCIONAT','INSC_MAILING','A_PAGAR','USUARI',
                    'IDPAG','PAGAMENT','PERENNE','CONEGUT','TIPUS_DESC','VALID_DESC'];
                $values=[(int)$year,$edition,$course,$first,$last,$email,$dni,
                    $student['type'],$student['country'],$details['ADRECA'],$details['Codi_Postal'],
                    $postalAddress['country'],$city,$details['PERFIL'],$details['TITULACIO'],$telephone,$details['OBSERVACIONS'],
                    $details['COMENTARIS'],$fractionated,$details['INSC_MAILING'],$quote['net'],0,
                    $idpag,'0.00','X',$details['CONEGUT'],$type,0];
                try {
                    $insert=$this->db->prepare(
                        'INSERT INTO inscripcions (DATA_INSC,'.implode(',',$columns).') '
                        .'VALUES (UTC_TIMESTAMP(),'.implode(',',array_fill(0,count($columns),'?')).')'
                    );
                    if ($insert===false || $insert->execute($values)!==true || $insert->rowCount()!==1) {
                        throw new RuntimeException('UC020B_PENDING_INSERT_FAILED',503);
                    }
                } catch (PDOException $dbError) {
                    // A 1062 is a UNIQUE conflict, not infrastructure downtime.
                    // Never retry another INSERT/IDPAG or include the raw duplicate
                    // value (potentially identifying) in the public or private log.
                    throw self::classifyWriteFailure($dbError,'ENROLLMENT');
                }
                $id=(int) $this->db->lastInsertId();
                if ($id<=0)throw new RuntimeException('UC020B_PENDING_INSERT_ID_UNAVAILABLE',503);
                try {
                    $stmt=$this->db->prepare('INSERT INTO uc020b_pending_enrollment_request '
                        .'(REQUEST_HASH,ACADEMIC_KEY,ID_INSC,QUOTE_FINGERPRINT,DISCOUNT_TYPE,GROSS_AMOUNT,NET_AMOUNT,CREATED_AT) '
                        .'VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())');
                    if ($stmt===false || $stmt->execute([
                        $requestHash,$lock,$id,$fingerprint,$type,$quote['gross'],$quote['net']
                    ])!==true || $stmt->rowCount()!==1) {
                        throw new RuntimeException('UC020B_PENDING_RECEIPT_INSERT_FAILED',503);
                    }
                } catch (PDOException $dbError) {
                    throw self::classifyWriteFailure($dbError,'RECEIPT');
                }
                $this->assertNamedLock($lock);
                $this->commitConfirmed();
                return self::result($id,false,$idpag);
            }catch (Throwable $e) {
                try {
                    if ($this->db->inTransaction() && $this->db->rollBack()!==true) {
                        throw new RuntimeException('UC020B_WEB_ROLLBACK_UNCERTAIN',409);
                    }
                }catch(Throwable $rollbackError){
                    throw new RuntimeException('UC020B_WEB_ROLLBACK_UNCERTAIN',409,$e);
                }
                if (!in_array((int)$e->getCode(),[409,422,503],true)) {
                    throw new RuntimeException('UC020B_PENDING_DATABASE_UNAVAILABLE',503,$e);
                }
                throw $e;
            }
        }catch(Throwable $e){$primary=$e;throw $e;}
        finally {
            try { $editionLease?->release(); } finally {
            try {$released=$this->one('SELECT RELEASE_LOCK(?) AS released',[$lock]);}
            catch(Throwable $releaseError){throw new RuntimeException('UC020B_ACADEMIC_LOCK_RELEASE_UNCERTAIN',409,$primary??$releaseError);}
            if ((int)($released['released']??0)!==1) {
                throw new RuntimeException('UC020B_ACADEMIC_LOCK_RELEASE_UNCERTAIN',409,$primary);
            }
            }
        }
    }

    /**
     * Classify only a confirmed MySQL duplicate key from either WRITE.
     * The existing outer diagnostic logs this enum and PDO_MYSQL_1062 under
     * one opaque reference; no raw SQL exception or duplicate value is logged.
     * The transaction still rolls back and the same request needs review.
     */
    private static function classifyWriteFailure(PDOException $error,string $phase): Throwable
    {
        if ((int)($error->errorInfo[1]??0)!==1062) return $error;
        $detail=$error->errorInfo[2]??null;
        $key='UNKNOWN_KEY';
        if (is_string($detail)
            && preg_match("~for key\\s+['\x22`]?([A-Za-z0-9_.]{1,128})['\x22`]?~i", $detail, $matches)===1) {
            $index=strtolower(substr(strrchr('.'.$matches[1],'.'),1));
            if ($phase==='RECEIPT') {
                $key=match($index) {
                    'primary'=>'REQUEST_HASH',
                    'uq_uc020b_pending_academic'=>'ACADEMIC_KEY',
                    'uq_uc020b_pending_insc'=>'ID_INSC',
                    default=>'OTHER_UNIQUE',
                };
            } else {
                $key=$index==='primary'?'PRIMARY_ID':
                    (str_contains($index,'idpag')?'IDPAG':'OTHER_UNIQUE');
            }
        }
        return new RuntimeException('UC020B_PENDING_'.$phase.'_DUPLICATE_'.$key,409,$error);
    }

    private function authoritativeQuote(string $course,int $year,string $edition,int $type,array $posted):array
    {
        $rows=$this->all('SELECT TITOL,TIPUS_CURS FROM informacio WHERE CODI_CURS=? AND ESTAT=1 LIMIT 2',[$course]);
        if (count($rows)!==1 || ($rows[0]['TIPUS_CURS']??'')==='S')throw new RuntimeException('UC020B_UNSUPPORTED_COURSE',409);
        $courses=$this->all('SELECT ID_PREU,HORES FROM curs WHERE CURS=? AND ANY=? AND MES=? LIMIT 2',[$course,$year,$edition]);
        if (count($courses)!==1)throw new RuntimeException('UC020B_COURSE_EDITION_UNAVAILABLE',409);
        $priceId=(int)($courses[0]['ID_PREU']??0);
        $hours=(string)($courses[0]['HORES']??'');
        if($priceId<=0||$hours==='')throw new RuntimeException('UC020B_INVALID_COURSE_PRICE_SCOPE',409);
        $prices=$this->all('SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=CURRENT_TIMESTAMP '
            .'AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2',[$priceId]);
        $reduced=$this->all("SELECT PREU FROM descomptes WHERE ID_PREU=? AND TIPUS=? "
            ."AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) "
            ."AND (CURS='TOTS' OR CURS=? OR CURS=?) AND (MES='TOTS' OR MES=?) LIMIT 2",
            [$priceId,$type,$course,$hours,$edition]);
        if (count($prices)!==1||count($reduced)!==1)throw new RuntimeException('UC020B_PRICE_IS_NOT_UNIQUE',409);
        $base=CourseRegistrationPriceGuard::cents((string)$prices[0]['IMPORT']);
        $net=CourseRegistrationPriceGuard::cents((string)$reduced[0]['PREU']);
        if ($base<=0||$net<=0||$net>=$base)throw new RuntimeException('UC020B_PROVISIONAL_PRICE_INVALID',409);
        if (CourseRegistrationPriceGuard::cents($posted['preuCar']??null)!==$base
            || CourseRegistrationPriceGuard::cents($posted['preuDescompte']??null)!==$net) {
            throw new RuntimeException('UC020B_PRICE_CHANGED_RECONFIRM',409);
        }
        return ['gross'=>CourseRegistrationPriceGuard::amount($base),'net'=>CourseRegistrationPriceGuard::amount($net)];
    }

    private function legacyDocumentColumnSuffix(): string
    {
        // Old0/new2 layouts are optional only for a proven historical receipt.
        $stmt=$this->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS "
            ."WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' "
            ."AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')",[]);
        try {
            $this->assertDocumentMetadataReadState($stmt);
            $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            $this->assertDocumentMetadataReadState($stmt);
        } catch (PDOException $error) {
            throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503,$error);
        } finally {
            try {$closed=$stmt->closeCursor();}
            catch (PDOException $error) {
                throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503,$error);
            }
        }
        if ($closed!==true || !is_array($rows))throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503);
        if ($rows===[])return '';
        $names=[];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['COLUMN_NAME']??null)) {
                throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503);
            }
            $names[]=$row['COLUMN_NAME'];
        }
        sort($names);
        if ($names!==['PAIS_EMISSOR_DOCUMENT','TIPUS_DOCUMENT']) {
            throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503);
        }
        return ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT';
    }

    private function assertDocumentMetadataReadState(PDOStatement $stmt): void
    {
        $info=$stmt->errorInfo();
        if ($stmt->errorCode()!=='00000' || !is_array($info) || ($info[0]??null)!=='00000'
            || !in_array($info[1]??null,[null,0,'0'],true)
            || !in_array($info[2]??null,[null,''],true)) {
            throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503);
        }
    }

    private function assertPostalSchema(): void
    {
        $rows=$this->all("SELECT UPPER(COLUMN_NAME) AS col, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, CHARACTER_SET_NAME, IS_NULLABLE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND UPPER(COLUMN_NAME) IN ('CODI_POSTAL','POBLACIO','PAIS_DOMICILI')",[]);
        $ready=[];
        foreach ($rows as $row) {
            $name=$row['col'];
            $length=(int)$row['CHARACTER_MAXIMUM_LENGTH'];
            if (stripos((string)$row['EXTRA'],'GENERATED')!==false) continue;
            if ($name==='CODI_POSTAL' && $row['DATA_TYPE']==='varchar' && $length>=50) $ready[$name]=true;
            if ($name==='POBLACIO' && $row['DATA_TYPE']==='varchar' && $length>=150 && $row['CHARACTER_SET_NAME']==='utf8mb4') $ready[$name]=true;
            if ($name==='PAIS_DOMICILI' && $row['DATA_TYPE']==='char' && $length===2 && $row['IS_NULLABLE']==='YES') $ready[$name]=true;
        }
        if (count($ready)!==3) throw new RuntimeException('UC020B_PENDING_ADDRESS_SCHEMA_REQUIRED',503);
    }

    private function assertTypedDocumentSchema(): void
    {
        $rows=$this->all("SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA "
            ."FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' "
            ."AND COLUMN_NAME IN ('DNI','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')",[]);
        $columns=[];
        foreach ($rows as $row) {
            $name=$row['COLUMN_NAME']??null;
            if (!is_string($name) || isset($columns[$name])) {
                throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503);
            }
            $length=$row['CHARACTER_MAXIMUM_LENGTH']??null;
            $columns[$name]=[
                'type'=>strtolower((string)($row['DATA_TYPE']??'')),
                'length'=>is_numeric($length)?(int)$length:0,
                'nullable'=>$row['IS_NULLABLE']??null,'extra'=>$row['EXTRA']??null,
            ];
        }
        try {
            if (count($columns)!==3)throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE');
            Uc087EnrollmentSchemaGuard::assertColumns($columns);
        } catch (RuntimeException $error) {
            throw new RuntimeException('UC087_PENDING_DOCUMENT_SCHEMA_UNAVAILABLE',503,$error);
        }
    }

    private function assertTransactionalSchema(): void
    {
        $rows=$this->all("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES "
            ."WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN "
            ."('inscripcions','uc020b_pending_enrollment_request','uc020b_orphan_receipt_quarantine')",[]);
        $names=[];
        foreach($rows as $row) {
            $table=$row['TABLE_NAME']??null;
            if (!is_string($table) || isset($names[$table])) {
                throw new RuntimeException('UC020B_PENDING_INNODB_NOT_READY',503);
            }
            $names[$table]=strtoupper((string)($row['ENGINE']??''));
        }
        if (!in_array(count($names),[2,3],true)
            || ($names['inscripcions']??null)!=='INNODB'
            || ($names['uc020b_pending_enrollment_request']??null)!=='INNODB'
            || (isset($names['uc020b_orphan_receipt_quarantine'])
                && $names['uc020b_orphan_receipt_quarantine']!=='INNODB')) {
            throw new RuntimeException('UC020B_PENDING_INNODB_NOT_READY',503);
        }
        $this->orphanQuarantineInstalled=isset($names['uc020b_orphan_receipt_quarantine']);
    }

    private function assertNamedLock(string $lock): void
    {
        $row=$this->one('SELECT COALESCE(IS_USED_LOCK(?),0)=CONNECTION_ID() AS owned',[$lock]);
        if((int)($row['owned']??0)!==1)throw new RuntimeException('UC020B_ACADEMIC_LOCK_LOST',409);
    }

    private function samePending(array $row,array $key,int $type,string $net,string $first,string $last,string $email,string $city,string $telephone,?array $student,bool $hasDocumentColumns,?array $details,int $fractionated): bool
    {
        try {
            $amount=CourseRegistrationPriceGuard::cents((string)($row['A_PAGAR']??null));
            $paid=CourseRegistrationPriceGuard::cents((string)($row['PAGAMENT']??null));
        }
        catch (Throwable $e) {return false;}
        // Older committed UC020b receipts did not persist the original WEB
        // registration extras. Do not rewrite those rows on a recovery retry.
        $isNewLayout=($row['PAIS_DOMICILI']??null)!==null || ((string)($row['ADRECA']??'')!=='' && (string)($row['Codi_Postal']??'')!=='');
        if ($isNewLayout) {
            if ($details===null) return false;
            foreach (['ADRECA','Codi_Postal','PERFIL','TITULACIO','COMENTARIS',
                'INSC_MAILING','CONEGUT'] as $column) {
                if ((string)($row[$column]??'')!==(string)$details[$column]) return false;
            }
            if ((int)($row['FRACCIONAT']??-1)!==$fractionated || (string)($row['PERENNE']??'')!=='X') {
                return false;
            }
        }
        return (int)($row['ID']??0)>0
            && (string)($row['DNI']??'')===$key['dni']
            && ($student===null
                ? ($hasDocumentColumns
                    ? (array_key_exists('TIPUS_DOCUMENT',$row) && array_key_exists('PAIS_EMISSOR_DOCUMENT',$row)
                        && $row['TIPUS_DOCUMENT']===null && $row['PAIS_EMISSOR_DOCUMENT']===null)
                    : (!array_key_exists('TIPUS_DOCUMENT',$row) && !array_key_exists('PAIS_EMISSOR_DOCUMENT',$row)))
                : (($row['TIPUS_DOCUMENT']??null)===$student['type']
                    && ($row['PAIS_EMISSOR_DOCUMENT']??null)===$student['country']))
            && (string)($row['CURS']??'')===$key['curs']
            && (int)($row['ANY']??0)===$key['any']
            && (string)($row['MES']??'')===$key['mes']
            && (string)($row['NOM']??'')===$first
            && (string)($row['COGNOMS']??'')===$last
            && strtolower((string)($row['CORREU']??''))===$email
            && (string)($row['POBLACIO']??'')===$city
            && (string)($row['TELEFON']??'')===$telephone
            && (int)($row['TIPUS_DESC']??0)===$type
            && (int)($row['VALID_DESC']??-1)===0
            && (int)($row['IDPAG']??0)>0
            && $paid===0
            && $amount===CourseRegistrationPriceGuard::cents($net);
    }

    /**
     * Preserve the fields sent by the original WEB form; discount and price
     * claims remain validated by UC020bPendingSelectionGuard/authoritativeQuote.
     * For old request-token replays, all-new-fields-absent returns null.
     *
     * @return array<string,string>|null
     */
    private static function legacyFormDetails(array $posted, ?array $postalAddress): ?array
    {
        $required=['adreca','codiPostal','perfil','titulacio','conegut','mailing'];
        $present=0;
        foreach ($required as $name) {
            if (array_key_exists($name,$posted)) ++$present;
        }
        if ($present===0) return null;
        if ($present!==count($required)) {
            throw new RuntimeException('UC020B_PENDING_ORIGINAL_FIELDS_REQUIRED',422);
        }
        $street=self::field($posted,'adreca',100,null,false);
        $postcode=$postalAddress===null?self::field($posted,'codiPostal',10,'/^[A-Za-z0-9 -]{3,10}$/D',false):$postalAddress['postal'];
        $profile=self::field($posted,'perfil',100,null,false);
        $profileOther=self::optionalFormField($posted,'perfilAltres',100);
        if ($profileOther!=='') $profile.=': '.$profileOther;
        $qualification=self::field($posted,'titulacio',100,null,false);
        foreach (['titulacioAltres','titulacioSecundaria','titulacioEstudiant'] as $field) {
            $extra=self::optionalFormField($posted,$field,100);
            if ($extra!=='') {
                $qualification.=', '.$extra;
            }
        }
        $also=self::optionalFormField($posted,'tbTitulacio',100);
        if ($also!=='') $qualification.=', També tinc la titulació de: '.$also;
        if (strlen($profile)>200 || strlen($qualification)>200) {
            throw new RuntimeException('UC020B_PENDING_ORIGINAL_FIELDS_INVALID',422);
        }
        $known=self::field($posted,'conegut',180,null,false);
        $comments=self::optionalFormField($posted,'comentaris',1000);
        $mailing=strtolower(self::field($posted,'mailing',15,null,false));
        if (!in_array($mailing,['registred','yes','no'],true)) {
            throw new RuntimeException('UC020B_PENDING_ORIGINAL_FIELDS_INVALID',422);
        }
        $type=(int)$posted['tipusDescompte'];
        $observation=match ($type) {
            5=>'Carnet de discapacitat',
            6=>'Carnet de familia nombrosa',
            7=>'Carnet de familia monoparental',
            default=>'',
        };
        return ['ADRECA'=>$street,'Codi_Postal'=>$postcode,'PERFIL'=>$profile,
            'TITULACIO'=>$qualification,'COMENTARIS'=>$comments,
            'INSC_MAILING'=>match ($mailing) {'registred'=>'X','yes'=>'1',default=>'0'},
            'CONEGUT'=>$known,'OBSERVACIONS'=>$observation];
    }

    private static function optionalFormField(array $posted,string $name,int $max): string
    {
        if (!array_key_exists($name,$posted) || $posted[$name]==='') return '';
        if (!is_string($posted[$name]) && !is_int($posted[$name])) {
            throw new RuntimeException('UC020B_PENDING_ORIGINAL_FIELDS_INVALID',422);
        }
        $value=trim((string)$posted[$name]);
        if (strlen($value)>$max || strpbrk($value,"\x00\r\n")!==false) {
            throw new RuntimeException('UC020B_PENDING_ORIGINAL_FIELDS_INVALID',422);
        }
        return $value;
    }

    private static function field(array $post,string $name,int $max,?string $pattern=null,bool $uppercase=true):string
    {
        $raw=$post[$name]??null;
        if(!is_string($raw)&&!is_int($raw))throw new RuntimeException('UC020B_PENDING_FIELD_INVALID',422);
        $value=trim((string)$raw);
        if($uppercase)$value=strtoupper($value);
        if($value===''||strlen($value)>$max||strpbrk($value,"\x00\r\n")!==false
            || ($pattern!==null&&preg_match($pattern,$value)!==1)) {
            throw new RuntimeException('UC020B_PENDING_FIELD_INVALID',422);
        }
        return $value;
    }
    private function one(string $sql,array $args):?array
    {
        $stmt=$this->query($sql,$args);
        try {
            $row=$stmt->fetch(PDO::FETCH_ASSOC);
            if ($row!==false && !is_array($row))throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503);
            $this->assertReadState($stmt);
            return $row===false?null:$row;
        }catch(PDOException $e){throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503,$e);}
    }
    private function all(string $sql,array $args):array
    {
        $stmt=$this->query($sql,$args);
        try {
            $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!is_array($rows))throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503);
            $this->assertReadState($stmt);
            return $rows;
        }catch(PDOException $e){throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503,$e);}
    }
    private function query(string $sql,array $args):PDOStatement
    {
        try {
            $stmt=$this->db->prepare($sql);
            if($stmt===false||$stmt->execute($args)!==true)throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503);
            return $stmt;
        }catch(PDOException $e){throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503,$e);}
    }
    private function assertReadState(PDOStatement $stmt):void
    {
        // A successful execute does not establish that fetch/fetchAll succeeded.
        // In particular a failed duplicate/idempotency read must never create
        // a new enrollment. Unknown SQLSTATE is not proof of an empty result.
        if (!in_array($stmt->errorCode(),['00000','02000'],true)) {
            throw new RuntimeException('UC020B_PENDING_WEB_QUERY_FAILED',503);
        }
    }
    private function commitConfirmed():void
    {
        try {
            if ($this->db->commit()!==true)throw new RuntimeException('UC020B_WEB_COMMIT_UNCERTAIN',409);
        }catch(Throwable $e){
            // The server may have committed before the connection failed.
            // Reconcile the SAME request/receipt; never classify this as a
            // pre-write outage or tell the caller a fresh request is safe.
            throw new RuntimeException('UC020B_WEB_COMMIT_UNCERTAIN',409,$e);
        }
    }
    private static function result(int $id,bool $reused,int $idpag):array
    {
        return ['status'=>'PENDING_SIF','id_insc'=>$id,'idpag'=>$idpag,'idempotency_reused'=>$reused,
            'payment_enabled'=>false,'document_approved'=>false,'place_reserved'=>false,
            'sif_case_created'=>false,'mail_sent'=>false];
    }
}
