<?php

declare(strict_types=1);
if(class_exists('mysqli',false)){fwrite(STDERR,"Requires php -n\n");exit(2);}
final class ConnectionResult {
    public bool $freed=false;private int $cursor=0;
    public function __construct(private array $rows) {}
    public function fetch_assoc():?array {return $this->rows[$this->cursor++]??null;}
    public function free():void {$this->freed=true;}
}
if(!class_exists('mysqli',false)) {
class mysqli {
    public static array $plan=[];public static array $instances=[];
    public int $connect_errno=0;public bool $closed=false;public array $queries=[];
    public ?ConnectionResult $result=null;public ?string $charset=null;
    public function __construct(...$args) {
        self::$instances[]=$this;
        if(self::$plan['construct_throw']??false)throw new RuntimeException('private host/credential');
        $this->connect_errno=self::$plan['connect_errno']??0;
    }
    public function set_charset(string $charset):bool {$this->charset=$charset;return self::$plan['charset_ok']??true;}
    public function query(string $sql):ConnectionResult|false {
        $this->queries[]=$sql;if(self::$plan['query_false']??false)return false;
        if(self::$plan['query_throw']??false)throw new RuntimeException('private SQL/host');
        return $this->result=new ConnectionResult(self::$plan['rows']??[['selected_schema'=>'web_dev','autocommit_enabled'=>1]]);
    }
    public function close():void {$this->closed=true;if(self::$plan['close_throw']??false)throw new RuntimeException('private close');}
}
}
require dirname(__DIR__).'/app/inc/Uc111JasomStageWebConnection.php';
$pass=0;
function connectionCheck(bool $ok):void {global $pass;if(!$ok)throw new RuntimeException('FAIL connection');++$pass;}
$config=['host'=>'offline.invalid','port'=>3306,'name'=>'web_dev','user'=>'synthetic',
    'password'=>'synthetic','charset'=>'utf8mb4'];
$db=Uc111JasomStageWebConnection::open('development',$config);
connectionCheck(!$db->closed&&$db->charset==='utf8mb4'&&count($db->queries)===1&&$db->result->freed);
foreach([['name'=>'gestio'],['host'=>'p:offline.invalid'],['name'=>'sif_dev']] as $change) {
    mysqli::$instances=[];
    try{Uc111JasomStageWebConnection::open('development',array_replace($config,$change));throw new LogicException('Accepted invalid boundary');}
    catch(RuntimeException $error){connectionCheck($error->getMessage()==='UC111_STAGE_WEB_CONFIGURATION_UNAVAILABLE'&&mysqli::$instances===[]);}
}
foreach([
    ['connect_errno'=>2002],['charset_ok'=>false],['query_false'=>true],['query_throw'=>true],
    ['rows'=>[]],['rows'=>[['selected_schema'=>'gestio','autocommit_enabled'=>1]]],
    ['rows'=>[['selected_schema'=>'web_dev','autocommit_enabled'=>0]]],
    ['rows'=>[['selected_schema'=>'web_dev','autocommit_enabled'=>1],['selected_schema'=>'web_dev','autocommit_enabled'=>1]]],
    ['query_throw'=>true,'close_throw'=>true],
] as $plan) {
    mysqli::$plan=$plan;mysqli::$instances=[];
    try{Uc111JasomStageWebConnection::open('development',$config);throw new LogicException('Accepted invalid connection');}
    catch(RuntimeException $error){connectionCheck($error->getMessage()==='UC111_STAGE_WEB_CONNECTION_UNAVAILABLE'&&$error->getCode()===503);}
    $db=mysqli::$instances[0];connectionCheck($db->closed);
    if($db->result!==null)connectionCheck($db->result->freed);
}
mysqli::$plan=['rows'=>[['selected_schema'=>'sif_legacy_test_uc111','autocommit_enabled'=>'1']]];
$db=Uc111JasomStageWebConnection::open('test',array_replace($config,['host'=>'127.0.0.1','name'=>'sif_legacy_test_uc111']));
connectionCheck(!$db->closed&&$db->result->freed);
echo "UC111 dedicated WEB connection: {$pass} PASS / 0 FAIL; fake mysqli, no DB.\n";
