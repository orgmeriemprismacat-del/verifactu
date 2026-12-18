<?php
declare(strict_types=1);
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

    /** The transport must apply DEV routing and return its opaque acceptance receipt.
     * resolvePay verifies the current destination, IDPAG, recipient and due amount.
     * No posted fields, preview jobs or arbitrary URLs are accepted by this entry. */
    public static function deliver(PDO $db,string $event,Closure $readContext,Closure $readApproved,
        Closure $resolvePay,Closure $transport,?Closure $lookupReceipt=null):array
    {
        self::check(getenv('SIF_ENV')==='development' && !$db->inTransaction()
            && $db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            && $db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            && $db->query("SELECT DATABASE()='web_dev' AND @@autocommit=1")->fetchColumn()==1);
        $c=$readContext($event);
        $a=CanviCursMail::confirmedAmounts($c);
        self::check($event===$c['event']);
        $v=$readApproved($event);
        foreach (['event','approval_sha256','projection_sha256','origin','destination','origin_idpag','destination_idpag'] as $k)
            self::check(($v[$k]??null)===$c[$k]);
        self::check(($v['approved']??null)===true && is_bool($v['send_student']??null)
            && is_int($v['kind']??null) && is_array($v['fields']??null)
            && ($v['end']??null) instanceof DateTimeImmutable && ($v['at']??null) instanceof DateTimeImmutable);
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
        $jobs=CanviCursMail::prepararConfirmat($c,$v['fields'],$v['end'],$v['at'],$v['send_student'],$v['kind'],$pay);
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
        return self::dispatch($db,$event,$manifest,$jobs,$transport,$lookupReceipt);
    }

    /** CAS claims are durable before the call. A crash or uncertain receipt
     * leaves IN_FLIGHT and must be reconciled, never retried automatically. */
    private static function dispatch(PDO $db,string $event,string $manifest,array $jobs,Closure $send,?Closure $lookupReceipt):array
    {
        self::check(!$db->inTransaction());
        $progress=array_fill_keys(array_keys($jobs),'PENDING');
        $insert=$db->prepare('INSERT INTO intra_course_change_notice_2007(event_id,manifest,revision,progress) VALUES (?,?,0,?)');
        try { $insert->execute([$event,$manifest,json_encode($progress,JSON_THROW_ON_ERROR)]); }
        catch (PDOException $e) { if ($e->getCode()!=='23000') throw $e; }
        $get=$db->prepare('SELECT manifest,revision,progress FROM intra_course_change_notice_2007 WHERE event_id=?');
        $get->execute([$event]);
        $row=$get->fetch(PDO::FETCH_ASSOC);
        $get->closeCursor();
        self::check($row!==false && hash_equals($manifest,$row['manifest']));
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
        $update=$db->prepare('UPDATE intra_course_change_notice_2007 SET progress=?,revision=revision+1
            WHERE event_id=? AND manifest=? AND revision=?');
        $save=static function()use($db,$update,&$stored,&$rev,$event,$manifest):void {
            self::check(!$db->inTransaction() && $update->execute([json_encode($stored,JSON_THROW_ON_ERROR),$event,$manifest,$rev])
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
        CanviCursMail::encuar($jobs,static function($id,$job)use(&$stored,$manifest,$send,$save):bool {
            if ($stored[$id]!=='PENDING') return true;
            $stored[$id]='IN_FLIGHT';
            $save();
            $receipt=$send($id,$manifest,$job); // QA sink only. Never route to the natural address.
            self::check(is_string($receipt) && trim($receipt)!=='');
            $stored[$id]=hash('sha256',$receipt);
            $save();
            return true;
        });
        return ['status'=>$jobs?'TRANSPORT_ACCEPTED':'NO_NOTICES','event'=>$event,
            'manifest'=>$manifest,'count'=>count($jobs),'reused'=>$accepted];
    }
}
