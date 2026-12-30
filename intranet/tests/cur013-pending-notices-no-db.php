<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PendingCourseNotices.php';

// Run in an isolated CLI process with synthetic query results.
final class ConnexioWeb
{
    private array $rows = [];
    public bool $closed = false;
    public function connectarBD(): void {}
    public function desconectarBD(): void { $this->closed = true; }
    public function closeStmt(): void {}
    public function execute(): bool { return true; }
    private array $bound = [];
    public bool $fail = false;
    public function bind_result(&...$bound): bool { $this->bound = $bound; return true; }
    public function fetch(): ?bool
    {
        if ($this->fail) return false;
        if (!$this->rows) return null;
        $row = array_shift($this->rows);
        $keys = count($this->bound) === 7
            ? ['ANY','MES','CURS','DNI','NOM','COGNOMS','CORREU']
            : ['ANY','MES','CURS','NOM_CURS','DATAI','PAGAMENT','ENTITAT','ID','NOM','COGNOMS','CORREU','DATA_INSC','avisat'];
        foreach ($keys as $i=>$key) $this->bound[$i] = $row[$key] ?? null;
        return true;
    }
    public function prepare(string $sql): self
    {
        if (!str_starts_with($sql,'SELECT ')) throw new LogicException('Expected reader');
        $base = ['ANY'=>2027, 'CURS'=>'ABC-DEF', 'NOM_CURS'=>'Educació <b>', 'DATAI'=>'2027-01-20',
            'COGNOMS'=>'Prova', 'CORREU'=>'test@example.org'];
        $this->rows = str_contains($sql, 'inscripcions') ? [
            ['MES'=>'01','ID'=>1,'NOM'=>'Anna <script>']+$base,
            ['MES'=>'01','ID'=>2,'NOM'=>'Pol','avisat'=>1]+$base,
            ['MES'=>'02','ID'=>3,'NOM'=>'Maria']+$base,
            ['MES'=>'02','ID'=>4,'NOM'=>'Pau','CORREU'=>'']+$base,
            ['MES'=>'03','ID'=>null]+$base,
        ] : [['MES'=>'01','DNI'=>'PRIVATE','NOM'=>'Tutor']+$base];
        return $this;
    }
}
$db = new ConnexioWeb();
$groups = array_values(PendingCourseNotices::read($db));
$html = PendingCourseNotices::render($groups);
$failure = new ConnexioWeb();
$failure->fail = true;
try {
    PendingCourseNotices::read($failure);
    throw new LogicException('A failed fetch must not yield partial recipients');
} catch (RuntimeException $error) {
    if (!$failure->closed || $error->getMessage() !== 'CUR013_FETCH_FAILED') throw $error;
}
if ($groups[0]['students'][1]['NOM'] !== 'Anna <script>' || $groups[0]['tutors']['PRIVATE']['NOM'] !== 'Tutor'
    || !$db->closed || count($groups)!==3 || array_keys($groups[0]['students'])!==[1,2]
    || array_keys($groups[1]['students'])!==[3,4] || $groups[1]['tutors']
    || substr_count($html,'type="checkbox"')!==3 || str_contains($html,'PRIVATE')
    || str_contains($html,'<script>') || !str_contains($html,'Ja avisat/da')
    || !str_contains($html,'Revisa el correu') || !str_contains($html,'No hi ha alumnes')
    || !str_contains(PendingCourseNotices::render([]),'No hi ha cap curs')) {
    throw new LogicException('CUR013 regression');
}
echo "CUR013 OK\n";
