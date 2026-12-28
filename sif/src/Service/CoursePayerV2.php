<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;

final class CoursePayerV2
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV')==='development' && getenv('SIF_PAYER_V2_DEV')==='1'
            && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')==='1';
    }

    private static function config(): array
    {
        $file=dirname(__DIR__,2).'/private/course-payer-providers.php';
        if (!self::enabled() || getenv('SIF_PAYER_V2_WRITE_DEV')!=='1' || !is_file($file)) return [];
        $providers=require $file;
        if (!is_array($providers)) return [];
        if (($providers['use_dev_smtp']??false)===true && (isset($providers['deliver']) || ($providers['use_terms_transport']??false)===true)) {
            throw new \LogicException('Ambiguous payer mail transport');
        }
        unset($providers['native_debt'],$providers['native_rotation'],$providers['directory_receipt']);
        $providers=self::receiptOnlyProviders($providers);
        if (CoursePayerEvents::enabled()) {
            if (($providers['authorize']??null) instanceof \Closure
                && (!array_key_exists('mandate',$providers)||$providers['mandate'] instanceof \Closure)
                && !isset($providers['assign']) && !isset($providers['assign_receipt'])) {
                $providers['native_debt']=true;
            }
            if (CoursePayerEvents::canRotate() && !isset($providers['rotate']) && !isset($providers['link'])) {
                $providers['rotate']=static function(PDO $db,string $actor,array $cmd,string $uuid):bool {
                    CoursePayerEvents::rotate($db,$cmd,$actor,$uuid);
                    return true;
                };
                $providers['native_rotation']=true;
            }
        }
        // Exactly one writer. Keep the existing private assignment contract available.
        if (isset($providers['assign_receipt']) && isset($providers['assign'])) throw new \LogicException('Ambiguous assignment writer');
        if (($providers['directory']??null) instanceof \IntranetPayerDirectory) {
            $directory=$providers['directory'];
            $providers['directory_create']=$directory->canCreate();
            unset($providers['directory']);
            if (getenv('INTRA_PAYER_DIRECTORY_WRITE_DEV')==='1') {
                $providers['directory']=\Closure::fromCallable($directory);
                $providers['directory_receipt']=\Closure::fromCallable([$directory,'confirmedReceipt']);
            }
        }
        // Reuse the terms transport only when the private composition explicitly opts in.
        if (($providers['use_terms_transport']??false)===true && !isset($providers['deliver'])
            && getenv('SIF_COURSE_TERMS_MAIL_DEV')==='1') {
            $terms=(static fn()=>require dirname(__DIR__,2).'/config/course-terms.php')();
            if (($terms['deliver']??null) instanceof \Closure) $providers['deliver']=self::transport($terms['deliver']);
        }
        return $providers;
    }

    /** The manager never disposes of a receipt or selects a destination.
     * Reuse the canonical receipt-only composition when this is the only
     * independent evidence source supplied; never manufacture consent.
     */
    public static function receiptOnlyProviders(array $p):array
    {
        if (($p['ownership_receipt_approval']??null) instanceof \Closure
            && array_intersect(['ownership','ownership_receipt','ownership_course_change','ownership_receipt_only',
                'destination_consent','destination_consent_service'],array_keys($p))===[]) {
            $p['ownership_receipt_only']=true;
        }
        return $p;
    }

    public static function transport(\Closure $deliver): \Closure
    {
        return static function(string $key,string $to,string $subject,string $text) use ($deliver): ?string {
            if (!preg_match('/^[0-9a-f]{32}$/D',$key)||!filter_var($to,FILTER_VALIDATE_EMAIL)
                ||trim($subject)===''||preg_match('/[\r\n]/',$subject)||trim($text)===''
                ||str_contains($text,'[ENLLAC_PAY]')) throw new \DomainException('Invalid dispatch');
            $digest=hash('sha256','course-payer-v2:'.$key);
            $receipt=$deliver(['key'=>$digest,'to'=>$to,'subject'=>$subject,'text'=>$text]);
            return is_string($receipt)&&hash_equals($digest,$receipt)?$key:null;
        };
    }

    public static function ready(): bool
    {
        $providers=self::config();
        return CourseTermsFundEvidence::supported($providers) && getenv('SIF_COURSE_TERMS_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && class_exists(PendingRefundCases::class)
            && class_exists(\Prisma\Sif\Domain\TransitionalEnrollmentFundAvailability::class)
            && ($providers['authorize']??null) instanceof \Closure;
    }

    private static function query(PDO $db,string $sql,array $args): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        if (!$stmt || !$stmt->execute($args)) throw SifException::unavailable('Payer storage unavailable');
        return $stmt;
    }

    public static function profile(PDO $db,int $id,int $order,string $uuid): ?array
    {
        if (!self::enabled() || $uuid==='') return null;
        $row=self::query($db,'SELECT profile_json FROM course_payer_v2
            WHERE enrollment_id=? AND idpag=? AND authorization_uuid=?',[$id,$order,$uuid])->fetchColumn();
        if ($row===false) return null;
        $profile=json_decode($row,true,8,JSON_THROW_ON_ERROR);
        unset($profile['_assignment_digest']);
        return $profile;
    }

    public static function deliveryState(PDO $db,int $id,int $order,string $uuid): array
    {
        if (!self::enabled() || $uuid==='') return [];
        $row=self::query($db,'SELECT directory_state,mail_state,
            COALESCE(JSON_CONTAINS_PATH(mail_json,\'one\',\'$.qa_sha256\'),0) AS qa FROM course_payer_v2
            WHERE enrollment_id=? AND idpag=? AND authorization_uuid=?',[$id,$order,$uuid])->fetch(PDO::FETCH_ASSOC);
        return $row?:[];
    }

    /** Administrative receipts only, never payment vouchers or invoice PDFs. */
    public static function receiptHistory(PDO $db,int $id,int $order):array
    {
        if (!self::enabled()||$id<=0||$order<=0) return [];
        return self::query($db,'SELECT request_key,authorization_uuid,actor,created_at,pending_cents,mail_state,directory_state
            FROM course_payer_v2 WHERE enrollment_id=? AND idpag=?
            ORDER BY created_at DESC,request_key DESC LIMIT 20',[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function billing(array $profile,string $email): ?array
    {
        if (($profile['invoice']??null)!==true) return null;
        if (strtolower($profile['email'])!==strtolower($email)) throw SifException::conflict('Payer changed');
        $out=['email'=>$email];
        foreach (['name'=>'company','nif'=>'nif','address'=>'address','cp'=>'zip','city'=>'city',
            'province'=>'province','country'=>'country'] as $key=>$field) {
            if (!is_string($profile[$field]??null) || trim($profile[$field])==='') throw SifException::validation('Incomplete billing');
            $out[$key]=trim($profile[$field]);
        }
        $out['country']=strtoupper($out['country']);
        if (in_array($out['country'],['ESPANYA','ESPAÑA','SPAIN'],true)) $out['country']='ES';
        if (!preg_match('/^[A-Z]{2}$/D',$out['country'])) throw SifException::validation('Country code required');
        return $out;
    }

    /** Recover an immutable administrative receipt, not a new authorization or mail dispatch.
     * Caller has authenticated the current actor; a different payload or actor cannot replay it.
     */
    public static function hasReceipt(PDO $db,array $cmd,string $actor,bool $locked=false):bool
    {
        if (!self::enabled()||!is_string($cmd['request']??null)||!preg_match('/^[a-f0-9]{32}$/D',$cmd['request']))
            throw SifException::validation('Invalid payer request');
        if ($locked&&!$db->inTransaction()) throw SifException::conflict('Missing payer transaction');
        $old=self::query($db,'SELECT digest FROM course_payer_v2 WHERE request_key=?'.($locked?' FOR UPDATE':''),[$cmd['request']])->fetchColumn();
        if ($old===false) return false;
        if (!is_string($old)||!hash_equals($old,self::digest($actor,$cmd))) throw SifException::conflict('Request changed');
        return true;
    }

    /** Positive prior fiscal evidence only. A negative lookup is not fiscal
     * authorization; the existing private proof and full checks still apply.
     * Canonical SIF relations also cover documents issued without a WEB pointer. */
    public static function fiscalCoverage(PDO $db,int $id,int $legacyInvoice,bool $locked=false):string
    {
        if ($id<=0 || ($locked&&!$db->inTransaction())) throw SifException::conflict('Invalid fiscal scope');
        if ($legacyInvoice>0) return 'PRIOR';
        if ((new InvoiceBeforePaymentCoverageRepository())->findClaims($db,[[
            'source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN']],$locked)!==[]) return 'PRIOR';
        if ((new StudentEconomicReadRepository())->findInvoiceUuidsForEnrollments($db,[$id])!==[]) return 'PRIOR';
        return 'NO_LINK_FOUND';
    }

    /** Called under the original contact lock, before any UC1764 revocation. */
    public static function prepare(PDO $db,PDO $web,array $cmd,string $actor,int $order): bool
    {
        $providers=self::config();
        if (!($providers['authorize']??null) instanceof \Closure || !$db->inTransaction()
            || !$web->inTransaction() || $cmd['action']!=='SET') throw SifException::unavailable('Payer writer disabled');
        $id=$cmd['id_insc'];
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        if (self::hasReceipt($db,$cmd,$actor,true)) return false;
        $p=$cmd['profile'];
        if (!is_array($p) || !is_string($cmd['request']??null) || !preg_match('/^[a-f0-9]{32}$/D',$cmd['request'])
            || ($cmd['order']??null)!==$order || ($p['email']??null)!==$cmd['payer_email']
            || ($p['name']??'').' '.($p['surname']??'')!==$cmd['payer_name']) throw SifException::validation('Invalid payer');
        foreach (['send','debt','invoice','rotate','sync'] as $k) {
            if (!is_bool($p[$k]??null)) throw SifException::validation('Missing payer selection');
        }
        if (!is_bool($p['release']??false) || (($p['release']??false) && ($p['debt']||empty($providers['native_debt'])))) {
            throw SifException::conflict('Invalid release');
        }
        $fields=['entity','responsible','company','nif','address','zip','city','province','country','name','surname','email'];
        $allowed=array_merge($fields,['send','debt','invoice','rotate','sync','release','revision']);
        if (array_diff(array_keys($p),$allowed)!==[]) throw SifException::validation('Private assignment metadata');
        foreach ($fields as $field) {
            $v=$p[$field]??null;
            if (!is_string($v)||strlen($v)>($field==='email'?254:150)||trim($v)!==$v
                ||preg_match('/[[:cntrl:]<>]/u',$v)!==0) throw SifException::validation('Invalid payer profile');
        }
        foreach (['entity','responsible'] as $field) {
            if ($p[$field]!==''&&!preg_match('/^[1-9][0-9]{0,9}$/D',$p[$field])) throw SifException::validation('Invalid directory selection');
        }
        if (!filter_var($p['email'],FILTER_VALIDATE_EMAIL)||$p['name']===''||$p['surname']===''||$p['company']===''
            ||!is_int($cmd['paid']??null)||$cmd['paid']<0||!is_int($cmd['pending']??null)||$cmd['pending']<=0)
            throw SifException::validation('Invalid payer profile');
        if ($p['send'] && (!is_string($cmd['mail']['subject']??null) || preg_match('/[\r\n]/',$cmd['mail']['subject'])
            || substr_count($cmd['mail']['text']??'','[ENLLAC_PAY]')!==1)) throw SifException::validation('Invalid template');
        $capabilities=self::capabilities();
        foreach (['send','debt','rotate','sync'] as $flag) {
            $available=$capabilities[$flag];
            if (($p[$flag]??false) && !$available) throw SifException::unavailable('Missing payer integration');
        }
        if ($p['send'] && (($cmd['qa']??false)!==$capabilities['qa']
            || ($capabilities['qa'] && CoursePayerDevMail::destinationHash()===hash('sha256',strtolower(trim($p['email'])))))) {
            throw SifException::conflict('Review DEV delivery');
        }
        if ($p['send'] && $p['rotate'] && !$capabilities['send_rotated']) {
            throw SifException::unavailable('Rotated link unavailable');
        }
        if ($p['sync']) {
            if (($p['entity']??null)==='') {
                if (!$capabilities['create'] || ($p['responsible']??null)!=='') throw SifException::unavailable('Creation unavailable');
                if (\IntranetPayerDirectory::newEntityProfile($p)!==$p) throw SifException::validation('Review canonical entity fields');
            } elseif (!is_string($p['revision']??null)||!preg_match('/^[0-9a-f]{64}$/D',$p['revision'])) {
                throw SifException::conflict('Refresh directory selection');
            }
        }
        self::billing($p,$cmd['payer_email']);
        $previousDebt=CoursePayerEvents::latest($db,$order,'DEBT');
        if ($previousDebt && (int)$previousDebt['enrollment_id']!==$id) throw SifException::conflict('Payer scope changed');
        if ($p['debt'] && empty($providers['native_debt']) && $previousDebt) {
            throw SifException::conflict('Reconcile existing assignment before switching writer');
        }
        if ($p['release']??false) {
            if (!$previousDebt||$previousDebt['operation']==='RELEASE') throw SifException::conflict('Review responsibility');
        }
        if (($p['debt']||($p['release']??false)) && $previousDebt && $previousDebt['operation']!=='RELEASE'
            && $cmd['pending']>(int)$previousDebt['pending_cents']) throw SifException::conflict('Review changed debt');
        if ($p['debt'] && !empty($providers['native_debt'])) {
            // Validate the minimum administrative identity before contact replacement.
            if ($p['nif']==='') throw SifException::validation('Missing entity NIF');
        }
        $previousLink=CoursePayerEvents::latest($db,$order,'LINK');
        if ($previousLink && (!$p['rotate']||empty($providers['native_rotation'])||(int)$previousLink['enrollment_id']!==$id)) {
            throw SifException::conflict('Renew the protected invitation');
        }
        $contacts=self::query($db,"SELECT UUID_AUTHORIZATION,IDPAG FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND STATUS='ACTIVE' FOR UPDATE",[$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($contacts)>1 || ($contacts[0]['UUID_AUTHORIZATION']??'')!==($cmd['expected']??null)
            || ($contacts!==[] && (int)$contacts[0]['IDPAG']!==$order)) throw SifException::conflict('Payer changed');
        $rows=self::query($web,'SELECT ID,IDPAG,DNI,A_PAGAR,PAGAMENT,TIPUS_INSC,TIPUS_DESC,VALID_DESC,FACTURA_RELACIONADA,`INSC CURS` AS active
            FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$order])->fetchAll(PDO::FETCH_ASSOC);
        $row=$rows[0]??[];
        if (count($rows)!==1 || (int)$row['ID']!==$id || $row['TIPUS_INSC']!=='I' || (string)$row['active']!=='1'
            || hash('sha256',$row['DNI'])!==($cmd['scope_dni']??null)) throw SifException::conflict('Enrollment changed');
        $paid=TransitionalCourseTerms::cents((string)$row['PAGAMENT']);
        $price=TransitionalCourseTerms::cents((string)$row['A_PAGAR']);
        if ($price<=$paid || $paid!==$cmd['paid'] || $price-$paid!==$cmd['pending']) throw SifException::conflict('Balance changed');
        if ($p['rotate'] && !empty($providers['native_rotation'])) {
            $ordinary=['enrollment_id'=>$id,'idpag'=>$order,'pending_cents'=>$cmd['pending']];
            if (!CoursePayerInvitation::eligible($row,$ordinary,['send'=>true]+$p)) throw SifException::conflict('Unsupported invitation');
        }
        if ($p['send'] && !(($providers['link']??null) instanceof \Closure)) {
            $scope=['enrollment_id'=>$id,'idpag'=>$order,'pending_cents'=>$cmd['pending']];
            if (!CoursePayerInvitation::eligible($row,$scope,$p)) throw SifException::conflict('No ordinary CURS invitation');
            NoviceSecretaryPaymentReadiness::assertReady($db,$web,$id);
        }
        if ($p['invoice'] && self::fiscalCoverage($db,$id,(int)$row['FACTURA_RELACIONADA'],true)!=='NO_LINK_FOUND') {
            throw SifException::conflict('Review prior invoice');
        }
        // External evidence only. No browser flags may authorize fiscal coverage or a debt assignment.
        $proof=($providers['authorize'])($db,$web,$actor,$row,$cmd);
        foreach (['authorized','attributed','fiscal_clear','sessions_safe','intents_clear'] as $key) {
            if (($proof[$key]??null)!==true) throw SifException::conflict('Review required');
        }
        $proof=CourseTermsFundEvidence::read($db,$web,$row,$providers,$proof);
        CourseTermsSharedChecks::verify($db,$row,$proof,['price'=>(string)$row['A_PAGAR']]);
        foreach (['debt'=>'assign','rotate'=>'rotate','sync'=>'directory','send'=>'deliver'] as $flag=>$provider) {
            if ($flag==='debt' && !empty($providers['native_debt'])) continue;
            if ($flag==='debt' && ($providers['assign_receipt']??null) instanceof \Closure) continue;
            if ($flag==='send' && $capabilities['qa']) continue;
            if ($p[$flag] && !($providers[$provider]??null) instanceof \Closure) throw SifException::unavailable('Missing payer integration');
        }
        return true;
    }

    private static function digest(string $actor,array $cmd): string
    {
        return hash('sha256',json_encode([$actor,$cmd],JSON_THROW_ON_ERROR));
    }

    public static function record(PDO $db,array $cmd,string $actor,string $uuid): void
    {
        if (!self::enabled()||!$db->inTransaction()) throw SifException::conflict('Missing payer transaction');
        $p=$cmd['profile'];
        $providers=self::config();
        // These two providers join the current SIF transaction. No SMTP, WEB writes or commit.
        foreach (['debt'=>'assign','rotate'=>'rotate'] as $flag=>$key) {
            if ($flag==='debt' && !empty($providers['native_debt']) && ($p['debt']||($p['release']??false))) {
                $p['_assignment_digest']=CoursePayerEvents::debt($db,$cmd,$actor,$uuid,$providers['mandate']??null);
                continue;
            }
            if ($flag==='debt' && $p['debt'] && ($providers['assign_receipt']??null) instanceof \Closure) {
                $p['_assignment_digest']=CoursePayerAssignment::apply($db,$providers['assign_receipt'],$cmd,$actor,$uuid);
                continue;
            }
            if ($p[$flag] && ($providers[$key])($db,$actor,$cmd,$uuid)!==true) throw SifException::conflict('Payer change declined');
        }
        if (!$db->inTransaction()) throw new \LogicException('Lost transaction');
        $mail=null;
        if ($p['send']) {
            $mail=['subject'=>$cmd['mail']['subject'],'text'=>$cmd['mail']['text']];
            if (($cmd['qa']??false)===true) {
                $mail['qa_sha256']=CoursePayerDevMail::destinationHash()??throw new \DomainException('Missing QA destination');
            }
        }
        self::query($db,'INSERT INTO course_payer_v2
            (request_key,authorization_uuid,enrollment_id,idpag,actor,digest,profile_json,pending_cents,
             debt_cents,mail_json,mail_state,directory_state) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$cmd['request'],$uuid,$cmd['id_insc'],$cmd['order'],$actor,self::digest($actor,$cmd),
             json_encode($p,JSON_THROW_ON_ERROR),$cmd['pending'],$p['debt']?$cmd['pending']:null,
             $p['send']?json_encode($mail,JSON_THROW_ON_ERROR):null,
             $p['send']?'PENDING':'NONE',$p['sync']?'PENDING':'NONE']);
    }
    public static function capabilities(): array
    {
        $p=self::config();
        $available=[];
        foreach (['debt'=>'assign','rotate'=>'rotate','sync'=>'directory','send'=>'deliver'] as $flag=>$key) {
            $available[$flag]=($p[$key]??null) instanceof \Closure;
            if ($flag==='sync'||$flag==='send') {
                $available[$flag]=$available[$flag] && ($p['recheck']??null) instanceof \Closure;
            }
        }
        $available['qa']=($p['use_dev_smtp']??false)===true;
        if ($available['qa']) {
            $available['send']=CoursePayerDevMail::destinationHash()!==null && ($p['recheck']??null) instanceof \Closure;
        }
        $available['debt']=$available['debt'] || ($p['assign_receipt']??null) instanceof \Closure;
        $available['debt_requires_nif']=($p['assign_receipt']??null) instanceof \Closure;
        $available['consult_rotated']=!empty($p['native_rotation']) && CoursePayerInvitation::enabled();
        $available['send_rotated']=$available['send'] && ($p['link']??null) instanceof \Closure;
        $available['release']=!empty($p['native_debt']);
        if ($available['release']) $available['debt']=$available['debt_requires_nif']=true;
        if (!empty($p['native_rotation'])) $available['send_rotated']=$available['send'] && CoursePayerInvitation::enabled();
        $available['send']=$available['send_rotated'] || ($available['send'] && CoursePayerInvitation::enabled());
        $available['create']=$available['sync'] && ($p['directory_create']??false)===true;
        return $available;
    }

    public static function currentBalance(array $row,array $job): bool
    {
        if ((int)$row['ID']!==(int)$job['enrollment_id'] || (int)$row['IDPAG']!==(int)$job['idpag']
            || $row['TIPUS_INSC']!=='I' || (string)$row['active']!=='1' || (int)$job['pending_cents']<=0) return false;
        return TransitionalCourseTerms::cents((string)$row['A_PAGAR'])-TransitionalCourseTerms::cents((string)$row['PAGAMENT'])
            ===(int)$job['pending_cents'];
    }

    /** Recover only a durable INTRA receipt, never execute a directory write or
     * send mail from REVIEW. CLI worker only, using the existing private provider. */
    public static function reconcileDirectory(PDO $db,string $key):string
    {
        $p=self::config();
        if (getenv('SIF_PAYER_V2_WORKER_DEV')!=='1'||!self::ready()||$db->inTransaction()
            ||!preg_match('/^[a-f0-9]{32}$/D',$key)||!($p['directory_receipt']??null) instanceof \Closure) return 'DISABLED';
        if (!$db->beginTransaction()) throw new \RuntimeException('Payer receipt transaction unavailable');
        try {
            $job=self::query($db,"SELECT * FROM course_payer_v2 WHERE request_key=? FOR UPDATE",[$key])->fetch(PDO::FETCH_ASSOC);
            if (!$job||$job['directory_state']!=='REVIEW') return 'NO_REVIEW';
            $profile=json_decode($job['profile_json'],true,8,JSON_THROW_ON_ERROR);
            unset($profile['_assignment_digest'],$job['profile_json'],$job['mail_json']);
            if (($p['directory_receipt'])($key,$job,$profile)!==$key) return 'REVIEW';
            if (self::query($db,"UPDATE course_payer_v2 SET directory_state='DONE' WHERE request_key=? AND directory_state='REVIEW'",[$key])->rowCount()!==1
                ||!$db->commit()) throw new \RuntimeException('Directory receipt recovery unavailable');
            return 'DONE';
        } finally { if ($db->inTransaction()) $db->rollBack(); }
    }

    // Only the worker that just claimed this row can return it to PENDING,
    // before acquiring a lock and before invoking any external effect.
    private static function retryBeforeEffect(PDO $db,string $key,string $column):string
    {
        if (!in_array($column,['directory_state','mail_state'],true)) throw new \LogicException('Invalid worker state');
        return self::query($db,"UPDATE course_payer_v2 SET $column='PENDING' WHERE request_key=? AND $column='REVIEW'",[$key])->rowCount()===1?'RETRY':'REVIEW';
    }

    /** At most one external effect. Unknown outcomes stay in REVIEW. */
    public static function consume(PDO $db,PDO $web): string
    {
        $p=self::config();
        if (getenv('SIF_PAYER_V2_WORKER_DEV')!=='1'||!self::ready()||$db->inTransaction()
            ||$web===$db||$web->inTransaction()||!$db->getAttribute(PDO::ATTR_AUTOCOMMIT)
            ||!$web->getAttribute(PDO::ATTR_AUTOCOMMIT)) return 'DISABLED';
        $db->beginTransaction();
        try {
            $job=self::query($db,"SELECT * FROM course_payer_v2 WHERE directory_state='PENDING'
                OR (directory_state IN ('NONE','DONE') AND mail_state='PENDING')
                ORDER BY created_at,request_key LIMIT 1 FOR UPDATE",[])->fetch(PDO::FETCH_ASSOC);
            if (!$job) { $db->rollBack(); return 'EMPTY'; }
            $sync=$job['directory_state']==='PENDING';
            $column=$sync?'directory_state':'mail_state';
            if (!self::capabilities()[$sync?'sync':'send']) { $db->rollBack(); return 'DISABLED'; }
            $key=$job['request_key'];
            if (self::query($db,"UPDATE course_payer_v2 SET $column='REVIEW' WHERE request_key=? AND $column='PENDING'",[$key])->rowCount()!==1
                || !$db->commit()) throw new \RuntimeException();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $transport=null;
        if (!$sync) {
            $mail=json_decode($job['mail_json'],true,8,JSON_THROW_ON_ERROR);
            $qa=array_key_exists('qa_sha256',$mail);
            if ($qa!==($p['use_dev_smtp']??false)) return 'REVIEW';
            if ($qa) $transport=CoursePayerDevMail::open($web,$mail['qa_sha256']);
        }
        $course='sif:uc014:course:'.$job['enrollment_id'];
        $owned=false;
        $lock='prisma:payment-otp:'.$job['enrollment_id'];
        if ((int)self::query($db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()!==1) return self::retryBeforeEffect($db,$key,$column);
        try {
            $owned=(int)self::query($db,'SELECT GET_LOCK(?,3)',[$course])->fetchColumn()===1;
            if (!$owned) return self::retryBeforeEffect($db,$key,$column);
            if (!$web->beginTransaction()) return 'REVIEW';
            $rows=self::query($web,'SELECT ID,IDPAG,TIPUS_INSC,`INSC CURS` AS active,A_PAGAR,PAGAMENT
                FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$job['idpag']])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || !self::currentBalance($rows[0],$job)) return 'REVIEW';
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db,(int)$job['enrollment_id'],(int)$job['idpag']);
            $profile=json_decode($job['profile_json'],true,8,JSON_THROW_ON_ERROR);
            unset($profile['_assignment_digest']);
            $hash=self::query($db,"SELECT EMAIL_SHA256 FROM payment_access_contact
                WHERE SOURCE_TYPE='CURS' AND STATUS='ACTIVE' AND ID_INSC=? AND IDPAG=? AND UUID_AUTHORIZATION=?",
                [$job['enrollment_id'],$job['idpag'],$job['authorization_uuid']])->fetchColumn();
            unset($job['profile_json']);
            unset($job['mail_json']);
            if ($hash!==hash('sha256',strtolower($profile['email'])) || ($p['recheck'])($job,$profile,$column)!==true) return 'REVIEW';
            if ($sync) {
                $ack=($p['directory'])($key,$job,$profile);
            } else {
                if (($p['link']??null) instanceof \Closure
                    && !CoursePayerEvents::latest($db,(int)$job['idpag'],'LINK')) {
                    $url=($p['link'])($job);
                } else {
                    $url=CoursePayerInvitation::issue($db,$web,$job,$profile,$p);
                }
                if (!is_string($url)||!preg_match('~^https://pay-dev[.]prisma[.]cat/[^\\s]+$~D',$url)
                    || !filter_var($url,FILTER_VALIDATE_URL)) return 'REVIEW';
                $text=str_replace('[ENLLAC_PAY]',$url,$mail['text'],$count);
                if ($count!==1) return 'REVIEW';
                if ($transport!==null) {
                    $receipt=CoursePayerDevMail::dispatch($transport,$key,$profile['email'],$mail['subject'],$text,$mail['qa_sha256']);
                    return self::query($db,"UPDATE course_payer_v2 SET mail_state='SENT',
                        mail_json=JSON_SET(mail_json,'$.smtp_receipt_sha256',?)
                        WHERE request_key=? AND mail_state='REVIEW'",[$receipt,$key])->rowCount()===1?'SENT':'REVIEW';
                }
                $ack=($p['deliver'])($key,$profile['email'],$mail['subject'],$text);
            }
            if ($ack!==$key) return 'REVIEW';
            $next=$sync?'DONE':'SENT';
            return self::query($db,"UPDATE course_payer_v2 SET $column=? WHERE request_key=? AND $column='REVIEW'",
                [$next,$key])->rowCount()===1?$next:'REVIEW';
        } finally {
            try { if ($web->inTransaction()) $web->rollBack(); }
            finally {
                try { if ($owned) self::query($db,'SELECT RELEASE_LOCK(?)',[$course]); }
                finally { self::query($db,'SELECT RELEASE_LOCK(?)',[$lock]); }
            }
        }
    }
}
