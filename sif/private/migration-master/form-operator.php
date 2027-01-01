<?php
declare(strict_types=1);
// PAY PROD operator authentication only. No engine, lot, queue, flag or DB access.
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);

final class MigrationProdOperatorForm
{
    const HOST='pay.prisma.cat';
    const COOKIE='__Host-PrismaLotsProdOperator';
    const TTL=900;
    const WINDOW=300;
    const PER_PEER=8;
    const TOTAL=60;
    const LOGIN='prod_operator_login';
    const FORM_CSRF='prod_operator_csrf';
    static function need(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    // GET filters only: keep the original no-query contract on every POST.
    // Validate raw pairs (no PHP key normalization, arrays, duplicate keys,
    // percent-encoded separators, arbitrary arguments, or URL credentials).
    static function readQuery(string $query):bool{
        if($query==='')return true;
        if(strlen($query)>256)return false;
        $rules=['inc_reason'=>'/^[A-Z][A-Z0-9_]{1,79}$/D','inc_page'=>'/^[1-9][0-9]{0,5}$/D',
            'inc_idpag'=>'/^[1-9][0-9]{0,9}$/D','utm_source'=>'/^chatgpt\\.com$/D'];
        $seen=[];
        foreach(explode('&',$query) as $part){
            $pair=explode('=',$part,2);
            if(count($pair)!==2)return false;
            [$key,$value]=$pair;
            if(!isset($rules[$key])||isset($seen[$key])||preg_match($rules[$key],$value)!==1)return false;
            $seen[$key]=true;
        }
        return true;
    }
    static function origin(array $server):bool{
        if(($server['HTTPS']??null)!=='on'||($server['HTTP_HOST']??null)!==self::HOST)return false;
        $query=$server['QUERY_STRING']??'';
        if(!is_string($query))return false;
        return match($server['REQUEST_METHOD']??null){
            'GET'=>self::readQuery($query),
            'POST'=>$query==='',
            default=>false
        };
    }
    static function config(array $c):bool{
        return ($c['environment']??null)==='production'&&getenv('SIF_ENV')==='production'
            &&empty($c['form_readonly'])&&is_string($c['user']??null)&&$c['user']!==''&&$c['user']!=='cron-migracio'
            &&strlen($c['user'])<=256&&!preg_match('/[\x00-\x1f\x7f]/',$c['user'])
            &&is_string($c['password_hash']??null)&&$c['password_hash']!==''&&password_get_info($c['password_hash'])['algo']!==null
            &&is_string($c['run']??null)&&is_string($c['scope']??null)&&is_string($c['state']??null);
    }
    static function binding(array $c):string{
        // No plaintext credential or raw password hash stored in the session.
        return hash('sha256',serialize([self::HOST,$c['environment'],$c['user'],$c['password_hash'],$c['run'],$c['scope'],$c['state']]));
    }
    static function token(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    static function authorized(array $c,array $server,array $session,bool $cookiePresent,int $now):bool{
        $login=$session[self::LOGIN]??null;
        return self::config($c)&&self::origin($server)&&$cookiePresent&&is_array($login)
            &&self::token($login['binding']??null)&&hash_equals(self::binding($c),$login['binding'])
            &&is_int($login['expires']??null)&&$login['expires']>$now&&$login['expires']<=$now+self::TTL
            &&self::token($session[self::FORM_CSRF]??null)&&self::token($session['token']??null);
    }
    static function formPost(array $server,array $post,array $session,string $action,bool $cookiePresent):bool{
        $keys=array_keys($post);sort($keys,SORT_STRING);
        $expected=$action==='login'?['action','operator','password','token']:['action','token'];
        return in_array($action,['login','logout'],true)&&$keys===$expected&&$cookiePresent&&self::origin($server)
            &&($server['REQUEST_METHOD']??null)==='POST'&&($server['HTTP_ORIGIN']??null)==='https://'.self::HOST
            &&($post['action']??null)===$action&&self::token($post['token']??null)
            &&self::token($session[self::FORM_CSRF]??null)&&hash_equals($session[self::FORM_CSRF],$post['token']);
    }
    static function password(array $c,array $post):bool{
        if(!self::config($c)||!is_string($post['operator']??null)||strlen($post['operator'])>256
            ||!is_string($post['password']??null)||strlen($post['password'])<20||strlen($post['password'])>3072
            ||preg_match('/[\x00-\x1f\x7f]/',$post['operator'].$post['password']))return false;
        // The previous Basic check and the DEV form both require a long secret.
        // Never allow a password truncated by bcrypt to authenticate.
        if(password_get_info($c['password_hash'])['algoName']==='bcrypt'&&strlen($post['password'])>72)return false;
        $valid=password_verify($post['password'],$c['password_hash']);
        return $valid&&hash_equals($c['user'],$post['operator'])&&$post['operator']!=='cron-migracio';
    }
    static function newSession(array $c,int $now):array{
        return [self::LOGIN=>['binding'=>self::binding($c),'expires'=>$now+self::TTL],
            self::FORM_CSRF=>bin2hex(random_bytes(32)),'token'=>bin2hex(random_bytes(32))];
    }
    // Reserve BEFORE password_verify. Shared, bounded throttle cannot be reset by
    // changing the session cookie. Do not retain IPs, credentials or logs of inputs.
    static function reserveAttempt(?array $state,string $peer,int $now):array{
        self::need(self::token($peer)&&$now>=0,'PROD_FORM_RATE');
        $window=$now-$now%self::WINDOW;
        if($state===null)$state=['window'=>$window,'total'=>0,'peers'=>[]];
        self::need(is_int($state['window']??null)&&$state['window']>=0&&$state['window']%self::WINDOW===0
            &&$state['window']<=$window&&is_int($state['total']??null)&&$state['total']>=0&&$state['total']<=self::TOTAL
            &&is_array($state['peers']??null)&&count($state['peers'])<=self::TOTAL,'PROD_FORM_RATE');
        $sum=0;foreach($state['peers'] as $key=>$n){self::need(self::token($key)&&is_int($n)&&$n>=1&&$n<=self::PER_PEER,'PROD_FORM_RATE');$sum+=$n;}
        self::need($sum===$state['total'],'PROD_FORM_RATE');
        if($state['window']<$window)$state=['window'=>$window,'total'=>0,'peers'=>[]];
        if($state['total']>=self::TOTAL||($state['peers'][$peer]??0)>=self::PER_PEER)return [$state,false];
        $state['total']++;$state['peers'][$peer]=($state['peers'][$peer]??0)+1;
        return [$state,true];
    }
    static function privateFile(string $p):bool{
        clearstatcache(true,$p);
        return is_file($p)&&!is_link($p)&&realpath($p)===$p&&(fileperms($p)&0077)===0;
    }
    static function reserve(string $private,array $c,array $server,int $now):bool{
        self::need(realpath($private)===$private&&is_dir($private),'PROD_FORM_RATE_DIR');
        $ip=$server['REMOTE_ADDR']??null;
        self::need(is_string($ip)&&filter_var($ip,FILTER_VALIDATE_IP)!==false,'PROD_FORM_PEER');
        $packed=inet_pton($ip);self::need(is_string($packed),'PROD_FORM_PEER');
        // Trust only the direct connection's REMOTE_ADDR, not client-supplied forwarding headers.
        $peer=hash_hmac('sha256',$packed,self::binding($c));
        $dir=$private.'/migration-operator-auth-data';umask(0077);
        self::need(!is_link($dir)&&(is_dir($dir)||@mkdir($dir,0700)||is_dir($dir))
            &&realpath($dir)===$dir&&(fileperms($dir)&0077)===0,'PROD_FORM_RATE_DIR');
        $lockPath=$dir.'/lock';$statePath=$dir.'/rate.json';
        self::need(!is_link($lockPath)&&(!file_exists($lockPath)||self::privateFile($lockPath)),'PROD_FORM_RATE_LOCK');
        $lock=@fopen($lockPath,'x+');$created=is_resource($lock);
        if(!$created)$lock=@fopen($lockPath,'c');
        self::need(is_resource($lock),'PROD_FORM_RATE_LOCK');
        $tmp=null;
        try{
            if($created)self::need(chmod($lockPath,0600),'PROD_FORM_RATE_LOCK');
            self::need(self::privateFile($lockPath)&&flock($lock,LOCK_EX|LOCK_NB),'PROD_FORM_RATE_LOCK');
            $old=null;
            if(file_exists($statePath)||is_link($statePath)){
                self::need(self::privateFile($statePath)&&filesize($statePath)>0&&filesize($statePath)<=16384,'PROD_FORM_RATE_FILE');
                $old=json_decode(file_get_contents($statePath),true,16,JSON_THROW_ON_ERROR);
                self::need(is_array($old),'PROD_FORM_RATE_FILE');
            }
            [$next,$allowed]=self::reserveAttempt($old,$peer,$now);
            if(!$allowed)return false;
            $tmp=tempnam($dir,'rate-');$data=json_encode($next,JSON_THROW_ON_ERROR);
            self::need(is_string($tmp)&&chmod($tmp,0600)&&file_put_contents($tmp,$data,LOCK_EX)===strlen($data)
                &&rename($tmp,$statePath),'PROD_FORM_RATE_FILE');
            return true;
        }finally{
            if(is_string($tmp)&&is_file($tmp))unlink($tmp);
            fclose($lock);
        }
    }
    static function escape(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    static function loginPage(string $csrf,string $error=''):void{
        $h=[self::class,'escape'];
        ?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Migració · PAY PROD</title><style>
body{font:16px/1.5 system-ui;background:#f2f6fa;color:#183047;margin:5vh auto;padding:0 1rem;max-width:32rem}
form{padding:1.4rem;background:white;border-radius:12px;margin:1rem 0}label{display:block;margin:.7rem 0}input,button{box-sizing:border-box;font:inherit;padding:.6rem;border:1px solid #264a69;border-radius:6px}input:not([type=hidden]){display:block;width:100%;margin-top:.25rem}button{color:white;background:#154562;cursor:pointer}p[role=alert]{color:#943312}
</style></head><body><main><h1>Migració · PAY PROD</h1>
<form method="post" action="./migracio.php">
<h2>Accés privat</h2>
<?php if($error!==''):?><p role="alert"><?=$h($error)?></p><?php endif;?>
<input type="hidden" name="action" value="login">
<input type="hidden" name="token" value="<?=$h($csrf)?>">
<label>Usuari <input name="operator" autocomplete="username" required maxlength="256"></label>
<label>Clau del panell <input name="password" type="password" autocomplete="current-password" required maxlength="3072"></label>
<button type="submit">Entra</button></form></main></body></html>
        <?php
    }
    static function logoutForm(string $html,string $csrf):string{
        self::need(self::token($csrf),'PROD_FORM_SESSION');
        $p=strpos($html,'</h1>');if($p===false)return $html;
        $form='<form method="post" action="./migracio.php" style="padding:.5rem;margin:.5rem 0;background:transparent">'
            .'<input type="hidden" name="action" value="logout"><input type="hidden" name="token" value="'.self::escape($csrf).'">'
            .'<button type="submit">Tanca la sessió</button></form>';
        return substr_replace($html,$form,$p+5,0);
    }
    /** Null = login/logout/denial fully handled; never fall through into the migrator.
     * Authorized GET/POST returns with the session open for the ORIGINAL action boundary. */
    static function route(array $c,array $server,array $post,string $private):?array{
        self::need(self::config($c)&&self::origin($server),'PROD_FORM_ORIGIN');
        self::need(session_status()===PHP_SESSION_NONE&&session_name(self::COOKIE)!==false&&session_name()===self::COOKIE,'PROD_FORM_SESSION');
        $cookiePresent=isset($_COOKIE[self::COOKIE]);
        self::need(session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'use_trans_sid'=>0,'cookie_secure'=>1,
            'cookie_httponly'=>1,'cookie_samesite'=>'Strict','cookie_path'=>'/','cookie_domain'=>'','cookie_lifetime'=>0]),'PROD_FORM_SESSION');
        $now=time();$method=$server['REQUEST_METHOD'];$action=$post['action']??null;
        $authorized=self::authorized($c,$server,$_SESSION,$cookiePresent,$now);
        $error='';$code=200;
        if($method==='POST'&&in_array($action,['login','logout'],true)){
            if(!self::formPost($server,$post,$_SESSION,$action,$cookiePresent)){
                // No token minted on POST is ever accepted for this request.
                $error='Sessió o origen no vàlids. Torna a entrar.';$code=403;
            }elseif($action==='logout'){
                $_SESSION=[];self::need(session_regenerate_id(true),'PROD_FORM_SESSION');
                self::need(session_write_close(),'PROD_FORM_SESSION');header('Location: ./migracio.php',true,303);return null;
            }elseif(!self::reserve($private,$c,$server,$now)){
                $error='Massa intents. Espera uns minuts i torna-ho a provar.';$code=429;
            }elseif(self::password($c,$post)){
                $_SESSION=[];self::need(session_regenerate_id(true),'PROD_FORM_SESSION');
                $_SESSION=self::newSession($c,time());
                self::need(session_write_close(),'PROD_FORM_SESSION');header('Location: ./migracio.php',true,303);return null;
            }else{
                $error='Usuari o clau incorrectes.';$code=401;
                error_log('MIGRATION_PROD_FORM_AUTH_REJECTED');
            }
            // Never route login/logout POSTs to the action dispatcher, even if a session was valid.
        }elseif($authorized){
            return ['cookie_present'=>$cookiePresent,'form_token'=>$_SESSION[self::FORM_CSRF]];
        }elseif($method==='POST'){
            $error='La sessió ha caducat. Torna a entrar; l’acció no s’ha executat.';$code=401;
        }
        // Unauthenticated or failed form request: discard any previous action token.
        $_SESSION=[];self::need(session_regenerate_id(true),'PROD_FORM_SESSION');
        $csrf=$_SESSION[self::FORM_CSRF]=bin2hex(random_bytes(32));
        self::need(session_write_close(),'PROD_FORM_SESSION');
        header_remove('WWW-Authenticate');http_response_code($code);self::loginPage($csrf,$error);
        return null;
    }
}
