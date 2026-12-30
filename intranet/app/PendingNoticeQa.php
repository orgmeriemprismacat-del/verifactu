<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetPendingNoticeAccess.php';
require_once __DIR__.'/PendingCourseDelivery.php';
require_once __DIR__.'/IntranetPendingNoticeQaState.php';
require_once __DIR__.'/MailConfig.php';

/** Manual QA of the exact CUR012 preview. Never consumes the real queue or changes WEB. */
final class PendingNoticeQa
{
    public static function authorize(Usuari $user): void
    {
        if (getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')) {
            require_once __DIR__.'/IntranetRbacAuthorization.php';
            IntranetRbacAuthorization::withConnection(static function(IntranetRbacAuthorization $acl) use($user): void {
                $acl->assertUsernameRoute(IntranetRbacAuthorization::username($user),IntranetPendingNoticeAccess::ROUTE,'WRITE');
            });
        } else {
            require_once __DIR__.'/IntranetSectionAccess.php';
            IntranetSectionAccess::authorize(true,IntranetPendingNoticeAccess::ROUTE,IntranetSectionAccess::WRITE);
        }
        IntranetPendingNoticeAccess::assertSendRole($user);
    }

    public static function availability(Usuari $user): string
    {
        if (PendingCourseDelivery::channel()!=='qa') return PendingCourseDelivery::unavailableReason();
        try { self::authorize($user); }
        catch (Throwable $e) {
            return $e->getCode()===403 ? 'Cal permís d’edició i d’enviament per fer la prova.' : 'No s’han pogut verificar els permisos d’enviament.';
        }
        return '';
    }

    public static function matches(array $preview,string $batch,int $id,array $draft): bool
    {
        return $id>0 && ($draft['id_insc']??null)===$id && ($preview['expires']??0)>=time()
            && strlen($batch)===48 && hash_equals($preview['batch']??'',$batch)
            && hash_equals($preview['versions'][$id]??'',hash('sha256',serialize($draft)));
    }

    private static function send(array $draft, array $signature): string
    {
        $qa=MailConfig::tpvIncidentQaRecipient();
        // A DEV enrolment may itself use the test inbox. Only the server
        // configuration determines envelope and reply addresses.
        if (!$qa || PendingCourseDelivery::channel()!=='qa') return 'blocked';
        $profile=MailConfig::readSmtpProfile('autentificacioSecretaria');
        if (!$profile) return 'profile';
        [$from,$password,$name]=$profile;
        $private=dirname(__DIR__).'/private';
        $dir=$private.'/cur012';
        if (realpath($private)!==$private || (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir))
            || realpath($dir)!==$dir || !is_writable($dir)) return 'storage';

        try {
            require_once __DIR__.'/IntranetPrivateDependencies.php';
        } catch (Throwable) {
            return 'mailer';
        }
        return self::deliverPair($draft, $dir, $qa, $from, $password, $name,
            static fn() => IntranetPrivateDependencies::newMailer(),$signature);
    }

    private static function deliverPair(array $draft, string $dir, string $qa, string $from,
        string $password, string $name, callable $newMailer, array $signature = ['Secretaria de PrisMa','Secretaria']): string
    {
        $body=$draft['body_html'];
        if ($draft['payment']['requires_staff_review']) {
            $body.="<p>[DEV · Pagament en revisió. Sense instruccions de cobrament.]</p>";
        } elseif ($draft['payment']['append_payment_instructions']) {
            $body.="<p>[DEV · Import pendent ".htmlspecialchars((string)$draft['payment']['amount_due'],ENT_QUOTES,'UTF-8')." €. Sense enllaç de pagament validat.]</p>";
        }
        $body=IntranetPendingCourseMailComposer::signedHtml($body,$signature);
        $key=IntranetPendingNoticeQaState::key($draft);
        $state=IntranetPendingNoticeQaState::read($draft,dirname($dir));
        if ($state==='SENT') return 'duplicate';
        if ($state==='REVIEW') return 'review';
        if ($state==='UNAVAILABLE') return 'storage';
        if ($state==='NOT_SENT' && !IntranetPendingNoticeQaState::beginCopyFirst($dir,$key)) return 'storage';
        $sent=false;
        foreach (['copy'=>'Resguard de Secretaria','notice'=>'Alumne'] as $part=>$label) {
            // A confirmed older reservation is never rebuilt or resent.
            $claim="$dir/$key.$part.state";
            if (!is_link($claim) && is_file($claim) && @file_get_contents($claim,false,null,0,5)==='sent') continue;
            try {
                $mail=$newMailer();
                $mail->CharSet='UTF-8';
                $mail->Timeout=15;
                $mail->Subject='[DEV QA CUR012] '.$label.' · '.$draft['subject'];
                $mail->msgHTML("<p>PROVA DEV · $label</p>".$body);
                if (!MailConfig::configureTpvIncidentQa($mail,$from,$password,$from,$qa)
                    || !$mail->setFrom($from,$name,false) || !$mail->addReplyTo($qa,'QA DEV')
                    || !$mail->addAddress($qa,'QA DEV')) return $part==='copy'?'copy_blocked':'blocked';
            } catch (Throwable) {
                return $part==='copy' ? 'copy_blocked' : 'mailer';
            }
            $result=PendingCourseDelivery::once("$dir/$key.$part.state",
                static fn()=>MailConfig::sendCur012Qa($mail,$qa));
            if (!in_array($result,['sent','duplicate'],true)) return $part==='copy'?'copy_'.$result:$result;
            if ($result==='sent') $sent=true;
        }
        return $sent?'sent':'duplicate';
    }

    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        try {
            $user=IntranetPendingNoticeAccess::open();
            IntranetPendingNoticeAccess::assertPost('alumnes/sendMsgAvisCursosPendents.php');
            self::authorize($user);
            $raw=file_get_contents('php://input',false,null,0,1025);
            $input=json_decode((string)$raw,true,4);
            if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json'
                || strlen((string)$raw)>1024 || !is_array($input) || count($input)!==3
                || ($input['action']??null)!=='send_qa' || !is_string($input['batch']??null)
                || !is_int($input['id']??null) || $input['id']<1) throw new RuntimeException('INPUT',422);
            $id=$input['id'];
            $preview=$_SESSION['cur012_preview']??[];
            if (!isset($preview['versions'][$id])) throw new RuntimeException('STALE',409);
            require_once __DIR__.'/IntranetPendingCourseNoticeDraftReader.php';
            $draft=IntranetPendingCourseNoticeDraftReader::draft($id);
            if (!self::matches($preview,$input['batch'],$id,$draft)) throw new RuntimeException('STALE',409);
            $signature=IntranetPendingCourseMailComposer::signatureFor($user);
            if (!session_write_close()) throw new RuntimeException('SESSION',503);
            $status=self::send($draft,$signature);
            echo json_encode(['status'=>$status,'qa_notice_state'=>IntranetPendingNoticeQaState::read($draft)],JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            $code=(int)$e->getCode();
            http_response_code(in_array($code,[401,403,404,405,409,422],true)?$code:503);
            error_log('INTRA_CUR012_QA code='.$code.' source='.basename($e->getFile()).':'.$e->getLine());
            echo json_encode(['status'=>in_array($code,[409,422],true)?'stale':'blocked']);
        }
    }
}

