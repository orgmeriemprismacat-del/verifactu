<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Private DEV composition of the original Intranet notice data and HTML
 * with the SIF Secretaria SMTP profile. The UC071 driver and owner check
 * actual notice data before new effects; delivery requires committed COMMUNICATION_CONTEXT. */
final class TransitionalCourseChangePaidNoticeRuntime
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: paid course change notice runtime unavailable');
    }

    /** Validate the exact private release before executing any copied code.
     * The repository contains only the manifest/builder, not a second
     * independently editable copy of Template.php or its templates. */
    public static function verifyRelease(string $dir,array $manifest):void
    {
        $expected=[
            'app/CanviCursMail.php','app/IntranetCourseChangeFeeHistory.php','app/IntranetCourseChangeNotice.php','app/IntranetCourseChangeNoticeData.php',
            'app/IntranetCourseChangePreview.php','app/IntranetCourseChangeSmtp.php','app/IntranetCourseChangeWebScope.php','app/IntranetPrivateTemplatePath.php',
            'app/MailSMTPComvive.php','app/Template.php','app/Text.php',
            'templates/secretaria/canvi-curs/alumne.php','templates/secretaria/canvi-curs/assumpte-alumne.php',
            'templates/secretaria/canvi-curs/assumpte-tutor.php','templates/secretaria/canvi-curs/condicions.php',
            'templates/secretaria/canvi-curs/maneres-pagar.php','templates/secretaria/canvi-curs/pagament.php',
            'templates/secretaria/canvi-curs/tutor.php'];
        self::check(($manifest['schema']??null)==='UC071_PAID_NOTICE_RELEASE_V1'&&is_array($manifest['files']??null)
            &&array_keys($manifest['files'])===$expected&&realpath($dir)===$dir&&is_dir($dir)&&!is_link($dir)
            &&(fileperms($dir)&0077)===0);
        foreach ($manifest['files'] as $path=>$sha) {
            $file=$dir.'/'.$path;
            self::check(is_string($sha)&&preg_match('/^[a-f0-9]{64}$/D',$sha)===1
                &&realpath($file)===$file&&is_file($file)&&!is_link($file)
                &&(fileperms($file)&0077)===0&&hash_equals($sha,(string)hash_file('sha256',$file)));
        }
    }

    private static function assertLock(PDO $journal,PDO $db,int $origin,string $connection):void
    {
        $server=$journal->query('SELECT @@server_uuid')->fetchColumn();
        self::check(is_string($server)&&preg_match('/^[a-f0-9-]{36}$/Di',$server)===1
            &&!$journal->inTransaction()&&!$db->inTransaction()&&$journal!==$db
            &&$journal->query('SELECT DATABASE()')->fetchColumn()==='web_dev'
            &&$db->query('SELECT DATABASE()')->fetchColumn()==='web_dev'
            &&$server===$db->query('SELECT @@server_uuid')->fetchColumn()
            &&(string)$journal->query('SELECT CONNECTION_ID()')->fetchColumn()===$connection);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');
        self::check($q->execute(['intra-cc-command-2007:'.$origin])&&(string)$q->fetchColumn()===$connection);
    }

    /** Verify original sources equally before any new debit and at delivery. */
    private static function loadRelease():string
    {
        $root=dirname(__DIR__,2);$dir=$root.'/private/course-change-notice-release';
        $raw=file_get_contents($root.'/config/course-change-notice-release.json');
        self::check(is_string($raw));
        self::verifyRelease($dir,json_decode($raw,true,8,JSON_THROW_ON_ERROR));
        // Prevent accidental reuse of a different includes tree in this process.
        foreach (['CanviCursMail','IntranetCourseChangeFeeHistory','IntranetCourseChangeNotice','IntranetCourseChangeNoticeData',
            'IntranetCourseChangePreview','IntranetCourseChangeSmtp','IntranetCourseChangeWebScope','IntranetPrivateTemplatePath',
            'MailSMTPComvive','Template','Text'] as $class)
            if (class_exists($class,false)) {
                $defined=(new \ReflectionClass($class))->getFileName();
                self::check($defined===$dir.'/app/'.$class.'.php');
            }
        require_once $dir.'/app/IntranetCourseChangeNotice.php';
        require_once $dir.'/app/IntranetCourseChangeNoticeData.php';
        require_once $dir.'/app/IntranetCourseChangeSmtp.php';
        return $root;
    }

    /** Shared UC071-only reader for independent evidence capture. Reuse
     * the exact verified original template/data release; no send or PAY. */
    public static function originalDigest(PDO $db,array $request):string
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction());
        self::loadRelease();
        return \IntranetCourseChangeNoticeData::originalDigest($db,$request);
    }

    /** Read original decision-time digest under the preflight transaction.
     * No mail, PAY, journal or write is reachable from this method. */
    public static function assertOriginalDigest(PDO $db,array $request,array $approval):void
    {
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&is_string($approval['notice_data_sha256']??null)
            &&preg_match('/^[a-f0-9]{64}$/D',$approval['notice_data_sha256'])===1);
        self::check(hash_equals($approval['notice_data_sha256'],self::originalDigest($db,$request)));
    }

    public static function deliver(PDO $journal,PDO $db,array $context,array $request,\Closure $resolvePay):array
    {
        self::check(getenv('SIF_ENV')==='development'
            &&in_array($context['schema']??null,['UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','UC071_UNPAID_FISCAL_NOTICE_CONTEXT_V1'],true)
            &&is_int($context['origin']??null)&&$context['origin']>0
            &&$context['origin']===(int)$request['source_id']
            &&($request['operation_key']??null)!==null&&($request['actor']??null)!==null
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true));
        $connection=(string)$journal->query('SELECT CONNECTION_ID()')->fetchColumn();
        self::check(preg_match('/^[1-9][0-9]{0,19}$/D',$connection)===1);
        $lock=static fn()=>self::assertLock($journal,$db,$context['origin'],$connection);
        $lock();
        $root=self::loadRelease();
        $smtp=null;
        $openSmtp=static function()use(&$smtp,$db,$root):\IntranetCourseChangeSmtp {
            return $smtp??=\IntranetCourseChangeSmtp::openForSif($db,$root.'/private/course-change-smtp');
        };
        $event=$context['event'];
        $result=\IntranetCourseChangeNotice::deliver($db,$event,
            static function(string $id)use($context,$lock):array {
                $lock();self::check($id===$context['event']);return $context;
            },
            static function(string $id)use($db,$context,$request,$lock,$openSmtp):array {
                $lock();self::check($id===$context['event']);
                $fields=\IntranetCourseChangeNoticeData::read($db,$context,$request);
                if ($fields['recipients']!==[]) $openSmtp()->assertRecipients($fields['recipients']);
                return $fields;
            },
            static function(string $id,int $destination,int $idpag,string $email,int $due)use($lock,$resolvePay):string {
                $lock();return $resolvePay($id,$destination,$idpag,$email,$due);
            },
            static function(string $id,string $manifest,array $job,string $natural)use($lock,$openSmtp):string {
                $lock();return $openSmtp()->send($id,$manifest,$job,$natural);
            },
            static function(string $id,string $manifest)use($lock,$openSmtp):array {
                $lock();return $openSmtp()->lookup($id,$manifest);
            });
        $lock();
        return $result;
    }
}
