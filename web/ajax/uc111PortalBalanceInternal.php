<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
if(($_SERVER['REQUEST_METHOD']??null)!=='POST'){
    header('Allow: POST');http_response_code(405);echo '{"ok":false}';return;
}
if(getenv('UC111_PORTAL_BALANCE_ENABLED')!=='1'){
    http_response_code(503);echo '{"ok":false}';return;
}
try{
    require_once dirname(__DIR__).'/inc/Uc111PortalBalanceSignedProtocol.php';
    require_once dirname(__DIR__).'/inc/SifNoviceHolderBalanceClient.php';
    require_once dirname(__DIR__).'/inc/Uc106VerifiedCampusAccess.php';
    require_once dirname(__DIR__).'/inc/PrismaPayUrls.php';
    require_once dirname(__DIR__).'/inc/WebDatabaseConfig.php';
    $host=parse_url(PrismaPayUrls::webBase(),PHP_URL_HOST);
    if(!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)
        ||($_SERVER['HTTP_HOST']??null)!==$host||($_SERVER['CONTENT_TYPE']??null)!=='application/json'){
        throw new RuntimeException('UC111_BALANCE_UNAVAILABLE',503);
    }
    $len=$_SERVER['CONTENT_LENGTH']??null;
    if(!is_string($len)||!ctype_digit($len)||(int)$len<1||(int)$len>1024){
        throw new RuntimeException('UC111_BALANCE_INVALID',422);
    }
    $raw=file_get_contents('php://input',false,null,0,1025);
    if(!is_string($raw)||strlen($raw)!==(int)$len)throw new RuntimeException('UC111_BALANCE_INVALID',422);
    $data=Uc111PortalBalanceSignedProtocol::verify($_SERVER,$raw);
    $principal=['origin'=>$data['moodle_origin'],'user_id'=>$data['moodle_user_id'],
        'username'=>$data['moodle_username']];
    $cfg=WebDatabaseConfig::read();
    $db=new mysqli($cfg['host'],$cfg['user'],$cfg['password'],$cfg['name'],$cfg['port']);
    if($db->connect_errno||!$db->set_charset('utf8mb4'))throw new RuntimeException('UC111_BALANCE_DB_UNAVAILABLE',503);
    $active=false;
    try {
        // FOR UPDATE requires the binding and enrollment to be InnoDB.
        $engine=$db->prepare("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','uc106_campus_enrollment_binding')");
        if($engine===false)throw new RuntimeException('UC111_BALANCE_SCHEMA_REQUIRED',503);
        try{
            if(!$engine->execute()||!$engine->store_result()||!$engine->bind_result($table,$kind)){
                throw new RuntimeException('UC111_BALANCE_SCHEMA_REQUIRED',503);
            }
            $tables=[];
            while($engine->fetch()===true)$tables[(string)$table]=strtoupper((string)$kind);
            if(count($tables)!==2||($tables['inscripcions']??null)!=='INNODB'
                ||($tables['uc106_campus_enrollment_binding']??null)!=='INNODB'){
                throw new RuntimeException('UC111_BALANCE_SCHEMA_REQUIRED',503);
            }
        }finally{$engine->close();}
        if(!$db->begin_transaction())throw new RuntimeException('UC111_BALANCE_DB_UNAVAILABLE',503);
        $active=true;
        $id=$data['id_insc'];
        Uc106VerifiedCampusAccess::assertBoundEnrollment($db,$principal,$id,true);
        $check=$db->prepare("SELECT CURS FROM inscripcions WHERE ID=? AND CURS='JASOM' LIMIT 2 FOR UPDATE");
        if($check===false)throw new RuntimeException('UC111_BALANCE_DB_UNAVAILABLE',503);
        try{
            if(!$check->bind_param('s',$id)||!$check->execute()||!$check->store_result()
                ||$check->num_rows!==1||!$check->bind_result($code)||$check->fetch()!==true
                ||$code!=='JASOM')throw new RuntimeException('UC111_BALANCE_NOT_AVAILABLE',409);
        }finally{$check->close();}
        $result=(new SifNoviceHolderBalanceClient())->read((int)$id);
        if(!$db->commit())throw new RuntimeException('UC111_BALANCE_DB_UNAVAILABLE',503);
        $active=false;
    }finally{
        if($active){try{$db->rollback();}catch(Throwable $ignored){}}
        $db->close();
    }
    echo json_encode(['ok'=>true,'balance'=>$result],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
}catch(Throwable $ignored){http_response_code(503);echo '{"ok":false}';}
