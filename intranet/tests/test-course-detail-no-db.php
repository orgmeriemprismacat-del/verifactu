<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/CourseDetailReader.php';
require_once dirname(__DIR__).'/app/CourseDetailView.php';
function detailCheck(bool $ok):void {if(!$ok)throw new RuntimeException('CUR-002 assertion failed');}
detailCheck(CourseDetailReader::identity(['idCurs'=>'2026C-00112'])===['2026','12','C-001']);
detailCheck(CourseDetailReader::identity(['any'=>'2026','mes'=>'12','curs'=>'C_001'])===['2026','12','C_001']);
foreach([['idCurs'=>['x']],['idCurs'=>'2026%12'],['any'=>'2026','mes'=>'13','curs'=>'C1'],['any'=>'2026','mes'=>'12','curs'=>'C1','extra'=>'x']] as $bad){
    try{CourseDetailReader::identity($bad);throw new LogicException('Expected invalid identity');}
    catch(RuntimeException $e){detailCheck($e->getCode()===422);}
}
$html=CourseDetailView::render(['identity'=>['2026','12','C1'],'edition'=>['NOM_CURS'=>'<script>x</script>','ESTAT'=>'1','PUBLIC'=>'1'],'legacy'=>null,'rooms'=>[],'legacy_rooms'=>[]]);
detailCheck(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'));
detailCheck(str_contains($html,'ACTIU')&&str_contains($html,'Una de les fonts'));
$js=file_get_contents(dirname(__DIR__).'/public/js/curs-mostrar-curs.js');
detailCheck(str_contains($js,'/ajax/mostrarMain.php')&&str_contains($js,'/ajax/cursos/mostrarInfoEdicioCurs.php')&&!str_contains($js,"method:'POST'"));
echo "CUR-002 exact detail checks PASS\n";

$key=['2027','01','LOGO'];
$row=['edition_year'=>2027,'MES'=>1,'CURS'=>'LOGO','ID_CURS'=>'2027LOGO01'];
detailCheck(CourseDetailReader::matchesIdentity($row,$key,false));
detailCheck(CourseDetailReader::matchesIdentity($row+['AULA'=>'A'],$key,true));
detailCheck(CourseDetailReader::matchesIdentity(array_replace($row,['ID_CURS'=>'2027LOGO01A','AULA'=>'A']),$key,true));
detailCheck(!CourseDetailReader::matchesIdentity(array_replace($row,['CURS'=>'logo']),$key,false));
detailCheck(!CourseDetailReader::matchesIdentity(array_replace($row,['MES'=>'001']),$key,false));
detailCheck(!CourseDetailReader::matchesIdentity(array_replace($row,['AULA'=>'B']),$key,true));
final class DetailFakeMetadata {
    public function fetch_fields():array {return [(object)['name'=>'ID'],(object)['name'=>'state']];}
    public function free():void {}
}
final class DetailFakeStatement {
    public int $num_rows;
    private array $refs=[];
    private int $i=0;
    public function __construct(private array $data,private bool $fail=false){$this->num_rows=count($data);}
    public function store_result():bool{return true;}
    public function result_metadata():object{return new DetailFakeMetadata();}
    public function bind_result(&...$refs):bool{$this->refs=$refs;return true;}
    public function fetch():?bool{
        if ($this->fail) return false;
        if (!isset($this->data[$this->i])) return null;
        foreach($this->data[$this->i++] as $k=>$v) $this->refs[$k]=$v;
        return true;
    }
    public function free_result():void {}
}
detailCheck(CourseDetailReader::boundRows(new DetailFakeStatement([[1,'0'],[2,null]]))===[['ID'=>1,'state'=>'0'],['ID'=>2,'state'=>null]]);
detailCheck(CourseDetailReader::boundRows(new DetailFakeStatement([]))===[]);
try {CourseDetailReader::boundRows(new DetailFakeStatement([[1,'0']],true));throw new LogicException('Expected read failure');}
catch(RuntimeException $e){detailCheck($e->getCode()===503);}
$html=CourseDetailView::render(['identity'=>$key,'edition'=>['ESTAT'=>'1'],'legacy'=>null,'rooms'=>[],'legacy_rooms'=>[],
    'counts'=>[['state'=>'0','total'=>3],['state'=>'X','total'=>3]],'unavailable'=>['LEGACY'=>'1234567890abcdef']]);
detailCheck(str_contains($html,'Cens actual')&&str_contains($html,'1234567890abcdef')&&!str_contains($html,'Una de les fonts'));
echo "CUR-002 bound reader and source isolation PASS\n";

$roomRows=[['AULA'=>'A','ID_CUHO'=>10],['AULA'=>'B','ID_CUHO'=>20]];
$tutorRows=[['AULA'=>'A','ID_CUHO'=>10,'NOM'=>'Tutor','COGNOMS'=>'Actiu']];
$joined=CourseDetailReader::combineRooms($roomRows,$tutorRows,true);
detailCheck(count($joined)===2&&$joined[0]['NOM']==='Tutor'&&$joined[1]['NOM']===null&&$joined[1]['tutor_verified']);
$unknown=CourseDetailReader::combineRooms($roomRows,[],false);
detailCheck(count($unknown)===2&&$unknown[0]['tutor_verified']===false);
try {CourseDetailReader::combineRooms($roomRows,[['AULA'=>'C','ID_CUHO'=>30,'NOM'=>'Unexpected','COGNOMS'=>'Tutor']],true);throw new LogicException('Expected mismatch');}
catch(RuntimeException $e){detailCheck($e->getCode()===409);}
echo "CUR-002 preserve unassigned rooms and distinguish unavailable honoraria PASS\n";
