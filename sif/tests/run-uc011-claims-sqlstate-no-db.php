<?php
declare(strict_types=1);
// UC-011: actual claims repository and exception class; synthetic PDO only.
// No SQL or DB side effects. SQLSTATE may be misleading in ERRMODE_SILENT.

require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Repository\HistoricalInvoiceLegacyCoverageRepository as Claims;
use Prisma\Sif\Exception\SifException;
final class StatementMock extends PDOStatement {
    public function __construct(private bool $executeResult, private mixed $row, private ?string $sqlState, private bool $throwState=false) {}
    public function execute(?array $params = null): bool { return $this->executeResult; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed { return $this->row; }
    public function errorCode(): ?string {if($this->throwState)throw new RuntimeException('SQLSTATE inaccessible'); return $this->sqlState;}
}
final class PdoMock extends PDO {
    public function __construct(private bool $prepareOk=true, private bool $executeOk=true,private mixed $row=false,private ?string $state='00000',private bool $throwState=false) {}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return $this->prepareOk? new StatementMock($this->executeOk,$this->row,$this->state,$this->throwState):false;
    }
}
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
$claims=new Claims(); $passed=0; $failed=[];
function check(string $name,callable $action,int|false $expectedCode):void {
  global $passed,$failed;
  try {$got=$action();if($expectedCode!==false){throw new RuntimeException('expected code '.$expectedCode);} $passed++;echo "PASS $name\n";}
  catch(SifException $e){if($expectedCode!==$e->getCode()){$failed[]=$name.':'. $e->getCode();echo "FAIL $name\n";} else{$passed++;echo "PASS $name\n";}}
  catch(Throwable $e){$failed[]=$name.':'.get_class($e);echo "FAIL $name\n";}
}
check('insert-success',fn()=>$claims->claim(new PdoMock(),123,'uuid','key'),false);
check('insert-invalid-legacy-id',fn()=>$claims->claim(new PdoMock(),0,'uuid','key'),422);
check('insert-prepare-false',fn()=>$claims->claim(new PdoMock(false),123,'uuid','key'),503);
check('insert-execute-false',fn()=>$claims->claim(new PdoMock(true,false),123,'uuid','key'),503);
check('insert-silent-sqlstate-error',fn()=>$claims->claim(new PdoMock(true,true,false,'HY000'),123,'uuid','key'),503);
check('insert-null-sqlstate',fn()=>$claims->claim(new PdoMock(true,true,false,null),123,'uuid','key'),503);
check('insert-throwing-sqlstate',fn()=>$claims->claim(new PdoMock(true,true,false,'00000',true),123,'uuid','key'),503);
check('lookup-success',fn()=>$claims->findClaim(new PdoMock(true,true,['SOURCE_ID'=>123]),123),false);
check('lookup-eof-no-error',fn()=>$claims->findClaim(new PdoMock(),123),false);
check('lookup-invalid-id',fn()=>$claims->findClaim(new PdoMock(),0),422);
check('lookup-prepare-false',fn()=>$claims->findClaim(new PdoMock(false),123),503);
check('lookup-execute-false',fn()=>$claims->findClaim(new PdoMock(true,false),123),503);
check('lookup-silent-sqlstate-error',fn()=>$claims->findClaim(new PdoMock(true,true,false,'HY000'),123),503);
check('lookup-null-sqlstate',fn()=>$claims->findClaim(new PdoMock(true,true,false,null),123),503);
check('lookup-throwing-sqlstate',fn()=>$claims->findClaim(new PdoMock(true,true,false,'00000',true),123),503);
check('lookup-invalid-row',fn()=>$claims->findClaim(new PdoMock(true,true,'untrusted'),123),503);
$bytes = file_get_contents(dirname(__DIR__) . '/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php');
$repoBlob = is_string($bytes) ? sha1('blob ' . strlen($bytes) . "\0" . $bytes) : 'UNAVAILABLE';
echo json_encode(['suite'=>'uc011-exact-git-blob-claims','passed'=>$passed,'failed'=>count($failed),'failures'=>$failed,'mysql'=>'NOT_EXECUTED','repo_blob_sha'=>$repoBlob], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
exit($passed===16 && !$failed?0:1);
