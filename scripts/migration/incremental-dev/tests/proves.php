<?php
declare(strict_types=1);
$base=is_file(__DIR__.'/base.php')?__DIR__:__DIR__.'/../panell';
require_once $base.'/base.php';
class StmtDouble extends PDOStatement {
 public function __construct(private array $data){}
 public function execute(?array $params=null):bool{return true;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
}
class NoWrites extends PDO {
 public array $queries=[];
 public function __construct(){}
 public function prepare(string $query,array $options=[]):PDOStatement|false{
    $this->queries[]=$query;
    if(!str_starts_with($query,'SELECT'))throw new Exception('Unexpected write');
    return new StmtDouble(match(true){
      str_contains($query,'information_schema.TABLES')=>[['ENGINE'=>'InnoDB']],
      str_contains($query,'TRIGGERS')=>[],
      str_contains($query,'STATISTICS')=>[['COLUMN_NAME'=>'ID']],
      str_contains($query,'COLUMNS')=>[['COLUMN_NAME'=>'ID'],['COLUMN_NAME'=>'IMPORT']],
      default=>[['ID'=>'1','IMPORT'=>'40.00']]
    });
 }
}
$db=new NoWrites();
$m=['preu'=>['pk'=>['ID'],'cols'=>['ID','IMPORT'],'dest'=>'web_dev']];
$i=['table'=>'preu','before'=>['ID'=>'1','IMPORT'=>'40.00'],'values'=>['IMPORT'=>'42.00'],'key'=>'["1"]'];
patch($db,'web_dev',$i,$m,false);
patch($db,'web_dev',array_replace($i,['values'=>['IMPORT'=>'40.00']]),$m,false);
foreach([['before'=>['ID'=>'1','IMPORT'=>'39.00']],['values'=>['ID'=>'2']],['table'=>'params'],['table'=>'factura'],['values'=>['EXTRA'=>'1']]] as $bad){
    try{patch($db,'web_dev',array_replace($i,$bad),$m,false);throw new Exception('Unsafe acceptance');}catch(DomainException){}
}
echo "Preview guards OK\n";
