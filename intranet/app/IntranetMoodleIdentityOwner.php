<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioMoodle.php';
require_once __DIR__.'/ConnexioMoodleAntic.php';

/** Read-only reconciliation through the same two campus connections as the
 * original Intranet. Changes to Moodle are made in its existing native UI.
 * Never grant permission to modify a Moodle account or infer session clearance. */
final class IntranetMoodleIdentityOwner
{
    private static function fail():never
    { throw new RuntimeException('No es pot verificar el campus Moodle DEV. Revisa la connexió i el compte.',503); }

    private static function rows(mysqli $db,string $sql,?string $value=null):array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt) self::fail();
        try {
            if ($value!==null&&!$stmt->bind_param('s',$value)) self::fail();
            if (!$stmt->execute()) self::fail();
            $result=$stmt->get_result();
            if (!$result) self::fail();
            try { return $result->fetch_all(MYSQLI_ASSOC); }
            finally { $result->free(); }
        } finally { $stmt->close(); }
    }

    public static function inspect(string $campus,string $username,string $email):array
    {
        if (getenv('SIF_ENV')!=='development'||!in_array($campus,['CURRENT','OLD'],true)
            ||$username===''||strlen($username)>100||strlen($email)>100
            ||filter_var($email,FILTER_VALIDATE_EMAIL)===false) self::fail();
        $connection=null;
        try {
            $connection=$campus==='CURRENT'?new ConnexioMoodle():new ConnexioMoodleAntic();
            $connection->connectarBD();
            $db=$connection->connexio;
            $server=self::rows($db,'SELECT DATABASE() AS dbname, @@hostname AS servername, @@port AS serverport');
            if (count($server)!==1||$server[0]['dbname']!==$connection->nomBD
                ||!is_string($server[0]['servername'])||$server[0]['servername']==='') self::fail();
            $site=hash('sha256',json_encode(array_map('strval',$server[0]),JSON_THROW_ON_ERROR));
            $config=[];
            foreach (self::rows($db,"SELECT name,value FROM mdl_config WHERE name IN ('siteadmins','siteguest','mnet_localhost_id')") as $entry) {
                if (isset($config[$entry['name']])) self::fail();
                $config[$entry['name']]=(string)$entry['value'];
            }
            if (!preg_match('/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D',$config['siteadmins']??'')
                ||!preg_match('/^[1-9][0-9]*$/D',$config['mnet_localhost_id']??'')) self::fail();
            $accounts=[];
            foreach (self::rows($db,'SELECT id,username,email,auth,deleted,suspended,mnethostid,timemodified,idnumber FROM mdl_user WHERE username=? ORDER BY id LIMIT 3',$username) as $row) {
                $row=array_map('strval',$row);
                if ($row['username']!==$username||strtolower($row['username'])==='guest'
                    ||in_array($row['id'],explode(',',$config['siteadmins']),true)
                    ||$row['id']===($config['siteguest']??null)) self::fail();
                $accounts[]=$row+['local_host'=>$config['mnet_localhost_id']];
            }
            $duplicates=array_map('strval',array_column(self::rows($db,'SELECT id FROM mdl_user WHERE email=? AND deleted=0 ORDER BY id LIMIT 3',$email),'id'));
            if (count($accounts)>2||count($duplicates)>2) self::fail();
            return ['site'=>$site,'accounts'=>$accounts,'duplicates'=>$duplicates];
        } catch (Throwable $e) {
            // Do not leak credentials, SQL or a student's profile.
            error_log('INTRA_MOODLE_IDENTITY_READ_FAILED class='.get_class($e));
            self::fail();
        } finally { if ($connection!==null) $connection->desconectarBD(); }
    }

    public static function fingerprint(array $account):string
    {
        $profile=[];
        foreach (['id','username','email','auth','deleted','suspended','mnethostid','timemodified','idnumber','local_host'] as $field) {
            if (!is_string($account[$field]??null)) self::fail();
            $profile[$field]=$account[$field];
        }
        return hash('sha256',json_encode($profile,JSON_THROW_ON_ERROR));
    }

    /** Stable account identity after a native UI email change. Email and
     * timemodified may change; all other profile bindings must remain exact. */
    public static function identityFingerprint(array $account):string
    {
        self::fingerprint($account);
        return self::fingerprint(array_replace($account,['email'=>'','timemodified'=>'']));
    }

    public static function verified(array $inspection,array $expected,string $email):bool
    {
        if (($expected['method']??null)!=='LEGACY_MANUAL_V1'
            ||($inspection['site']??null)!==($expected['site']??null)
            ||count($inspection['accounts']??[])!==1) return false;
        $account=$inspection['accounts'][0];
        return $account['id']===$expected['account_id']&&$account['email']===$email
            &&self::identityFingerprint($account)===($expected['identity_fingerprint']??null)
            &&in_array($account['auth'],['manual','email'],true)
            &&$account['deleted']==='0'&&$account['suspended']==='0'
            &&$account['mnethostid']===$account['local_host'];
    }
}
