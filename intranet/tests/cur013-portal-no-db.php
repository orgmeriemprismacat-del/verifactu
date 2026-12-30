<?php
declare(strict_types=1);
// Render the actual shared shell with a synthetic ACL/profile and the production notice markup.
ob_start();
require __DIR__.'/cur013-pending-notices-no-db.php';
ob_end_clean();
$fixture=sys_get_temp_dir().'/cur013-portal-'.bin2hex(random_bytes(8));
mkdir($fixture,0700);
mkdir($fixture.'/app',0700);
mkdir($fixture.'/private',0700);
copy(__DIR__.'/../app/PendingCourseDelivery.php',$fixture.'/app/PendingCourseDelivery.php');
file_put_contents($fixture.'/app/IntranetPendingCourseMailComposer.php','<?php // Class already loaded by reader fixture.');
require_once $fixture.'/app/PendingCourseDelivery.php';
register_shutdown_function(static function() use ($fixture): void {
    unlink($fixture.'/app/PendingCourseDelivery.php');
    unlink($fixture.'/app/IntranetPendingCourseMailComposer.php');
    rmdir($fixture.'/app'); rmdir($fixture.'/private'); rmdir($fixture);
});
require_once __DIR__.'/../app/IntranetDevHome.php';
require_once __DIR__.'/../app/IntranetDevAccess.php';
final class ConnexioIntranet
{
    private array $rows = [];
    private array $refs = [];
    public function prepare(string $sql): self
    {
        if (str_contains($sql,'FROM usuaris')) {
            $this->rows = [['NOM'=>'Operadora','COGNOMS'=>'Prova','DEPARTAMENT'=>'Secretaria','IMG_PERFIL'=>null]];
        } elseif (str_contains($sql,'FROM apartats')) {
            $this->rows = [];
            foreach ([
                [1,'Cursos','/cursos/',0],
                [2,'Previ inici cursos','/cursos/previ-inici-cursos/',1],
                [3,'Avís de cursos pendents','/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/',2],
                [4,'Avís cursos pendents (tots)','/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/',2],
            ] as [$id,$name,$url,$parent]) {
                $this->rows[] = ['ID'=>$id,'ICONA'=>'','NOM'=>$name,'NIVELL'=>1,'URL'=>$url,'ID_NIVELL_PARE'=>$parent];
            }
        } else throw new LogicException('Unexpected shell query');
        return $this;
    }
    public function bind_param(string $types,&...$params): bool { return true; }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function result_metadata(): object {
        return new class(array_keys($this->rows[0])) {
            public function __construct(private array $keys) {}
            public function fetch_fields(): array {
                return array_map(static fn($key)=>(object)['name'=>$key],$this->keys);
            }
            public function free(): void {}
        };
    }
    public function bind_result(&...$refs): bool { $this->refs=$refs; return true; }
    public function fetch(): ?bool {
        $row=array_shift($this->rows);
        if ($row===null) return null;
        foreach (array_values($row) as $i=>$value) $this->refs[$i]=$value;
        return true;
    }
    public function closeStmt(): void { $this->refs=[]; }
}
$user=new class {
    public function getUsuari(): object { return new class { public function get(): string {return 'fixture';} }; }
    public function getRols(): array { return ['4']; }
};
$route='/cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/';
$body=PendingCourseNotices::render($groups,'qa','fixture');
$shell=IntranetDevHome::render(new ConnexioIntranet(),$user,'','',null,['route'=>$route,'content'=>$body]);
require013(substr_count($shell,'id="dev-sidebar"')===1 && str_contains($shell,'inert aria-hidden="true"')
    && str_contains($shell,'aria-expanded="false"') && str_contains($shell,'<h1>Avís cursos pendents (tots)</h1>')
    && str_contains($shell,'href="'.$route.'" aria-current="page"') && substr_count($shell,'class="cur013"')===1 && str_contains($shell,'intra-workspace'));
IntranetDevAccess::renderNoticePortal($shell,'fixture-csrf');
