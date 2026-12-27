<?php
declare(strict_types=1);

require_once __DIR__.'/Cur010RemoteProtocol.php';
require_once __DIR__.'/CourseStatusExecutionBridge.php';
require_once __DIR__.'/IntranetCourseStateCommand.php';

/** Only the signed PAY callback can invoke the existing academic, Moodle and
 * QA mail owners. No PHP session is created or accepted from the network. */
final class Cur010OwnerCallback
{
    private static function user(string $actor):Usuari
    {
        foreach (['ConnexioIntranet','ConnexioWeb','Text','Usuari','SifAuthenticatedActor','LegacyInvoiceReadAuthorization'] as $name)
            require_once __DIR__.'/'.$name.'.php';
        $db=new ConnexioIntranet();
        $db->connectarBD();
        try {
            $q=$db->prepare('SELECT USUARI,ROLS,NOM,COGNOMS,DEPARTAMENT FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
            if (!$q->bind_param('s',$actor)||!$q->execute()||!$q->store_result()||$q->num_rows!==1
                ||!$q->bind_result($username,$roles,$name,$surname,$department)||!$q->fetch()
                ||$username!==$actor||!is_string($roles)||trim($roles)==='')
                throw new DomainException('CUR010_CALLBACK_ACTOR',403);
            $user=new Usuari();$user->setUsuari($username);$user->setRols($roles);$user->setNom($name);
            $user->setCognoms($surname);$user->setDepartament($department);
        } finally {$db->desconectarBD();}
        LegacyInvoiceReadAuthorization::assertCanView($user,IntranetCourseStateCommand::ROUTE);
        IntranetCourseStateCommand::assertCanEdit($user);
        return $user;
    }
    private static function keys(array $a,array $keys):void
    {if (count($a)!==count($keys)||array_diff(array_keys($a),$keys)!==[]) throw new DomainException('CUR010_CALLBACK_ARGS',422);}
    private static function bindChild(array $binding,array $scope,int $id):bool
    {
        return $id>0 && ($binding['operation_id']??null)===$scope['request_id']
            && ($binding['edition_id']??null)===$scope['edition_id']
            && ($binding['child_key']??null)==='CUR010-'.hash('sha256',$scope['request_id'].':'.$id);
    }
    public static function run(string $raw,array $server):array
    {
        require_once __DIR__.'/IntranetRuntimeEnvironment.php';
        IntranetRuntimeEnvironment::load();
        if (!CourseStatusExecutionBridge::configured()) throw new DomainException('CUR010_CALLBACK_DISABLED',503);
        [$p,$meta]=Cur010RemoteProtocol::decode($raw,$server,(string)getenv('SIF_INTERNAL_API_KEY_ID'),(string)getenv('SIF_INTERNAL_API_SECRET'));
        $scope=$p['scope'];$user=self::user($scope['actor']);[$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if ($actor!==$scope['actor']) throw new DomainException('CUR010_CALLBACK_ACTOR',403);
        $client=new SifInternalApiClient();
        $proof=static function(bool $claim=false)use($client,$actor,$roles,$meta):bool {
            if (!CourseStatusExecutionBridge::configured()) return false;
            $r=$client->courseStatusRemote($actor,$roles,['action'=>'callback_proof','claim'=>$claim,'meta'=>$meta]);
            return ($r['_http_status']??null)===200 && ($r['ok']??null)===true && ($r['held']??null)===true;
        };
        if (!$proof(true)) throw new DomainException('CUR010_CALLBACK_LEASE',409);
        $args=$p['args'];$action=$p['action'];
        require_once __DIR__.'/PendingRefundInbox.php';
        require_once __DIR__.'/IntranetCancellationCommand.php';
        $writable=static fn():bool=>PendingRefundInbox::writable($actor,$roles);
        if ($action==='readiness') {
            self::keys($args,[]);
            $w=$writable() && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
                && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1';
            $test=trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT'));
            $result=['ordinary'=>$w && IntranetCancellationCommand::enabled(),'specialists'=>$w,
                'paid'=>getenv('INTRA_CANCELLATION_2008_PAID')==='1',
                'qa'=>getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1' && filter_var($test,FILTER_VALIDATE_EMAIL)!==false,
                'qa_recipient'=>filter_var($test,FILTER_VALIDATE_EMAIL)!==false?$test:null];
        } elseif ($action==='child') {
            self::keys($args,['binding','id','phase','ticket']);
            $b=$args['binding'];$id=$args['id'];
            if (!is_array($b)||!is_int($id)||!self::bindChild($b,$scope,$id)||!$writable()
                ||!in_array($args['phase'],['prepare','resume','confirm','fac044'],true))
                throw new DomainException('CUR010_CALLBACK_CHILD',409);
            $guard=static fn(array $actual,int $enrollment,string $who):bool=>$actual===$b && $enrollment===$id
                && $who===$actor && $proof();
            if ($args['phase']==='fac044') {
                $actual=IntranetCancellationCommand::batchBinding($client->readCourseCancellationChild($actor,$roles,$b['event_uuid'],$b['edition_id'],$id),$id,$actor);
                if (!$guard($actual,$id,$actor)||$args['ticket']!==null) throw new DomainException('CUR010_CALLBACK_CHILD',409);
                $name=trim($user->getNom()->get().' '.$user->getCognom()->get());
                $result=PendingRefundInbox::reconcileCourseCancellationChild($actor,$roles,$name,$b['event_uuid'],$b['edition_id'],$id);
            } else {
                $result=IntranetCancellationCommand::runSignedCourseCancellationChild($user,$id,$b['event_uuid'],$b['edition_id'],
                    $args['phase'],$args['ticket'],$client,$guard);
            }
        } elseif ($action==='withdraw') {
            self::keys($args,['binding','course','username']);
            $b=$args['binding'];$id=$b['enrollment_id']??null;
            if (!is_array($b)||!is_int($id)||!self::bindChild($b,$scope,$id)||!$writable()
                ||($b['actor']??null)!==$actor||!in_array($b['owner']??null,['PACK','GRUP','USOC','REGAL'],true)
                ||!is_string($args['course'])||!is_string($args['username'])||trim($args['username'])==='')
                throw new DomainException('CUR010_CALLBACK_WITHDRAW',409);
            $web=EnrollmentCancellationRuntime::webForCancellation();
            $q=$web->prepare("SELECT i.ID FROM inscripcions i JOIN intra_cur010_specialist_academic a ON a.enrollment_id=i.ID
                WHERE i.ID=? AND a.child_key=? AND a.operation_id=? AND a.edition_id=? AND a.actor=? AND a.owner=?
                AND i.CURS=? AND BINARY i.usuari=BINARY ? AND i.`INSC CURS`='X' AND i.PERENNE='X'
                AND a.decision_hash IS NOT NULL AND i.OBSERVACIONS LIKE CONCAT('%[SIF_CUR010_NATIVE:',a.decision_hash,']%')");
            $q->execute([$id,$b['child_key'],$scope['request_id'],$scope['edition_id'],$actor,$b['owner'],$args['course'],$args['username']]);
            if (count($q->fetchAll(PDO::FETCH_COLUMN))!==1||!$proof()) throw new DomainException('CUR010_CALLBACK_WITHDRAW',409);
            $q=$web->prepare("SELECT ID FROM inscripcions WHERE usuari=? AND CURS=? AND PERENNE='1' AND ID<>? LIMIT 1");
            $q->execute([$args['username'],$args['course'],$id]);
            if ($q->fetchColumn()!==false) throw new DomainException('CUR010_CALLBACK_WITHDRAW',409);
            $result=(EnrollmentCancellationRuntime::withdrawal($web))($args['course'],$args['username']);
        } elseif ($action==='payment_method') {
            self::keys($args,['id']);
            if (!is_int($args['id'])||$args['id']<1) throw new DomainException('CUR010_CALLBACK_ARGS',422);
            $e=IntranetEnrollmentPaymentReader::methodEvidence($args['id'],
                fn(string $method):array=>$client->searchEnrollmentPaymentMethods($actor,$roles,$method,0,[$args['id']]));
            $method=null;
            if ($e['review']===[] && $e['matched']!==[] && array_diff($e['matched'],['TPV','Transferència'])===[])
                $method=implode(' i ',array_map(static fn(string $v):string=>$v==='TPV'?'targeta de dèbit o crèdit':'transferència bancària',$e['matched']));
            $result=['method'=>$method];
        } else {
            require_once __DIR__.'/Intranet.php';
            require_once __DIR__.'/MailSMTPComvive.php';
            $intra=new Intranet(serialize($user));
            if ($action==='profile') {
                self::keys($args,[]);$a=$intra->getAuthSMTP_Secretaria();
                if (!is_array($a)||!is_string($a[0]??null)||!filter_var($a[0],FILTER_VALIDATE_EMAIL)||!is_string($a[2]??null))
                    throw new DomainException('CUR010_CALLBACK_PROFILE',503);
                // Only publicly used sender metadata, never SMTP password.
                $result=['email'=>$a[0],'name'=>$a[2]];
            } elseif ($action==='opening_date') {
                self::keys($args,['date']);
                if (!is_string($args['date'])||!preg_match('/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$args['date'])) throw new DomainException('CUR010_CALLBACK_ARGS',422);
                $result=['date'=>$intra->getDataObertura($args['date'])];
            } elseif ($action==='mail') {
                self::keys($args,['envelope']);
                if (!is_array($args['envelope'])||!$proof()) throw new DomainException('CUR010_CALLBACK_MAIL',409);
                // The original owner redirection cannot send to natural recipients in DEV.
                $result=['status'=>MailSMTPComvive::sendQaEnvelope($args['envelope'],$intra)];
            } else throw new DomainException('CUR010_CALLBACK_ACTION',422);
        }
        if (!$proof()) throw new DomainException('CUR010_CALLBACK_LEASE_LOST',409);
        return $result;
    }
}
