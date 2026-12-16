<?php
// CLI only. Exact status method from local checkout; all database operations simulated.
if (PHP_SAPI !== 'cli') { exit(2); }
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
class CommunicateFakeStmt {
    private $target;
    public function __construct(private array $spec) {}
    public function bind_param($types, &...$params) { return $this->spec['param'] ?? true; }
    public function execute() { return $this->spec['execute'] ?? true; }
    public function store_result() { return $this->spec['store'] ?? true; }
    public function num_rows() { return $this->spec['rows'] ?? 0; }
    public function bind_result(&$target) {
        $this->target =& $target;
        return $this->spec['bind'] ?? true;
    }
    public function fetch() {
        $result = array_key_exists('fetch', $this->spec) ? $this->spec['fetch'] : true;
        if ($result === true) { $this->target = $this->spec['id'] ?? null; }
        return $result;
    }
}
class ConnexioMoodle {
    public static array $queue = [];
    public static array $queries = [];
    public static int $disconnected = 0;
    public static int $closed = 0;
    private $active = null;
    public function connectarBD() {}
    public function prepare($sql) {
        if ($this->active !== null) { throw new RuntimeException('Statement still active'); }
        self::$queries[] = $sql;
        if (!in_array($sql, ['forum','posts'], true) || !self::$queue) {
            throw new RuntimeException('Unexpected query');
        }
        $spec = array_shift(self::$queue);
        if ($spec === false) { return false; }
        return $this->active = new CommunicateFakeStmt($spec);
    }
    public function closeStmt() {
        if ($this->active !== null) { ++self::$closed; $this->active = null; }
    }
    public function desconectarBD() { ++self::$disconnected; }
}
$checks = 0;
function checkComunicate($ok, $message) {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    ++$checks;
}
function statusCase($object, $queue, $expected, $queries) {
    ConnexioMoodle::$queue = $queue;
    ConnexioMoodle::$queries = [];
    ConnexioMoodle::$closed = ConnexioMoodle::$disconnected = 0;
    try {
        $result = $object->hasBeenSentComunicate(42, 'TEST');
        checkComunicate($expected < 2 && $result === $expected, 'Wrong status');
    } catch (Exception $e) {
        if ($expected < 2 || $e->getCode() !== $expected) { throw $e; }
        checkComunicate(true, 'Expected error');
    }
    checkComunicate(ConnexioMoodle::$queries === $queries, 'Only expected read queries');
    checkComunicate(ConnexioMoodle::$disconnected === 1, 'Always disconnect');
    checkComunicate(ConnexioMoodle::$closed === count(array_filter($queue, static fn($x) => $x !== false)), 'Close each opened statement');
}
foreach (['Intranet.php','IntranetProva.php'] as $i => $file) {
    $source = file_get_contents(__DIR__.'/../app/'.$file);
    token_get_all($source, TOKEN_PARSE);
    $a = strpos($source, 'function hasBeenSentComunicate(');
    $b = $a === false ? false : strpos($source, "\n\t}\n", $a);
    if ($a === false || $b === false) { throw new RuntimeException('Missing status method'); }
    $body = substr($source, $a, $b + 3 - $a);
    $require = "require_once dirname(__DIR__) . '/app/ConnexioMoodle.php';";
    checkComunicate(substr_count($body, $require) === 1, 'Known dependency');
    checkComunicate(!str_contains($body,'deleteMdlForum'), 'No delete');
    // Replace only the real connection require with the fake above, never load production config.
    $body = str_replace($require, '', $body);
    $class = 'CommunicateCandidate'.$i;
    eval('class '.$class.' { private $consultesBD_Moodle = ["cnsForum"=>"forum","cnsForumPost"=>"posts"]; public '.$body.' }');
    $object = new $class();
    $one = ['rows'=>1,'id'=>12];
    statusCase($object,[['rows'=>0]],0,['forum']);
    statusCase($object,[$one,['rows'=>2,'id'=>13]],1,['forum','posts']);
    statusCase($object,[['rows'=>2,'id'=>12]],4537,['forum']);
    statusCase($object,[$one,['rows'=>0]],4535,['forum','posts']);
    foreach ([false,['param'=>false],['execute'=>false],['store'=>false],['rows'=>1,'bind'=>false],['rows'=>1,'fetch'=>false],['rows'=>1,'fetch'=>null],['rows'=>1,'id'=>0]] as $failure) {
        statusCase($object,[$failure],4537,['forum']);
        statusCase($object,[$one,$failure],4536,['forum','posts']);
    }
    foreach (['OberturaAules','PuntComencar','AulesObertes','Certificat','Tancament','IA'] as $name) {
        $a = strpos($source,'function viewComunicate_'.$name.'(');
        $b = $a === false ? false : strpos($source,'function insertComunicate_'.$name.'(',$a);
        if ($a === false || $b === false) { throw new RuntimeException('Missing preview'); }
        $preview = substr($source,$a,$b-$a);
        checkComunicate(str_contains($preview,'$stmt->fetch() !== true'), 'Required read '.$name);
        checkComunicate(str_contains($preview,'$conWeb->desconectarBD();'), 'Disconnect '.$name);
    }
}
restore_error_handler();
echo "PASS $checks checks (status method with fake BD and structural preview guards only).\n";
