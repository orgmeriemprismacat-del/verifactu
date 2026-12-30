<?php
declare(strict_types=1);
// PHP -n CLI only; synthetic data, no access to a real SMTP or DB server.
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('Requires php -n fake mysqli');
}
class mysqli
{
    public array $queries=[];
    public ?mysqli_stmt $last=null;
    public function __construct(public array $rows=[], public array $faults=[]) {}
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[]=$sql;
        if (($this->faults['prepare']??true)===false) return false;
        return $this->last=new mysqli_stmt($this->rows,$this->faults);
    }
}
class mysqli_stmt
{
    public int $errno=0;
    public bool $closed=false;
    public array $arguments=[];
    private array $outputs=[];
    private int $at=0;
    public function __construct(private array $rows,private array $faults) {}
    public function bind_param(string $types, mixed &...$params): bool
    {
        $this->arguments=[$types,$params];
        return $this->faults['bind_param']??true;
    }
    public function execute(): bool {return $this->faults['execute']??true;}
    public function bind_result(mixed &...$cols): bool
    {
        if (($this->faults['bind_result']??true)===false) return false;
        foreach ($cols as $i=>&$v) $this->outputs[$i]=&$v;
        return true;
    }
    public function fetch(): ?bool
    {
        $at=$this->at++;
        if (($this->faults['false_at']??null)===$at) {
            $this->errno=(int)($this->faults['false_errno']??0);
            return false;
        }
        if ($at>=count($this->rows)) {
            $this->errno=(int)($this->faults['eof_errno']??0);
            return null;
        }
        foreach ($this->outputs as $i=>&$v) $v=$this->rows[$at][$i]??null;
        return true;
    }
    public function close(): bool {$this->closed=true;return true;}
}
require_once dirname(__DIR__).'/app/inc/Uc118GroupSmtpCredentialsReader.php';
$pass=0;$fail=[];
$primary='autentificacioInscripcioCopiaInscripcionsFormacio';
$general='autentificacioInscripcio';
$valid=[[$primary,'copy@formacio.prisma.cat|password-a|Sender A'],[$general,'general@prisma.cat|password-b|Sender B']];
$check=static function(string $name,array $rows,array $faults,bool $accept)use(&$pass,&$fail,$valid,$primary,$general):void {
    $db=new mysqli($rows,$faults);$accepted=false;
    try {
        $actual=Uc118GroupSmtpCredentialsReader::read($db);
        $accepted=count($actual)===2
            && ($actual['autentificacioInscripcioCopiaInscripcionsFormacio']??null)===['copy@formacio.prisma.cat','password-a','Sender A']
            && ($actual['autentificacioInscripcio']??null)===['general@prisma.cat','','Sender B'];
    } catch(RuntimeException $e) {/* fail closed */}
    if ($accepted!==$accept||count($db->queries)!==1
        ||!str_contains($db->queries[0],'LIMIT 3')
        ||!str_contains($db->queries[0],'CURRENT_TIMESTAMP')
        ||preg_match('/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP)\b/i',$db->queries[0])===1
        ||($db->last!==null&&(!$db->last->closed
            || ($db->last->arguments!==['ss',[$primary,$general]]
                &&!array_key_exists('bind_param',$faults))))) {
        $fail[]=$name;
    } else ++$pass;
};
$check('two-active-accounts',$valid,[],true);
$check('reverse-order',array_reverse($valid),[],true);
$check('workspace-empty-password',[$valid[0],[$general,'general@prisma.cat||Sender B']],[],true);
$check('comvive-empty-password',[[$primary,'copy@formacio.prisma.cat||Sender A'],$valid[1]],[],false);
$check('legacy-only-not-authorized', [['autentificacioInscripcioCopiaInscripcions','legacy@example.test|old-pass|Legacy'], $valid[1]], [], false);
$check('missing-all',[],[],false);
$check('missing-one',[$valid[0]],[],false);
$check('duplicate-copy',[$valid[0],$valid[0],$valid[1]],[],false);
$check('duplicate-general',[$valid[0],$valid[1],$valid[1]],[],false);
$check('unknown-type',[$valid[0],['invalid',$valid[1][1]]],[],false);
$check('malformed-value',[$valid[0],[$general,'broken']],[],false);
$check('empty-username',[$valid[0],[$general,'|pass|Name']],[],false);
$check('empty-password',[$valid[0],[$general,'user||Name']],[],false);
$check('empty-sender-name',[$valid[0],[$general,'user|pass|']],[],false);
$check('nonstring-value',[$valid[0],[$general,[]]],[],false);
$check('nonstring-type',[$valid[0],[null,$valid[1][1]]],[],false);
foreach(['prepare','bind_param','execute','bind_result']as$fault)
    $check('failed-'.$fault,$valid,[$fault=>false],false);
foreach([0,1,2]as $at){
    $check('false-errno-0-'.$at,$valid,['false_at'=>$at,'false_errno'=>0],false);
    $check('false-errno-error-'.$at,$valid,['false_at'=>$at,'false_errno'=>2013],false);
}
$check('null-errored-eof',$valid,['eof_errno'=>2013],false);
echo 'UC118 group SMTP credentials fake mysqli: '.$pass.' PASS / '.count($fail).' FAIL'.PHP_EOL;
foreach($fail as $f)fwrite(STDERR,'FAIL '.$f.PHP_EOL);
exit($fail?1:0);
