<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/source-digest.php';
function ok(bool $pass):void{if(!$pass)throw new RuntimeException('check failed');}
function refused(callable $f,string $reason):void{try{$f();throw new LogicException('not refused');}catch(DomainException $e){ok($e->getMessage()===$reason);}}
$b=['dsn'=>'mysql:host=localhost;dbname=gestio;charset=utf8mb4','user'=>'existing-app','password'=>'secret'];
ok(MigrationLiveAnalysis::sourceDsn($b)===$b['dsn']);
foreach(['mysql:host=localhost;dbname=gestio_dev;charset=utf8mb4','mysql:host=localhost;dbname=gestio;dbname=gestio_dev','mysql:host=localhost;dbname=gestio;port=0','mysql:host=p:localhost;dbname=gestio','mysql:host=localhost;dbname=gestio;charset=latin1'] as $dsn)refused(fn()=>MigrationLiveAnalysis::sourceDsn(array_replace($b,['dsn'=>$dsn])),'DSN_INVALID');
$c=['run'=>'test-20261230','source_mode'=>'import','source_run'=>'gestio-20261230-01','batch_rows'=>500,'budget_seconds'=>15,'reserve_minutes'=>239,'margin_percent'=>25,'fixed_minutes'=>null,'measured_rates'=>[]];
MigrationLiveAnalysis::validate($c);refused(fn()=>MigrationLiveAnalysis::validate($c+['source'=>$b]),'SOURCE_CREDENTIALS_ON_DEV');
refused(fn()=>MigrationLiveAnalysis::validate(array_replace($c,['source_run'=>'../../data-123456'])),'CONFIG');
$map=['inscripcions'=>['pk'=>['ID'],'cols'=>['ID'],'dest'=>'web_dev']];$row=['ID'=>123,'__digest'=>str_repeat('a',64),'__recent'=>'1','__idpag'=>null,'__family'=>'0'];
$r=MigrationSourceDigest::normalize('inscripcions',$map['inscripcions'],$row);ok($r['ID']==='123'&&$r['__recent']===1&&$r['__idpag']===null);
refused(fn()=>MigrationSourceDigest::normalize('inscripcions',$map['inscripcions'],$row+['DNI'=>'secret']),'SOURCE_ROW');
refused(fn()=>MigrationSourceDigest::normalize('inscripcions',$map['inscripcions'],array_replace($row,['__digest'=>'secret'])),'SOURCE_ROW');
$dir=sys_get_temp_dir().'/source-digest-test';mkdir($dir,0700);$p=MigrationSourceDigest::file($dir,'inscripcions');
$n=MigrationSourceDigest::append($p,0,[$r]);$second=array_replace($r,['ID'=>'124']);$n2=MigrationSourceDigest::append($p,$n,[$second]);$n3=MigrationSourceDigest::append($p,$n,[$second]);ok($n2===$n3&&filesize($p)===$n3);
$meta=['status'=>'COMPLET','rows'=>2,'bytes'=>$n3,'sha256'=>hash_file('sha256',$p)];
[$page,$offset]=MigrationSourceDigest::readPage($dir,'inscripcions',$map['inscripcions'],$meta,0,1);ok($page===[$r]&&$offset===$n);
[$page,$offset]=MigrationSourceDigest::readPage($dir,'inscripcions',$map['inscripcions'],$meta,$offset,500);ok($page===[$second]&&$offset===$n3);
$state=MigrationSourceDigest::initial($c['source_run'],$map,[],'private-pin');$state['finished']='2026-12-30T00:00:00Z';$state['tables']['inscripcions']=$meta;
$manifest=MigrationSourceDigest::manifest($state);ok(!isset($manifest['pin'],$manifest['cursor'],$manifest['index']));
MigrationLiveAnalysis::atomic($dir.'/manifest.json',$manifest);$m=MigrationSourceDigest::load($dir,$c['source_run'],$map);ok($m['tables']['inscripcions']===$meta&&isset($m['manifest_hash']));
MigrationSourceDigest::verifyFile($dir,'inscripcions',$meta);
$contents=file_get_contents($p);file_put_contents($p,str_replace(str_repeat('a',64),str_repeat('b',64),$contents));
refused(fn()=>MigrationSourceDigest::verifyFile($dir,'inscripcions',$meta),'SOURCE_HASH');
file_put_contents($p,$contents);unlink($p);clearstatcache();refused(fn()=>MigrationSourceDigest::load($dir,$c['source_run'],$map),'SOURCE_INCOMPLETE');
unlink($dir.'/manifest.json');rmdir($dir);
// End-to-end synthetic transfer comparison: two source rows, one match,
// one missing, two destination-only; source account never opened inside DEV.
class DigestFakeStmt extends PDOStatement {
    public function __construct(private array $ownerRows,private string $sql){}
    private array $args=[];
    public function execute(?array $params=null):bool{$this->args=$params??[];return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if(str_contains($this->sql,'information_schema.COLUMNS'))return [['COLUMN_NAME'=>'ID']];
        if(str_contains($this->sql,'information_schema.STATISTICS'))return [['COLUMN_NAME'=>'ID']];
        if(str_contains($this->sql,' IN ('))return array_values(array_filter($this->ownerRows,fn($r)=>in_array($r['ID'],$this->args,true)));
        if(str_contains($this->sql,' ORDER BY ')){
            $a=$this->args[0]??null;$rows=array_values(array_filter($this->ownerRows,fn($r)=>$a===null||(int)$r['ID']>(int)$a));
            preg_match('/LIMIT (\d+)$/',$this->sql,$m);return array_map(fn($r)=>['ID'=>$r['ID']],array_slice($rows,0,(int)$m[1]));
        }
        throw new RuntimeException('unexpected query');
    }
    public function closeCursor():bool{return true;}
}
class DigestFakePDO extends PDO{
    public function __construct(private array $fakeRows){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new DigestFakeStmt($this->fakeRows,$query);}
}
$dir=sys_get_temp_dir().'/source-digest-pipeline';mkdir($dir,0700);$map=['demo'=>['pk'=>['ID'],'cols'=>['ID'],'dest'=>'web_dev']];
$src=[['ID'=>'1','__digest'=>str_repeat('a',64)],['ID'=>'2','__digest'=>str_repeat('b',64)]];$path=MigrationSourceDigest::file($dir,'demo');$bytes=MigrationSourceDigest::append($path,0,$src);
$manifest=['tables'=>['demo'=>['status'=>'COMPLET','rows'=>2,'bytes'=>$bytes,'sha256'=>hash_file('sha256',$path)]]];
$state=MigrationAnalysisDb::initial('test-20261230',$map,[],[]);$state['source_mode']='import';
$target=new DigestFakePDO([['ID'=>'1','__digest'=>str_repeat('a',64)],['ID'=>'3','__digest'=>str_repeat('c',64)],['ID'=>'4','__digest'=>str_repeat('d',64)]]);
for($i=0;$i<9&&$state['phase']!=='finished';$i++)MigrationSourceDigest::advance($state,['web_dev'=>$target],$map,$dir,$manifest,1);
$r=$state['tables']['demo'];ok($state['phase']==='finished'&&$r['status']==='COMPLET'&&$r['source']===2&&$r['destination']===3&&$r['same']===1&&$r['missing']===1&&$r['different']===0&&$r['dev_only']===2);
unlink($path);rmdir($dir);
// Source runtime: no application loaders/config or business entrypoints invoked.
$source=file_get_contents(dirname(__DIR__).'/source-capture.php');ok(str_contains($source,"PHP_SAPI!=='cli'||\$argc!==1")&&str_contains($source,"MigrationAnalysisDb::prepareRead(\$db,'gestio')")&&!str_contains($source,'lotEngine(')&&!str_contains($source,'load-runtime-secrets'));
echo "SOURCE DIGEST TRANSFER PASS\n";
