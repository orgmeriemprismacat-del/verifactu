<?php
declare(strict_types=1);
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

/** Remembers only the already validated original access capability, never creates one.
 * Isolated host-only session; bounded entries/TTL; no token, IDPAG or order in the URL or JS.
 */
final class PayReturnNavigation
{
    private const NAME='PRISMA_PAY_NAVIGATION';
    private const ROUTES=['course'=>'pagament','group'=>'pagaments','gift'=>'regal/pagament'];
    private const TTL=1800;
    private static function host():bool
    {
        try {return ($_SERVER['HTTP_HOST']??'')===parse_url(PrismaPayUrls::base(),PHP_URL_HOST);}
        catch (Throwable) {return false;}
    }
    private static function tokenShape(mixed $token):bool
    {
        return is_string($token)&&strlen($token)<=2048&&preg_match('#^[A-Za-z0-9._~+/=-]+$#D',$token)===1;
    }
    private static function session(bool $read):bool
    {
        if (!self::host()||session_status()!==PHP_SESSION_NONE||headers_sent()) return false;
        $cookie=$_COOKIE[self::NAME]??null;
        $valid=is_string($cookie)&&preg_match('/^[A-Za-z0-9,-]{16,128}$/D',$cookie)===1;
        if ($read&&!$valid) return false;
        ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.use_trans_sid','0');
        session_name(self::NAME);session_id($valid?$cookie:'');
        session_set_cookie_params(['lifetime'=>0,'path'=>'/','domain'=>'','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        return @session_start(['read_and_close'=>$read]);
    }
    public static function capture(string $kind,int $id,string $token):void
    {
        if (!isset(self::ROUTES[$kind])||$id<=0||!self::tokenShape($token)) return;
        $oldName=session_name();$oldId=session_id();
        try {
            if (!self::session(false)) return;
            $entries=is_array($_SESSION['entries']??null)?$_SESSION['entries']:[];
            foreach($entries as $key=>$entry)if(!is_array($entry)||($entry['expires']??0)<=time())unset($entries[$key]);
            unset($entries[$kind.':'.$id]);
            while(count($entries)>=8)array_shift($entries);
            $entries[$kind.':'.$id]=['token'=>$token,'expires'=>time()+self::TTL];
            $_SESSION['entries']=$entries;
            session_write_close();
        } catch(Throwable) {if(session_status()===PHP_SESSION_ACTIVE&&session_name()===self::NAME)session_write_close();}
        finally {if(session_status()===PHP_SESSION_NONE&&!headers_sent()){session_name($oldName);session_id($oldId);}}
    }
    public static function token(string $kind,int $id):?string
    {
        if (!isset(self::ROUTES[$kind])||$id<=0)return null;
        $oldName=session_name();$oldId=session_id();
        try {
            if(!self::session(true))return null;
            $entry=$_SESSION['entries'][$kind.':'.$id]??null;
            return is_array($entry)&&($entry['expires']??0)>time()&&self::tokenShape($entry['token']??null)?$entry['token']:null;
        } catch(Throwable){return null;}
        finally {if(session_status()===PHP_SESSION_NONE&&!headers_sent()){session_name($oldName);session_id($oldId);}}
    }
    public static function link(string $reader,int $id,string $view):?string
    {
        $kind=match($reader){'course'=>'course','gift'=>'gift','group','pack','recipient'=>'group',default=>null};
        if ($kind===null||preg_match('/^[a-f0-9]{32}$/D',$view)!==1||self::token($kind,$id)===null)return null;
        return '/respostaRetornPagament.php?kind='.$reader.'&view='.$view;
    }
    public static function eligible(array $p):bool
    {
        return in_array($p['status']??null,['CONFIRMED','PARTIAL_CONFIRMED'],true)
            || in_array($p['return_state']??null,['BANK_CANCELLED','DENIED_VERIFIED','SUPERSEDED','EXPIRED_LOCAL','PENDING_LOCAL'],true)
            || (($p['status']??null)==='CANCELLED'&&($p['retry_verified']??false)===true);
    }
    public static function redirect(string $kind,int $id):void
    {
        $token=self::token($kind,$id);
        if ($token===null)throw new RuntimeException('RETURN_ACCESS_EXPIRED');
        $prefix=self::ROUTES[$kind];
        $endpoint=\Prisma\Sif\Http\PayBrowserPrivacy::TOKEN_ROUTES[$prefix];
        $view=bin2hex(random_bytes(8));
        if(!setcookie(\Prisma\Sif\Http\PayBrowserPrivacy::cookieName($endpoint,$view),$token,
            \Prisma\Sif\Http\PayBrowserPrivacy::cookieOptions($endpoint)))throw new RuntimeException('RETURN_ACCESS_UNAVAILABLE');
        // Original checkout will validate the original access token, OTP, revocation and balance again.
        header('Location: /'.$prefix.'/?view='.$view,true,303);
    }
}
