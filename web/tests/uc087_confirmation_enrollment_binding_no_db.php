<?php
declare(strict_types=1);

// PREPARED ONLY. Execute after the deferred native-test gate is authorized.
// Actual renderer constructors, synthetic statements only. No DB/network/SMTP.
final class Uc087ConfirmationFakeStatement
{
    public int $num_rows = 0;
    public int $errno = 0;
    private array $arguments = [];
    private array $bindings = [];
    private array $rows = [];
    private int $index = 0;
    public function __construct(private string $sql) {}
    // Both interfaces exist in native mysqli_stmt; this fixture mirrors them.
    public function num_rows(): int { return $this->num_rows; }
    public function bind_param(string $types, mixed &...$values): bool
    {
        $GLOBALS['uc087ConfirmationBindings'][] = $types;
        $this->arguments = array_map(static fn(mixed $v): mixed => $v, $values);
        return ($GLOBALS['uc087ConfirmationFailure'] ?? '') !== 'bind';
    }
    public function execute(): bool
    {
        if (($GLOBALS['uc087ConfirmationFailure'] ?? '') === 'execute') return false;
        if (str_contains($this->sql, 'FROM inscripcions')) {
            $this->rows = [];
            foreach ($GLOBALS['uc087ConfirmationRows'] as $row) {
                if ((string) $row['IDPAG'] !== (string) $this->arguments[0]
                    || !in_array($row['INSC CURS'], ['0','1','M'], true)) continue;
                if (str_contains($this->sql, "AND TIPUS_INSC='T'") && $row['TIPUS_INSC'] !== 'T') continue;
                if (str_contains($this->sql, "TIPUS_INSC <> 'T'") && $row['TIPUS_INSC'] === 'T') continue;
                if (str_contains($this->sql, ' AND ID=?') && $row['ID'] !== ($this->arguments[1] ?? null)) continue;
                if (str_contains($this->sql, 'AND NOT EXISTS')) {
                    foreach ($GLOBALS['uc087ConfirmationRows'] as $other) {
                        if ((string) $other['IDPAG'] === (string) $row['IDPAG'] && $other['ID'] !== $row['ID']) continue 2;
                    }
                }
                $this->rows[] = [$row['ID'],2026,'10','SYNTH','90','0',0,
                    'student@example.invalid',$row['DNI'],$row['IDPAG'],0,1];
            }
        } elseif (str_contains($this->sql, 'FROM info_taller')) {
            $this->rows = [['Synthetic workshop',20,'2026-10-26']];
        } elseif (str_contains($this->sql, 'FROM curs WHERE')) {
            $this->rows = [['Synthetic course',20,'2026-10-26','2026-11-15']];
        } else {
            throw new RuntimeException('Unexpected SQL in constructor fixture');
        }
        $this->num_rows = count($this->rows);
        return true;
    }
    public function store_result(): bool { return ($GLOBALS['uc087ConfirmationFailure'] ?? '') !== 'store'; }
    public function bind_result(mixed &...$values): bool
    {
        foreach ($values as &$value) $this->bindings[] = &$value;
        return ($GLOBALS['uc087ConfirmationFailure'] ?? '') !== 'result';
    }
    public function fetch(): ?bool
    {
        if (($GLOBALS['uc087ConfirmationFailure'] ?? '') === 'fetch') return false;
        if (!isset($this->rows[$this->index])) return null;
        foreach ($this->rows[$this->index++] as $index => $value) $this->bindings[$index] = $value;
        return true;
    }
    public function close(): bool { return true; }
}

final class ConnexioBBDDSTMT
{
    public ?Uc087ConfirmationFakeStatement $sentencia = null;
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc087ConfirmationFakeStatement|false
    {
        if (!str_starts_with(ltrim($sql), 'SELECT ')) throw new RuntimeException('Write forbidden in fixture');
        $GLOBALS['uc087ConfirmationQueries'][] = $sql;
        if (($GLOBALS['uc087ConfirmationFailure'] ?? '') === 'prepare') return false;
        return $this->sentencia = new Uc087ConfirmationFakeStatement($sql);
    }
    public function closeStmt(): void { $this->sentencia?->close(); }
    public function desconectarBD(): void {}
}

