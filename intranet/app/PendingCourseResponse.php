<?php
declare(strict_types=1);

require_once __DIR__.'/PendingCourseNoticeHistory.php';
require_once __DIR__.'/PendingNoticeQa.php';

/** Private CUR012 response owner. Only the existing DEV preview + WRITE +
 * SEND + configured QA SMTP channel; no WEB writer or natural transport. */
final class PendingCourseResponse
{
    public static function input(array $input): array
    {
        $keys=array_keys($input); sort($keys);
        $action=$input['action']??null;
        $expected=['action','any','curs','id_insc','mes','response','version'];
        if ($action==='commit') $expected[]='token';
        sort($expected);
        if (!in_array($action,['preview','commit'],true) || $keys!==$expected
            || !is_int($input['id_insc']) || $input['id_insc']<1 || $input['id_insc']>2147483647
            || !is_string($input['any']) || !preg_match('/^20[0-9]{2}$/D',$input['any'])
            || !is_string($input['mes']) || !preg_match('/^(0?[1-9]|1[0-2])$/D',$input['mes'])
            || !is_string($input['curs']) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/D',$input['curs'])
            || str_contains($input['curs'],'0') || !is_string($input['version']) || !preg_match('/^[a-f0-9]{64}$/D',$input['version'])
            || !PendingCourseNoticeHistory::validText($input['response'])
            || ($action==='commit' && (!is_string($input['token']) || !preg_match('/^[a-f0-9]{48}$/D',$input['token'])))) {
            throw new RuntimeException('RESPONSE_INPUT',422);
        }
        return $input;
    }

    public static function available(Usuari $user): bool
    {
        return getenv('INTRA_PENDING_NOTICE_PREVIEW_ENABLED')==='1'
            && PendingNoticeQa::availability($user)==='' && PendingCourseNoticeHistory::storageAvailable();
    }

