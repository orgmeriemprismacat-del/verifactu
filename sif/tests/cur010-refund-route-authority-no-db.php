<?php
declare(strict_types=1);
// Isolated ACL reader regression: no hosting, real users, DB or fiscal writes.
require_once __DIR__.'/../src/Service/EnrollmentCancellationRouteAuthority.php';
use Prisma\Sif\Service\EnrollmentCancellationRouteAuthority as Authority;

final class RefundAclStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private Closure $read) {}
    public function execute(?array $params=null):bool {$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {return $mode===PDO::FETCH_COLUMN?array_map(static fn($r)=>array_values($r)[0],$this->rows):$this->rows;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->rows[0]??[])[$column]??false;}
}
final class RefundAclDb extends PDO
{
    public array $users=[
        ['USUARI'=>'operator','ROLS'=>'1|2','NOM'=>'Example','COGNOMS'=>'Operator'],
        ['USUARI'=>'editor','ROLS'=>'2','NOM'=>'Example','COGNOMS'=>'Editor'],
        ['USUARI'=>'viewer','ROLS'=>'3','NOM'=>'Example','COGNOMS'=>'Viewer'],
        ['USUARI'=>'svc-fac044-intake','ROLS'=>'2','NOM'=>'Service','COGNOMS'=>'Account'],
        ['USUARI'=>'unknown-role','ROLS'=>'9','NOM'=>'Example','COGNOMS'=>'Unknown'],
    ];
    public array $routes;
    public const COURSE='/cursos/previ-inici-cursos/estat-cursos/';
    public const ALUMNE='/alumnes/mostrar-alumne/';
    public const REFUNDS=['/gestio/devolucions/','/gestio/devolucions','/facturacio/gestio-devolucions/','/facturacio/gestio-devolucions'];
    public function __construct(array $refunds)
    {
        $this->routes=array_merge([
            ['URL'=>self::COURSE,'ROLS_VISUALITZAR'=>'1','ROLS_EDITAR'=>'1'],
            ['URL'=>self::ALUMNE,'ROLS_VISUALITZAR'=>'1','ROLS_EDITAR'=>'1'],
        ],$refunds);
    }
    public function getAttribute(int $attribute):mixed
    {return match($attribute){PDO::ATTR_DRIVER_NAME=>'mysql',PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,default=>throw new RuntimeException('Unexpected attribute')};}
    public function inTransaction():bool {return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false
    {
        $rows=match($query){
            'SELECT DATABASE()'=>[['db'=>'intra_dev']],
            'SELECT ID FROM rols'=>[['ID'=>1],['ID'=>2],['ID'=>3]],
            'SELECT USUARI,ROLS FROM usuaris'=>$this->users,
            default=>throw new RuntimeException('Unexpected query '.$query),
        };
        $s=new RefundAclStatement(static fn($p)=>$rows);$s->execute();return $s;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if(preg_match('/^SELECT ROLS_VISUALITZAR,ROLS_EDITAR FROM apartats WHERE \(BINARY URL=BINARY \?(?: OR BINARY URL=BINARY \?)*\) LIMIT 2$/D',$query)){
            return new RefundAclStatement(function($p)use($query){
                if(count($p)!==substr_count($query,'?')||($p!==self::REFUNDS&&$p!==[self::COURSE]&&$p!==[self::ALUMNE]))throw new RuntimeException('Unexpected route scope');
                return array_slice(array_values(array_filter($this->routes,static fn($r)=>in_array($r['URL'],$p,true))),0,2);
            });
        }
        if(in_array($query,['SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2','SELECT NOM,COGNOMS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2'],true)){
            return new RefundAclStatement(fn($p)=>array_slice(array_values(array_filter($this->users,static fn($r)=>$r['USUARI']===$p[0])),0,2));
        }
        throw new RuntimeException('Unexpected or non-read SQL '.$query);
    }
}
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(Closure $f,string $reason,string $label):void
{
    try{$f();}catch(DomainException $e){check($e->getMessage()===$reason,$label);return;}
    throw new RuntimeException('Unexpected allow '.$label);
}
function row(string $url,string $view='2|3|9',string $edit='2|9'):array
{return ['URL'=>$url,'ROLS_VISUALITZAR'=>$view,'ROLS_EDITAR'=>$edit];}
putenv('SIF_ENV=development');
putenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED');
$grants=[['actor_id'=>'editor','manage'=>true,'decide'=>true],['actor_id'=>'operator','manage'=>true,'decide'=>true]];
$plan=['actor_id'=>'operator','accredited_by'=>'operator','grants'=>$grants];
foreach(RefundAclDb::REFUNDS as $route){
    $db=new RefundAclDb([row($route)]);$a=new Authority($db,true);
    check($a->actorName('operator')==='Example Operator','course identity '.$route);
    check($a->refundGrants('operator')===$grants,'exact real editor set '.$route);
    check($a($plan),'same alias for signed grant recheck '.$route);
    check((new Authority($db))($plan),'individual grant recheck '.$route);
}
foreach([[],[row(RefundAclDb::REFUNDS[0]),row(RefundAclDb::REFUNDS[2])],[row(RefundAclDb::REFUNDS[2]),row(RefundAclDb::REFUNDS[2])],[row('/GESTIO/devolucions/')],[row('/gestio/devolucions/ ')]] as $i=>$rows){
    $a=new Authority(new RefundAclDb($rows),true);
    reject(fn()=>$a->refundGrants('operator'),'Cancellation route ACL absent or ambiguous','reject missing/ambiguous/wrong alias '.$i);
    reject(fn()=>$a($plan),'Cancellation route ACL absent or ambiguous','reject same condition on signed grant '.$i);
}
$a=new Authority(new RefundAclDb([row(RefundAclDb::REFUNDS[2],'2|3','3')]),true);
reject(fn()=>$a->refundGrants('operator'),'Refund route permission unavailable','course editor is not automatically refund editor');
reject(fn()=>$a($plan),'Cancellation route permission denied','signed grants never override current ACL');
$a=new Authority(new RefundAclDb([row(RefundAclDb::REFUNDS[2])]),true);
reject(fn()=>$a->refundGrants('viewer'),'Refund route permission unavailable','viewer cannot obtain editor grants');
check($a->refundGrants('viewer',false)===$grants,'existing individual grant policy preserved');
$db=new RefundAclDb([row(RefundAclDb::REFUNDS[2])]);
$db->routes[0]['URL']=rtrim(RefundAclDb::COURSE,'/');
$a=new Authority($db,true);
reject(fn()=>$a->actorName('operator'),'Cancellation route ACL absent or ambiguous','course ACL keeps exact canonical URL');
$db=new RefundAclDb([row(RefundAclDb::REFUNDS[2])]);$db->users[]=$db->users[0];$a=new Authority($db,true);
reject(fn()=>$a->actorName('operator'),'Cancellation permission source absent or ambiguous','duplicate actor rejected');
reject(fn()=>$a->refundGrants('operator'),'Ambiguous refund editor','duplicate grant identity rejected');
$manage=file_get_contents(__DIR__.'/../public/api/enrollment-cancellations/manage.php');
check(str_contains($manage,"'Ambiguous refund editor'=>'CUR010_UC006_PAY_ACL'")&&str_contains($manage,"'Cancellation route ACL absent or ambiguous'")&&str_contains($manage,"default=>'CUR010_UC006_ECONOMIC_REVIEW'"),'ACL diagnostic separated without weakening economic review');