$previousDirectory = getcwd();
chdir(dirname(__DIR__));
require_once 'PagamentTallerAutomatic.php';
require_once 'PagamentCursAutomatic.php';
$passes = 0;
$base = ['ID'=>11,'IDPAG'=>'17','TIPUS_INSC'=>'T','INSC CURS'=>'0','DNI'=>'ABCDEFGHIJKLMNOPQRSTUVWXY12345'];
$assert = static function (bool $ok, string $label) use (&$passes): void {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    $passes++;
};
$run = static function (string $class, array $rows, ?int $expected = 11, string $failure = ''): array {
    $GLOBALS['uc087ConfirmationRows']=$rows;
    $GLOBALS['uc087ConfirmationFailure']=$failure;
    $GLOBALS['uc087ConfirmationBindings']=[];
    $GLOBALS['uc087ConfirmationQueries']=[];
    ob_start();
    try {
        $renderer = new $class('17', $expected);
        $id = (new ReflectionProperty($renderer, 'idInsc'))->getValue($renderer);
        $dni = (new ReflectionProperty($renderer, 'dni'))->getValue($renderer)->obtenirText();
        return ['accepted'=>true,'id'=>$id,'dni'=>$dni,'output'=>ob_get_contents(),
            'bindings'=>$GLOBALS['uc087ConfirmationBindings']];
    } catch (Throwable $error) {
        return ['accepted'=>false,'output'=>ob_get_contents(),'code'=>$error->getCode(),
            'bindings'=>$GLOBALS['uc087ConfirmationBindings']];
    } finally { ob_end_clean(); }
};
try {
    foreach (['PagamentTallerAutomatic'=>'T','PagamentCursAutomatic'=>'I'] as $class=>$type) {
    $base['TIPUS_INSC']=$type;
    foreach (['0','1','M'] as $state) {
        $answer=$run($class,[array_replace($base,['INSC CURS'=>$state])]);
        $assert($answer['accepted'] && $answer['id']===11 && $answer['dni']===$base['DNI'],
            $class.' remains bound with historical status '.$state);
        $assert($answer['output']==='' && $answer['bindings'][0]==='si','no output and exact expected-ID binding');
    }
    $legacy=$run($class,[$base],null);
    $assert($legacy['accepted'] && $legacy['bindings'][0]==='s','existing one-IDPAG caller remains compatible');
    $nullType=$run($class,[array_replace($base,['TIPUS_INSC'=>null])]);
    $assert($nullType['accepted']===($type!=='T'),'historical product classification policy');
    $cases = [
        'wrong authenticated ID'=>[[$base],22],
        'original inactive, other active TALLER'=>[[array_replace($base,['INSC CURS'=>'D']),
            array_replace($base,['ID'=>22,'DNI'=>'OTHER123'])],11],
        'inactive sibling blocks ambiguous IDPAG'=>[[$base,array_replace($base,['ID'=>22,'INSC CURS'=>'D'])],11],
        'other product with same ID'=>[[array_replace($base,['TIPUS_INSC'=>$type==='T'?'I':'T'])],11],
        'IDPAG reassigned between reads'=>[[array_replace($base,['IDPAG'=>'18']),
            array_replace($base,['ID'=>22,'DNI'=>'OTHER123'])],11],
        'missing original row'=>[[],11],
        'invalid expected zero'=>[[$base],0],
        'invalid expected negative'=>[[$base],-1],
    ];
    foreach ($cases as $label=>[$rows,$expected]) {
        $answer=$run($class,$rows,$expected);
        $assert(!$answer['accepted'] && $answer['output']==='','deny without cross-enrollment output: '.$label);
        $assert(in_array($answer['code'],[409,503],true),'known denial code avoids legacy error renderer');
    }
    foreach (['prepare','bind','execute','store','result','fetch'] as $failure) {
        $answer=$run($class,[$base],11,$failure);
        $assert(!$answer['accepted'] && $answer['output']==='', 'read failure denied: '.$failure);
    }
    }
    echo 'UC087 confirmation enrollment binding: '.$passes.' PASS; fake statements only'.PHP_EOL;
} finally {
    chdir($previousDirectory);
    unset($GLOBALS['uc087ConfirmationRows'],$GLOBALS['uc087ConfirmationFailure'],$GLOBALS['uc087ConfirmationBindings'],$GLOBALS['uc087ConfirmationQueries']);
}