    private static function row(array $input): array
    {
        require_once __DIR__.'/ConnexioWeb.php';
        $db=new ConnexioWeb();
        try {
            $db->connectarBD();
            $stmt=$db->prepare('SELECT i.ID,i.NOM,i.CORREU,i.CURS,i.`ANY`,i.MES,i.A_PAGAR,i.PAGAMENT,i.`INSC CURS`,c.NOM_CURS,c.DATAI,c.ESTAT
                FROM inscripcions i JOIN curs c ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES WHERE i.ID=? LIMIT 2');
            $id=$input['id_insc'];
            if (!$stmt->bind_param('i',$id) || !$stmt->execute() || !$stmt->store_result()) throw new RuntimeException('RESPONSE_WEB_READ',503);
            if ($stmt->num_rows!==1) throw new RuntimeException('RESPONSE_SCOPE_CHANGED',409);
            if (!$stmt->bind_result($id,$name,$mail,$code,$year,$month,$due,$paid,$academic,$title,$start,$status)
                || !$stmt->fetch()) throw new RuntimeException('RESPONSE_WEB_READ',503);
            $db->closeStmt();
            if ((int)$id!==$input['id_insc'] || (string)$code!==$input['curs'] || (string)$year!==$input['any']
                || (string)$month!==$input['mes'] || $status!=='P' || (string)$academic!=='0') {
                throw new RuntimeException('RESPONSE_SCOPE_CHANGED',409);
            }
            return ['ID'=>(int)$id,'NOM'=>$name,'CORREU'=>$mail,'CURS'=>$code,'ANY'=>$year,'MES'=>$month,'A_PAGAR'=>$due,
                'PAGAMENT'=>$paid,'INSC CURS'=>$academic,'NOM_CURS'=>$title,'DATAI'=>$start,'ESTAT'=>$status];
        } finally { $db->desconectarBD(); }
    }

    private static function draft(array $row,array $signature,string $qa): array
    {
        $message=IntranetPendingCourseMailComposer::composeResponse($row);
        $message['body_html']=IntranetPendingCourseMailComposer::signedHtml($message['body_html'],$signature);
        $message['body_text']=html_entity_decode(strip_tags(str_replace('</p>',"</p>\n\n",$message['body_html'])),ENT_QUOTES|ENT_HTML5,'UTF-8');
        // Pin both recipient data and the exact signed message, not browser text.
        $message['digest']=hash('sha256',serialize([$message,$qa]));
        return $message;
    }

    private static function requestHash(array $input,string $draft): string
    {
        return hash('sha256',serialize([$input['id_insc'],$input['curs'],$input['any'],$input['mes'],$input['version'],$input['response'],$draft]));
    }

    /** Testable pair orchestration using the exact restricted transport.
     * Copy first, then student; a known missing part can be completed.
     * An uncertain claim is never automatically replayed. */
    public static function deliver(array $stored,array $message,string $qa,array $profile,callable $newMailer,callable $current): string
    {
        [$from,$password,$name]=$profile;
        $mails=[];
        try {
            foreach (['copy'=>'Resguard de Secretaria','notice'=>'Alumne'] as $part=>$label) {
                $mail=$newMailer();
                $mail->CharSet='UTF-8'; $mail->Timeout=15;
                $mail->Subject='[DEV QA CUR012] '.$label.' · '.$message['subject'];
                $mail->msgHTML('<p>PROVA DEV · '.$label.'</p>'.$message['body_html']);
                if (!MailConfig::configureTpvIncidentQa($mail,$from,$password,$from,$qa)
                    || !$mail->setFrom($from,$name,false) || !$mail->addReplyTo($qa,'QA DEV') || !$mail->addAddress($qa,'QA DEV')) return 'blocked';
                $mails[$part]=$mail;
            }
        } catch (Throwable) { return 'mailer'; }
        foreach (['copy','notice'] as $part) {
            $claim=PendingCourseNoticeHistory::claim($stored['journal'],$stored['event'],$part);
            $result=PendingCourseDelivery::once($claim,static function() use ($current,$mails,$part,$qa) {
                // A failed freshness check is a known no-SMTP outcome.
                try { if (PendingCourseDelivery::channel()!=='qa' || !$current()) return 'stale'; }
                catch (Throwable) { return 'stale'; }
                return MailConfig::sendCur012Qa($mails[$part],$qa);
            });
            if (!in_array($result,['sent','duplicate'],true)) return $part==='notice'?'notice_'.$result:$result;
        }
        return 'sent';
    }

    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        $saved=false;
        try {
            $user=IntranetPendingNoticeAccess::open();
            IntranetPendingNoticeAccess::assertPost('avisos-cursos-pendents-resposta.php');
            PendingNoticeQa::authorize($user);
            $qa=MailConfig::tpvIncidentQaRecipient();
            if (!$qa || PendingCourseDelivery::channel()!=='qa' || !PendingCourseNoticeHistory::storageAvailable()) throw new RuntimeException('RESPONSE_NOT_AVAILABLE',503);
            if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json') throw new RuntimeException('RESPONSE_JSON',415);
            $raw=file_get_contents('php://input',false,null,0,100001);
            if (!is_string($raw) || strlen($raw)>100000) throw new RuntimeException('RESPONSE_SIZE',413);
            try { $input=json_decode($raw,true,5,JSON_THROW_ON_ERROR); }
            catch (JsonException) { throw new RuntimeException('RESPONSE_JSON',400); }
            if (!is_array($input)) throw new RuntimeException('RESPONSE_INPUT',422);
            $input=self::input($input);
            $row=self::row($input);
            $id=$input['id_insc'];
            $signature=IntranetPendingCourseMailComposer::signatureFor($user);
            $message=self::draft($row,$signature,$qa);
            $hash=self::requestHash($input,$message['digest']);
            if ($input['action']==='preview') {
                $view=PendingCourseNoticeHistory::views($row,[$id])[$id]??null;
                if (!$view) throw new RuntimeException('RESPONSE_STORAGE',503);
                if ($view['version']!==$input['version'] || $view['state']==='REVIEW'
                    || (in_array($view['state'],['PENDING','NOTICE_PENDING'],true) && $view['text']!==$input['response'])
                    || (in_array($view['state'],['SENT','LEGACY'],true) && $view['text']===$input['response'])) {
                    throw new RuntimeException('RESPONSE_CONFLICT',409);
                }
                $token=bin2hex(random_bytes(24));
                $_SESSION['cur012_response_preview']=['token'=>$token,'hash'=>$hash,'expires'=>time()+600];
                echo json_encode(['ok'=>true,'id_insc'=>$id,'token'=>$token,'subject'=>$message['subject'],
                    'body_text'=>$message['body_text'],'saved'=>false,'email_sent'=>false],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                return;
            }
            $preview=$_SESSION['cur012_response_preview']??[];
            if (($preview['expires']??0)<time() || !hash_equals($preview['token']??'',$input['token'])
                || !hash_equals($preview['hash']??'',$hash)) throw new RuntimeException('RESPONSE_PREVIEW_STALE',409);
            $actor=trim($user->getUsuari()->get());
            if (!session_write_close()) throw new RuntimeException('RESPONSE_SESSION',503);
            $current=static fn()=>self::draft(self::row($input),$signature,$qa)['digest']===$message['digest'];
            $stored=PendingCourseNoticeHistory::record($row,$id,$input['version'],$input['response'],$message['digest'],$actor,null,$current);
            $saved=true;
            $profile=MailConfig::readSmtpProfile('autentificacioSecretaria');
            $result='profile';
            if ($profile) {
                require_once __DIR__.'/IntranetPrivateDependencies.php';
                $result=self::deliver($stored,$message,$qa,$profile,static fn()=>IntranetPrivateDependencies::newMailer(),
                    $current);
            }
            $view=PendingCourseNoticeHistory::views($row,[$id])[$id]??null;
            if (!$view || $view['version']!==$stored['event']['version']) throw new RuntimeException('RESPONSE_READBACK',503);
            echo json_encode(['ok'=>true,'id_insc'=>$id,'saved'=>true,'response'=>$view,'delivery'=>$result,
                'email_sent'=>$view['state']==='SENT'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            $code=(int)$e->getCode();
            if (!in_array($code,[400,401,403,404,405,409,413,415,422],true)) $code=503;
            http_response_code($code);
            error_log('INTRA_CUR012_RESPONSE code='.$code.' source='.basename($e->getFile()).':'.$e->getLine());
            echo json_encode(['ok'=>false,'saved'=>$saved,'status'=>$code===409?'CONFLICT':'UNAVAILABLE'],JSON_THROW_ON_ERROR);
        }
    }
}
