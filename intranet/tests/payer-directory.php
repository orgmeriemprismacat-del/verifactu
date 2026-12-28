<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetPayerDirectory.php';

// SQLite fixture only. Does not test MySQL row locks, physical schema or permissions.
final class DirectoryFixture extends PDO
{
    public function __construct() {parent::__construct('sqlite::memory:');}
    public function getAttribute(int $attribute): mixed {
        return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':parent::getAttribute($attribute);
    }
    public function exec(string $statement): int|false {
        return $statement==='SET TRANSACTION ISOLATION LEVEL SERIALIZABLE'?0:parent::exec($statement);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        if (str_contains($query,'GET_LOCK(') || str_contains($query,'RELEASE_LOCK(')) $query='SELECT 1';
        if (str_contains($query,'information_schema.columns')) $query='SELECT 2';
        if (str_contains($query,'information_schema.tables')) $query='SELECT 4';
        return parent::prepare(str_replace([' FOR UPDATE','CURRENT_TIMESTAMP - INTERVAL 1 SECOND'],
            ['', "datetime('now','-1 second')"],$query),$options);
    }
}
function ensureDirectory(bool $ok):void {if (!$ok) throw new RuntimeException('Unexpected directory result');}
function expectReview(Closure $test):void {
    try { $test(); } catch (DomainException $e) {return;}
    throw new RuntimeException('Expected directory review');
}
$db=new DirectoryFixture();
$db->exec("CREATE TABLE entitats(ID INTEGER PRIMARY KEY,ID_RESP INTEGER,CIF TEXT,RAO TEXT,ADRECA TEXT,CP TEXT,POBLACIO TEXT);
CREATE TABLE entitats_resp(ID_RESP INTEGER,NOM TEXT,COGNOMS TEXT,CORREU TEXT,DATAI TEXT,DATAF TEXT);
CREATE TABLE intra_payer_directory_receipt(request_key TEXT PRIMARY KEY,digest TEXT,entity_id INTEGER);
CREATE TABLE intra_manual_invoice_entity_fiscal(ID_ENTITAT INTEGER PRIMARY KEY,PROVINCIA TEXT,PAIS TEXT,IDENT_TIPUS TEXT,IDENT_PAIS TEXT);
INSERT INTO entitats VALUES(1,7,'A12345678','Centre','Via','08001','Barcelona');
INSERT INTO entitats_resp VALUES(7,'Joana','Pou','j@example.org','2000-01-01',NULL);");
$row=$db->query(IntranetPayerDirectory::SQL)->fetch(PDO::FETCH_ASSOC);
$p=['entity'=>'1','responsible'=>'7','sync'=>true,'company'=>'Nou centre','nif'=>'A12345678','address'=>'Via',
    'zip'=>'08001','city'=>'Barcelona','name'=>'Maria','surname'=>'Pou','email'=>'m@example.org',
    'revision'=>IntranetPayerDirectory::revision($row)];
$key=str_repeat('a',32);
$j=['request_key'=>$key,'actor'=>'test','authorization_uuid'=>'auth','enrollment_id'=>1,'idpag'=>2];
$writer=new IntranetPayerDirectory($db,static fn()=>true);
putenv('SIF_ENV=development');
putenv('INTRA_PAYER_DIRECTORY_WRITE_DEV=0');
expectReview(fn()=>$writer($key,$j,$p));
putenv('INTRA_PAYER_DIRECTORY_WRITE_DEV=1');
expectReview(fn()=>(new IntranetPayerDirectory($db,static fn()=>false))($key,$j,$p));
expectReview(fn()=>$writer($key,$j,['sync'=>false]+$p));
ensureDirectory($writer($key,$j,$p)===$key && $writer($key,$j,array_reverse($p,true))===$key);
ensureDirectory($writer->confirmedReceipt($key,$j,$p)===$key);
expectReview(fn()=>$writer->confirmedReceipt($key,$j,['company'=>'Other']+$p));
ensureDirectory($db->query('SELECT COUNT(*) FROM entitats_resp')->fetchColumn()===2);
ensureDirectory($db->query(IntranetPayerDirectory::SQL)->fetch(PDO::FETCH_ASSOC)['name']==='Maria');
expectReview(fn()=>$writer($key,$j,['company'=>'Other']+$p));
$next=str_repeat('b',32);
$j['request_key']=$next;
expectReview(fn()=>$writer($next,$j,$p));
$new=['entity'=>'','responsible'=>'','nif'=>'A12345678']+$p;
expectReview(fn()=>$writer($next,$j,$new));
$create=new IntranetPayerDirectory($db,static fn()=>true,static fn()=>8);
// A second centre may share the same NIF; replay must not create another centre.
$new=['nif'=>'A12345678','company'=>'Segon centre','province'=>'Barcelona','country'=>'ES']+$new;
ensureDirectory($create->confirmedReceipt($next,$j,$new)===null);
ensureDirectory($create($next,$j,$new)===$next && $create($next,$j,$new)===$next);
ensureDirectory($create->confirmedReceipt($next,$j,$new)===$next);
ensureDirectory($db->query('SELECT PROVINCIA FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=2')->fetchColumn()==='Barcelona');
ensureDirectory($db->query('SELECT PAIS FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=2')->fetchColumn()==='ES');
ensureDirectory($db->query("SELECT COUNT(*) FROM entitats WHERE CIF='A12345678'")->fetchColumn()===2);
$row=$db->query(IntranetPayerDirectory::SQL.' AND e.ID=2')->fetch(PDO::FETCH_ASSOC);
$edit=['entity'=>'2','responsible'=>'8','revision'=>IntranetPayerDirectory::revision($row),'company'=>'Segon centre editat']+$new;
$editKey=str_repeat('d',32);
$j['request_key']=$editKey;
ensureDirectory($writer($editKey,$j,$edit)===$editKey);
ensureDirectory($db->query('SELECT RAO FROM entitats WHERE ID=1')->fetchColumn()==='Nou centre');
ensureDirectory($db->query('SELECT RAO FROM entitats WHERE ID=2')->fetchColumn()==='Segon centre editat');
ensureDirectory(!$db->inTransaction() && $db->query('SELECT COUNT(*) FROM entitats')->fetchColumn()===2);
$db->exec("CREATE TRIGGER stop_receipt BEFORE INSERT ON intra_payer_directory_receipt BEGIN SELECT RAISE(ABORT,'test'); END");
$last=str_repeat('c',32);
$j['request_key']=$last;
$failed=false;
try {
    (new IntranetPayerDirectory($db,static fn()=>true,static fn()=>9))($last,$j,['nif'=>'B12345678']+$new);
} catch(PDOException $e) { $failed=true; }
ensureDirectory($failed && !$db->inTransaction() && $db->query('SELECT COUNT(*) FROM entitats')->fetchColumn()===2
    && $db->query('SELECT COUNT(*) FROM entitats_resp')->fetchColumn()===3
    && $db->query('SELECT COUNT(*) FROM intra_manual_invoice_entity_fiscal')->fetchColumn()===1);
echo "Directory OK\n";
