<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCourseChangeWebScope.php';
require_once __DIR__.'/CanviCursMail.php';

/**
 * Private ordinary DEV handoff. The trusted caller replays COMMUNICATION_CONTEXT
 * and reads approved fields, recipient bindings and the original decision time.
 * Dedicated autocommit connection. Never hold a transaction over transport.
 */
final class IntranetCourseChangeNotice
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw new DomainException('REVIEW: course change notice');
    }

    /** Qualified notice storage. INTRA uses its own account; the existing
     * private SIF release retains its separately authorized writer. Refuse
     * a visible live WEB source after cutover. */
    public static function assertStorage(PDO $db,bool $intraOwner=false):void
    {
        self::check(getenv('SIF_ENV')==='development'
            &&$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query('SELECT DATABASE()')->fetchColumn()===($intraOwner?'intra_dev':'web_dev'));
        // Bind metadata in the current transaction when called from closure.
        $db->query('SELECT event_id,scope_sha256,manifest,revision,progress FROM intra_dev.intra_course_change_notice_2007 LIMIT 0')->closeCursor();
        $check=$db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema='intra_dev' AND table_name='intra_course_change_notice_2007' AND ENGINE='InnoDB'
            AND NOT EXISTS (SELECT 1 FROM information_schema.tables
                WHERE table_schema='web_dev' AND table_name='intra_course_change_notice_2007')");
        self::check((int)$check->fetchColumn()===1);
        $check->closeCursor();
    }

    /** The transport must apply DEV routing and return its opaque acceptance receipt.
     * resolvePay verifies the current destination, IDPAG, recipient and due amount.
     * No posted fields, preview jobs or arbitrary URLs are accepted by this entry. */
    public static function deliver(PDO $db,string $event,Closure $readContext,Closure $readApproved,
        Closure $resolvePay,Closure $transport,?Closure $lookupReceipt=null,bool $intraOwner=false):array
    {
        self::check(getenv('SIF_ENV')==='development' && !$db->inTransaction()
            && $db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            && $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            && $db->query('SELECT DATABASE()')->fetchColumn()===($intraOwner?'intra_dev':'web_dev')
            && $db->query('SELECT @@autocommit')->fetchColumn()==1);
        self::assertStorage($db,$intraOwner);
        $c=$readContext($event);
        $a=CanviCursMail::confirmedAmounts($c);
        self::check($event===$c['event']);
        $v=$readApproved($event);
        $due=$a['price']+$a['fee']-$a['destination_paid'];
        $pay=static function(string $id,string $email)use($resolvePay,$c,$due):string {
            self::check($id===$c['event'] && $due>0);
            $url=$resolvePay($id,$c['destination'],$c['destination_idpag'],$email,$due);
            self::check(is_string($url) && parse_url($url,PHP_URL_HOST)==='pay-dev.prisma.cat'
                && !preg_match('/[\x00-\x20\\\\]/',$url)
                && parse_url($url,PHP_URL_USER)===null && parse_url($url,PHP_URL_PASS)===null
                && in_array(parse_url($url,PHP_URL_PORT),[null,443],true));
            return $url;
        };
        $jobs=CanviCursMail::prepararConfirmat($c,$v,$pay);
        $bindings=[];
        foreach ($jobs as $id=>$job) {
            $role=$job['role'];
            $address=$v['recipients'][$role]??null;
            self::check(is_string($address) && filter_var($address,FILTER_VALIDATE_EMAIL)!==false
                && ($role!=='alumne'||$address===$v['fields']['CORREU']));
            $bindings[$id]=$address;
        }
        ksort($c);
        $manifest=hash('sha256',json_encode([$c,$v['kind'],$v['send_student'],$jobs,$bindings],JSON_THROW_ON_ERROR));
        $scope=self::scopeDigest($event,$c['approval_sha256'],$c['projection_sha256'],$c['notice_data_sha256']);
        return self::dispatch($db,$event,$scope,$manifest,$jobs,$bindings,$transport,$lookupReceipt);
    }

    /** Bind the receipt to the exact original independent approval and projection. */
    public static function scopeDigest(string $event,string $approval,string $projection,string $notice):string
    {
        foreach ([$approval,$projection,$notice] as $digest) self::check(preg_match('/^[a-f0-9]{64}$/D',$digest)===1);
        self::check(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$event)===1);
        return hash('sha256',json_encode(['UC071_NOTICE_SCOPE_V1',$event,$approval,$projection,$notice],JSON_THROW_ON_ERROR));
    }

    /** Same exact batch vocabulary as the UC071 SIF terminal. A partial batch
     * is not a completed change, even if all its individual receipts match. */
    public static function terminalReceipt(string $event,string $scope,array $row):array
    {
        $sha=static fn($v):bool=>is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
        self::check(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$event)===1
            &&($row['event_id']??null)===$event&&$sha($scope)&&($row['scope_sha256']??null)===$scope
            &&$sha($row['manifest']??null));
        $progress=json_decode((string)($row['progress']??''),true,8,JSON_THROW_ON_ERROR);
        self::check(is_array($progress)&&(string)($row['revision']??'')===(string)(2*count($progress)));
        $tutor=['tutor-origen','resguard-tutor'];$student=['alumne','inscripcions','resguard-alumne'];
        $keys=array_keys($progress);sort($keys,SORT_STRING);$valid=false;
        foreach ([[],$tutor,$student,[...$tutor,...$student]] as $roles) {
            $candidate=array_map(static fn(string $role):string=>$event.':'.$role,$roles);
            sort($candidate,SORT_STRING);
            if ($keys===$candidate) $valid=true;
        }
        self::check($valid);
        foreach ($progress as $receipt) self::check($sha($receipt));
        ksort($progress,SORT_STRING);
        return ['event'=>$event,'scope_sha256'=>$scope,'manifest'=>$row['manifest'],
            'receipts_sha256'=>hash('sha256',json_encode($progress,JSON_THROW_ON_ERROR)),
            'count'=>count($progress),'transport_status'=>$progress?'TRANSPORT_ACCEPTED':'NO_NOTICES'];
    }

    /** CAS claims are durable before the call. A crash or uncertain receipt
     * leaves IN_FLIGHT and must be reconciled, never retried automatically. */
    private static function dispatch(PDO $db,string $event,string $scope,string $manifest,array $jobs,array $bindings,Closure $send,?Closure $lookupReceipt):array
    {
        self::check(!$db->inTransaction()&&array_keys($bindings)===array_keys($jobs));
        $progress=array_fill_keys(array_keys($jobs),'PENDING');
        $insert=$db->prepare(IntranetCourseChangeWebScope::mutation('INSERT INTO intra_dev.intra_course_change_notice_2007(event_id,scope_sha256,manifest,revision,progress) VALUES (?,?,?,0,?)'));
        try { $insert->execute([$event,$scope,$manifest,json_encode($progress,JSON_THROW_ON_ERROR)]); }
        catch (PDOException $e) { if ($e->getCode()!=='23000') throw $e; }
        $get=$db->prepare('SELECT scope_sha256,manifest,revision,progress FROM intra_dev.intra_course_change_notice_2007 WHERE event_id=?');
        $get->execute([$event]);
        $row=$get->fetch(PDO::FETCH_ASSOC);
        $get->closeCursor();
        self::check($row!==false && ($row['scope_sha256']??null)===$scope && hash_equals($manifest,$row['manifest']));
        $stored=json_decode($row['progress'],true,8,JSON_THROW_ON_ERROR);
        self::check(is_array($stored) && count($stored)===count($jobs) && !array_diff_key($progress,$stored));
        $rev=(int)$row['revision'];
        $accepted=0;
        $pendingReceipt=null;
        foreach ($stored as $key=>$state) {
            if ($state==='IN_FLIGHT') {
                self::check($pendingReceipt===null && $lookupReceipt!==null);
                $pendingReceipt=$key;
                continue;
            }
            if ($state==='PENDING') continue;
            self::check(is_string($state) && preg_match('/^[a-f0-9]{64}$/D',$state)===1);
            ++$accepted;
        }
        self::check($rev===2*$accepted+(int)($pendingReceipt!==null));
        $update=$db->prepare(IntranetCourseChangeWebScope::mutation('UPDATE intra_dev.intra_course_change_notice_2007 SET progress=?,revision=revision+1
            WHERE event_id=? AND scope_sha256=? AND manifest=? AND revision=?'));
        $save=static function()use($db,$update,&$stored,&$rev,$event,$scope,$manifest):void {
            self::check(!$db->inTransaction() && $update->execute([json_encode($stored,JSON_THROW_ON_ERROR),$event,$scope,$manifest,$rev])
                && $update->rowCount()===1);
            ++$rev;
        };
        // Never reset an uncertain claim. Reconcile only positive, independently
        // verified acceptance for this exact delivery and immutable batch.
        if ($pendingReceipt!==null) {
            $proof=$lookupReceipt($pendingReceipt,$manifest);
            self::check(($proof['key']??null)===$pendingReceipt && ($proof['manifest']??null)===$manifest
                && ($proof['accepted']??null)===true && is_string($proof['receipt']??null)
                && trim($proof['receipt'])!=='');
            $stored[$pendingReceipt]=hash('sha256',$proof['receipt']);
            $save();
            ++$accepted;
        }
        CanviCursMail::encuar($jobs,static function($id,$job)use(&$stored,$manifest,$bindings,$send,$save):bool {
            if ($stored[$id]!=='PENDING') return true;
            $stored[$id]='IN_FLIGHT';
            $save();
            // The authorized natural recipient is provided as a binding, not
            // a routing override. The DEV transport must use its QA sink.
            // Never persist the recipient in the journal.
            $receipt=$send($id,$manifest,$job,$bindings[$id]);
            self::check(is_string($receipt) && trim($receipt)!=='');
            $stored[$id]=hash('sha256',$receipt);
            $save();
            return true;
        });
        return ['status'=>$jobs?'TRANSPORT_ACCEPTED':'NO_NOTICES','event'=>$event,
            'manifest'=>$manifest,'count'=>count($jobs),'reused'=>$accepted];
    }
}
