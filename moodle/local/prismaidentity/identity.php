<?php
// Signed machine-to-machine endpoint, independent of browser sessions.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);
require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/user/lib.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');

function prisma_identity_require($condition) {
    if (!$condition) {
        throw new RuntimeException('PRISMA_IDENTITY_CONFLICT');
    }
}
function prisma_identity_profile($u) {
    global $CFG;
    return [
        'id'=>(string)$u->id,'username'=>(string)$u->username,'email'=>(string)$u->email,
        'auth'=>(string)$u->auth,'deleted'=>(string)$u->deleted,'suspended'=>(string)$u->suspended,
        'mnethostid'=>(string)$u->mnethostid,'timemodified'=>(string)$u->timemodified,
        'idnumber'=>(string)$u->idnumber,'local_host'=>(string)$CFG->mnet_localhost_id
    ];
}
function prisma_identity_digest($value) {
    return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
}
function prisma_identity_inspect($username,$email) {
    global $DB;
    $accounts=[];$duplicates=[];
    foreach ($DB->get_records('user',['username'=>$username],'id ASC','*',0,3) as $u) {
        prisma_identity_require($u->username===$username&&!is_siteadmin($u->id)&&!isguestuser($u->id));
        $accounts[]=prisma_identity_profile($u);
    }
    foreach ($DB->get_records('user',['email'=>$email,'deleted'=>0],'id ASC','id',0,3) as $u) {
        $duplicates[]=(string)$u->id;
    }
    prisma_identity_require(count($accounts)<=2&&count($duplicates)<=2);
    return ['accounts'=>$accounts,'duplicates'=>$duplicates];
}
function prisma_identity_apply($p) {
    global $DB,$CFG;
    $id=(int)$p['account_id'];
    prisma_identity_require($id>0&&(string)$id===$p['account_id']&&preg_match('/^[a-f0-9-]{36}$/D',$p['operation_id'])
        &&preg_match('/^[a-f0-9]{64}$/D',$p['expected_fingerprint']));
    $operation=$p['operation_id'];$hash=prisma_identity_digest($p);
    // Row locks and ledger must be transactional; do not rely on MyISAM.
    prisma_identity_require($DB->get_dbfamily()==='mysql'&&preg_match('/^[a-zA-Z0-9_]+$/D',$CFG->prefix));
    foreach (['user','local_prismaidentity_work'] as $table) {
        $engine=$DB->get_field_sql('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',
            [$CFG->prefix.$table]);
        prisma_identity_require($engine==='InnoDB');
    }
    $tx=$DB->start_delegated_transaction();
    try {
        $u=$DB->get_record_sql('SELECT * FROM {user} WHERE id=? FOR UPDATE',[$id],MUST_EXIST);
        $profile=prisma_identity_profile($u);
        prisma_identity_require($profile['username']===$p['username']&&in_array($profile['auth'],['manual','email'],true)
            &&$profile['deleted']==='0'&&$profile['suspended']==='0'&&$profile['mnethostid']===$profile['local_host']
            &&!is_siteadmin($id)&&!isguestuser($id));
        $receipt=$DB->get_record('local_prismaidentity_work',['operationid'=>$operation]);
        if ($receipt) {
            prisma_identity_require($receipt->requesthash===$hash&&(int)$receipt->userid===$id
                &&in_array($receipt->state,['APPLIED','DONE'],true)&&$profile['email']===$p['email']);
        } else {
            prisma_identity_require(prisma_identity_digest($profile)===$p['expected_fingerprint']);
            $inspection=prisma_identity_inspect($p['username'],$p['email']);
            prisma_identity_require(count($inspection['accounts'])===1);
            foreach($inspection['duplicates'] as $other) prisma_identity_require($other===(string)$id);
            $patch=(object)['id'=>$id,'email'=>$p['email'],'timemodified'=>time()];
            // The campus owns validation, user_updated event and auth behavior.
            if (is_callable(['\\core\\user','update_user'])) {
                \core\user::update_user($patch,false,true);
            } else {
                user_update_user($patch,false,true);
            }
            $after=prisma_identity_profile($DB->get_record('user',['id'=>$id],'*',MUST_EXIST));
            prisma_identity_require($after['email']===$p['email']);
            foreach (['id','username','auth','deleted','suspended','mnethostid','idnumber','local_host'] as $field)
                prisma_identity_require($after[$field]===$profile[$field]);
            $receipt=(object)['operationid'=>$operation,'requesthash'=>$hash,'userid'=>$id,
                'state'=>'APPLIED','timecreated'=>time(),'timemodified'=>time()];
            $receipt->id=$DB->insert_record('local_prismaidentity_work',$receipt);
        }
        $tx->allow_commit();
    } catch (Throwable $e) {
        $tx->rollback($e);
        throw $e;
    }
    if ($receipt->state!=='DONE') {
        // After the DB commit, native session backend and MUC cache APIs.
        // On interruption the APPLIED receipt makes exactly this phase retryable.
        if (is_callable(['\\core\\session\\manager','destroy_user_sessions'])) {
            prisma_identity_require(\core\session\manager::destroy_user_sessions($id)!==false);
        } else {
            prisma_identity_require(\core\session\manager::kill_user_sessions($id)!==false);
        }
        \cache_helper::purge_all();
        $receipt->state='DONE';$receipt->timemodified=time();
        $DB->update_record('local_prismaidentity_work',$receipt);
    }
    $stored=$DB->get_record('local_prismaidentity_work',['operationid'=>$operation],'*',MUST_EXIST);
    prisma_identity_require($stored->state==='DONE'&&$stored->requesthash===$hash);
    prisma_identity_require($DB->get_field('user','email',['id'=>$id],MUST_EXIST)===$p['email']);
    return ['operation_id'=>$operation,'account_id'=>(string)$id,'state'=>'DONE','request_sha256'=>$hash];
}

