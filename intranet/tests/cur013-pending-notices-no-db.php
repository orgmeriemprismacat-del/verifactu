<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PendingCourseNotices.php';
require_once __DIR__.'/../app/PendingCourseDelivery.php';

// Test without mysqlnd/get_result, with the same bound result contract as mysqli.
final class ConnexioWeb
{
    private array $rows = [];
    private array $refs = [];
    private array $columns = [];
    private array $scope = [];
    public bool $closed = false;
    public bool $duplicate = false;
    public bool $fail = false;
    public bool $failConnect = false;
    public function connectarBD(): void {
        if ($this->failConnect) throw new RuntimeException('connect');
    }
    public function desconectarBD(): void { $this->closed = true; }
    public function closeStmt(): void { $this->refs = []; }
    public function execute(): bool { return true; }
    public function bind_param(string $types, &...$args): bool {
        $this->scope = $args; return $types === 'sss';
    }
    public function bind_result(&...$refs): bool {
        $this->refs = $refs; return count($refs)===count($this->columns);
    }
    public function fetch(): ?bool {
        if ($this->fail) return false;
        while ($row = array_shift($this->rows)) {
            if ($this->scope && array_map('strval',[$row['ANY'],$row['MES'],$row['CURS']])!==$this->scope) continue;
            foreach ($this->columns as $i=>$col) $this->refs[$i]=$row[$col]??null;
            return true;
        }
        return null;
    }
    public function prepare(string $sql): self
    {
        if (!str_starts_with($sql,'SELECT ') || !str_contains($sql,"c.ESTAT='P'")) throw new LogicException('Expected reader');
        $this->scope=[];
        $base = ['ANY'=>2027, 'CURS'=>'ABC-DEF', 'NOM_CURS'=>'Educació <b>', 'DATAI'=>'2027-01-20',
            'COGNOMS'=>'Prova', 'CORREU'=>'test@example.org'];
        if (str_contains($sql,'inscripcions')) {
            if (!str_contains($sql,"i.`INSC CURS`='0'")) throw new LogicException('Ineligible students');
            $this->columns=['ANY','MES','CURS','NOM_CURS','DATAI','PAGAMENT','ENTITAT','ID','NOM','COGNOMS','CORREU','DATA_INSC','avisat'];
            $this->rows=[
                ['MES'=>'01','ID'=>1,'NOM'=>'Anna <script>']+$base,
                ['MES'=>'01','ID'=>2,'NOM'=>'Pol','avisat'=>1]+$base,
                ['MES'=>'02','ID'=>3,'NOM'=>'Maria']+$base,
                ['MES'=>'02','ID'=>4,'NOM'=>'Pau','CORREU'=>'']+$base,
                ['MES'=>'03','ID'=>null]+$base,
            ];
            if ($this->duplicate) $this->rows[]=$this->rows[0];
        } else {
            if (!str_contains($sql,"a.AULA='A'") || !str_contains($sql,"p.ESTAT=1")) throw new LogicException('Ineligible tutors');
            $this->columns=['ANY','MES','CURS','DNI','NOM','COGNOMS','CORREU'];
            $this->rows=[['ANY'=>'2027','MES'=>'01','DNI'=>'PRIVATE','NOM'=>'Tutor']+$base];
        }
        return $this;
    }
}
function require013(bool $ok): void {
    if (!$ok) throw new LogicException('CUR013 reader regression');
}
$db = new ConnexioWeb();
$groups = array_values(PendingCourseNotices::read($db));
$html = PendingCourseNotices::render($groups);
require013($db->closed && count($groups)===3 && array_keys($groups[0]['students'])===[1,2]
    && array_keys($groups[1]['students'])===[3,4] && !$groups[1]['tutors']
    && count($groups[0]['tutors'])===1 && $groups[0]['students'][1]['NOM']==='Anna <script>'
    && substr_count($html,'type="checkbox"')===3 && !str_contains($html,'PRIVATE')
    && !str_contains($html,'<script>') && str_contains($html,'Ja avisat/da')
    && str_contains($html,'Revisa el correu') && str_contains($html,'No hi ha alumnes')
    && str_contains(PendingCourseNotices::render([]),'No hi ha cap curs'));
$scoped = array_values(PendingCourseNotices::read(new ConnexioWeb(),['2027','02','ABC-DEF']));
require013(count($scoped)===1 && array_keys($scoped[0]['students'])===[3,4] && !$scoped[0]['tutors']);
$duplicate = new ConnexioWeb(); $duplicate->duplicate=true;
$bad = array_values(PendingCourseNotices::read($duplicate));
require013($bad[0]['review'] && !$bad[1]['review'] && str_contains(PendingCourseNotices::render($bad),'Pendent de revisió'));
foreach (['fail','failConnect'] as $property) {
    $broken = new ConnexioWeb(); $broken->$property=true;
    try { PendingCourseNotices::read($broken); throw new LogicException('Reader returned a false empty list'); }
    catch (RuntimeException) { require013($broken->closed); }
}
echo "CUR013 reader PASS\n";
