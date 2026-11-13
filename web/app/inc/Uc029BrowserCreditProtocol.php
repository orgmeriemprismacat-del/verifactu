<?php
declare(strict_types=1);

/**
 * One-time, short-lived Moodle -> WEB browser ticket handoff.
 * Signed assertions move ONLY server-to-server; the browser gets a random
 * single-use code bound to its existing WEB session state.
 */
final class Uc029BrowserCreditProtocol
{
    public const PATH = '/ajax/uc029BrowserTicketInternal.php';
    public const PURPOSE = 'UC029_BROWSER_CREDIT_TICKET_V1';
    public const TTL = 90;

    /** @return array{body:string,signature:string} */
    public static function issue(
        array $principal,
        string $course,
        string $state,
        string $secret,
        ?int $at = null,
        ?string $nonce = null
    ): array {
        self::secret($secret);
        self::context($principal, $course, $state);
        $at ??= time();
        $nonce ??= bin2hex(random_bytes(16));
        if ($at < 1700000000 || $at > 4102444800
            || preg_match('/^[a-f0-9]{32}$/D', $nonce) !== 1) {
            throw new RuntimeException('UC029_BROWSER_UNAVAILABLE', 503);
        }
        $claim = [
            'v'=>1, 'purpose'=>self::PURPOSE, 'env'=>'development',
            'aud'=>'web-dev.prisma.cat', 'origin'=>$principal['origin'],
            'moodle_user_id'=>$principal['user_id'],
            'moodle_username'=>$principal['username'],
            'course_code'=>$course,
            'state_sha256'=>hash('sha256', $state),
            'iat'=>$at, 'exp'=>$at+self::TTL, 'nonce'=>$nonce,
        ];
        $body = json_encode($claim, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($body)>1024) throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        return ['body'=>$body,'signature'=>self::sign($body,$secret)];
    }

    /** @return array<string,mixed> */
    public static function verify(
        string $body,
        string $signature,
        string $secret,
        string $expectedCampusOrigin,
        ?int $now = null
    ): array {
        self::secret($secret);
        if (strlen($body)<100 || strlen($body)>1024
            || preg_match('/^[a-f0-9]{64}$/D', $signature)!==1
            || !hash_equals(self::sign($body,$secret),$signature)) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        try { $claim=json_decode($body,true,12,JSON_THROW_ON_ERROR); }
        catch (Throwable $error) { throw new RuntimeException('UC029_BROWSER_DENIED',403); }
        if (!is_array($claim)||array_is_list($claim)) throw new RuntimeException('UC029_BROWSER_DENIED',403);
        $keys=array_keys($claim); sort($keys);
        $expected=['v','purpose','env','aud','origin','moodle_user_id',
            'moodle_username','course_code','state_sha256','iat','exp','nonce'];
        sort($expected);
        $now ??= time();
        if ($keys!==$expected || ($claim['v']??null)!==1
            || $claim['purpose']!==self::PURPOSE
            || $claim['env']!=='development'
            || $claim['aud']!=='web-dev.prisma.cat'
            || $claim['origin']!==$expectedCampusOrigin
            || !is_int($claim['iat']) || !is_int($claim['exp'])
            || $claim['exp']-$claim['iat']!==self::TTL
            || $now<$claim['iat']-5 || $now>=$claim['exp']
            || !is_string($claim['nonce'])
            || preg_match('/^[a-f0-9]{32}$/D',$claim['nonce'])!==1
            || !is_string($claim['state_sha256'])
            || preg_match('/^[a-f0-9]{64}$/D',$claim['state_sha256'])!==1) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        self::context(
            ['origin'=>$claim['origin'],'user_id'=>$claim['moodle_user_id'],
                'username'=>$claim['moodle_username']],
            $claim['course_code'],
            str_repeat('a',64)
        );
        return $claim;
    }

    public static function state(string $state): string
    {
        if (preg_match('/^[a-f0-9]{64}$/D',$state)!==1) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
        return hash('sha256',$state);
    }

    private static function context(array $principal,string $course,string $state): void
    {
        $origin=getenv('PRISMA_CAMPUS_EXPECTED_ORIGIN');
        if (!is_string($origin)||$origin===''||$origin==='https://campus.prisma.cat'
            || ($principal['origin']??null)!==$origin
            || !is_string($principal['user_id']??null)
            || preg_match('/^[1-9][0-9]{0,17}$/D',$principal['user_id'])!==1
            || !is_string($principal['username']??null)
            || $principal['username']===''||strlen($principal['username'])>100
            || trim($principal['username'])!==$principal['username']
            || preg_match('/[\x00-\x20\x7f]/',$principal['username'])
            || !is_string($course)
            || preg_match('/^[A-Z0-9_-]{2,32}$/D',$course)!==1
            || preg_match('/^[a-f0-9]{64}$/D',$state)!==1) {
            throw new RuntimeException('UC029_BROWSER_DENIED',403);
        }
    }

    private static function sign(string $body,string $secret): string
    {
        return hash_hmac('sha256', implode("\n", [
            self::PURPOSE,'POST',self::PATH,hash('sha256',$body)
        ]),$secret);
    }

    private static function secret(string $secret): void
    {
        if (strlen($secret)<32||strlen($secret)>4096) {
            throw new RuntimeException('UC029_BROWSER_UNAVAILABLE',503);
        }
    }
}