$lock=null;$stage='AUTH';
try {
    $secret=getenv('PRISMA_IDENTITY_SECRET');
    $campus=getenv('PRISMA_IDENTITY_CAMPUS');
    $site=hash('sha256',$CFG->wwwroot.'|'.$CFG->dbname);
    prisma_identity_require(getenv('PRISMA_IDENTITY_ENV')==='development'
        &&getenv('PRISMA_IDENTITY_SITE_SHA256')===$site
        &&preg_match('/(?:^|_)dev(?:_|$)/i',$CFG->dbname)===1
        &&is_string($secret)&&strlen($secret)>=32&&in_array($campus,['CURRENT','OLD'],true)
        &&($_SERVER['REQUEST_METHOD']??'')==='POST'&&strpos($CFG->wwwroot,'https://')===0);
    $raw=file_get_contents('php://input',false,null,0,8193);
    $stamp=$_SERVER['HTTP_X_PRISMA_TIMESTAMP']??'';
    $mac=$_SERVER['HTTP_X_PRISMA_SIGNATURE']??'';
    prisma_identity_require(is_string($raw)&&strlen($raw)<=8192&&preg_match('/^[0-9]{10}$/D',$stamp)
        &&abs(time()-(int)$stamp)<=90&&hash_equals(hash_hmac('sha256',"identity-v1\n".$stamp."\n".$raw,$secret),$mac));
    $p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    prisma_identity_require(is_array($p)&&($p['site']??null)===$site&&($p['campus']??null)===$campus
        &&is_string($p['username']??null)&&strlen($p['username'])>0&&strlen($p['username'])<=100
        &&is_string($p['email']??null)&&strlen($p['email'])<=100&&validate_email($p['email']));
    $action=$p['action']??null;
    $keys=['site','campus','action','username','email'];
    if ($action==='apply') $keys=array_merge($keys,['account_id','expected_fingerprint','operation_id']);
    prisma_identity_require(count($p)===count($keys)&&!array_diff($keys,array_keys($p))&&in_array($action,['inspect','apply'],true));
    $stage='LOCK';
    $lock=\core\lock\lock_config::get_lock_factory('local_prismaidentity')->get_lock('identity-campus',5);
    prisma_identity_require($lock!==false&&$lock!==null);
    $stage=$action==='inspect'?'INSPECT':'APPLY';
    $result=$action==='inspect'?prisma_identity_inspect($p['username'],$p['email']):prisma_identity_apply($p);
    $body=json_encode(['ok'=>true,'site'=>$site,'campus'=>$campus,'result'=>$result],JSON_THROW_ON_ERROR);
    header('X-Prisma-Response: '.hash_hmac('sha256',"identity-response-v1\n".hash('sha256',$raw)."\n".$body,$secret));
    echo $body;
} catch (Throwable $e) {
    error_log('PRISMA_IDENTITY_OWNER stage='.$stage.' class='.get_class($e));
    http_response_code(409);
    echo '{"ok":false,"error":"PRISMA_IDENTITY_UNAVAILABLE"}';
} finally {
    if ($lock) $lock->release();
}
