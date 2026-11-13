<?php
declare(strict_types=1);

/**
 * UC029: isolated host-only WEB session for a Moodle holder proof.
 * A backend HMAC acknowledgement is NEVER sufficient to log in a browser.
 */
final class Uc029BrowserCreditSession
{
    private const NAME = 'UC029DEV';
    private const MAX_VERIFIED_SECONDS = 600;

    public static function open(): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('WEB_DB_NAME') !== 'web_dev'
            || getenv('WEB_CREDIT_BALANCE_MODE') !== 'real'
            || getenv('WEB_UC029_BROWSER_LOGIN_ENABLED') !== '1'
            || ($_SERVER['HTTP_HOST'] ?? null) !== 'web-dev.prisma.cat'
            || !in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')),['on','1'],true)) {
            throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (session_name() !== self::NAME) {
                throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
            }
            return;
        }
        if (headers_sent()) throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        ini_set('session.use_strict_mode','1');
        ini_set('session.use_only_cookies','1');
        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax'
        ]);
        if (!session_start()) throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
    }

    public static function begin(string $courseCode, string $returnPath): string
    {
        self::open();
        $expected = getenv('WEB_UC029_DEV_BALANCE_COURSE_CODE');
        if (!is_string($expected) || !hash_equals($expected,$courseCode)
            || preg_match('/^[A-Z0-9_-]{2,32}$/D',$courseCode)!==1) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        self::assertReturnPath($returnPath);
        if (!session_regenerate_id(true)) throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        $state=bin2hex(random_bytes(32));
        unset($_SESSION['UC029_VERIFIED']);
        $_SESSION['UC029_LOGIN']=[
            'state_hash'=>hash('sha256',$state),
            'course_code'=>$courseCode,
            'expires_at'=>time()+120,
            'return_path'=>$returnPath,
        ];
        session_write_close();
        return $state;
    }

    /** The opaque code must not be consumed without the original browser. */
    public static function assertPendingState(string $state): void
    {
        self::open();
        $pending=$_SESSION['UC029_LOGIN']??null;
        if (!is_array($pending) || !is_int($pending['expires_at']??null)
            || time()>=$pending['expires_at']
            || !is_string($pending['state_hash']??null)
            || !hash_equals($pending['state_hash'],Uc029BrowserCreditProtocol::state($state))) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        session_write_close();
    }

    public static function complete(string $state, array $claim): string
    {
        self::open();
        $pending=$_SESSION['UC029_LOGIN']??null;
        if (!is_array($pending) || !is_int($pending['expires_at']??null)
            || time()>=$pending['expires_at'] || !is_string($pending['state_hash']??null)
            || !hash_equals($pending['state_hash'],Uc029BrowserCreditProtocol::state($state))
            || ($claim['course_code']??null)!==($pending['course_code']??null)
            || ($claim['state_sha256']??null)!==$pending['state_hash']
            || ($claim['env']??null)!=='development'
            || ($claim['aud']??null)!=='web-dev.prisma.cat'
            || !is_string($claim['moodle_user_id']??null)
            || !is_string($claim['moodle_username']??null)
            || ($claim['origin']??null)!==getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN')) {
            unset($_SESSION['UC029_LOGIN'],$_SESSION['UC029_VERIFIED']);
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        $return=$pending['return_path']??'/';
        self::assertReturnPath($return);
        if (!session_regenerate_id(true)) throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        $_SESSION['UC029_VERIFIED']=[
            'environment'=>'development',
            'campus_origin'=>$claim['origin'],
            'moodle_user_id'=>$claim['moodle_user_id'],
            'moodle_username'=>$claim['moodle_username'],
            'course_code'=>$claim['course_code'],
            'expires_at'=>time()+self::MAX_VERIFIED_SECONDS,
        ];
        unset($_SESSION['UC029_LOGIN']);
        session_write_close();
        return $return;
    }

    /** Only trusted server-side claims; no student input is consumed here. */
    public static function current(string $course): array
    {
        self::open();
        $holder=$_SESSION['UC029_VERIFIED']??null;
        if (!is_array($holder)
            || !is_int($holder['expires_at']??null)
            || time()>=$holder['expires_at']
            || ($holder['course_code']??null)!==$course
            || ($holder['environment']??null)!=='development'
            || ($holder['campus_origin']??null)!==getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN')) {
            unset($_SESSION['UC029_VERIFIED']);
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        $keys=['environment','campus_origin','moodle_user_id','moodle_username','course_code'];
        $result=[];
        foreach ($keys as $key) {
            if (!is_string($holder[$key]??null)) {
                throw new RuntimeException('UC029_BROWSER_DENIED',403);
            }
            $result[$key]=$holder[$key];
        }
        session_write_close();
        return $result;
    }

    public static function returnPathFromReferrer(mixed $referrer): string
    {
        if (!is_string($referrer)) throw new RuntimeException('UC029_BROWSER_DENIED',403);
        $parts=parse_url($referrer);
        if (!is_array($parts)||($parts['scheme']??null)!=='https'
            || ($parts['host']??null)!=='web-dev.prisma.cat'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || !is_string($parts['path']??null)) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        self::assertReturnPath($parts['path']);
        return $parts['path'];
    }

    private static function assertReturnPath(string $path): void
    {
        if (preg_match('#^/inscripcions/[a-z0-9/_-]{2,180}$#D',$path)!==1
            || str_contains($path,'..') || str_contains($path,'//')) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
    }
}
