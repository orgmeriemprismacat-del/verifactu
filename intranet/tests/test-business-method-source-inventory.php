<?php
declare(strict_types=1);

require dirname(__DIR__) . '/tools/business-method-audit/SourceInventory.php';
use Prisma\Intranet\Audit\SourceInventory;

$passed = 0;
function check(bool $condition, string $label): void {
    global $passed;
    if (!$condition) throw new RuntimeException($label);
    $passed++;
    echo "PASS $label\n";
}
$fixture = <<<'PHP'
<?php
class NeverExecute {
    // public function fake() { }
    public function first($x = "{") {
        $s = "a } {$x} b";
        $closure = function () { return '}'; };
        /* function notAMethod() { */
        $this->helper();
        $db->prepare($this->consultesBD_Web['readQuery']);
        return $closure();
    }
    private function helper() { throw new Exception('Never execute'); }
    public function last() { return "EOF"; }
}
PHP;
$methods = SourceInventory::methods($fixture);
check(array_keys($methods) === ['first', 'helper', 'last'], 'comments and closures do not invent named methods');
check(str_ends_with($methods['first']['source'], "\n    }"), 'balanced body ignores quoted braces and interpolation');
check(!str_contains($methods['first']['source'], 'private function'), 'next method excluded');
check($methods['first']['start_line'] === 4 && $methods['first']['end_line'] === 11, 'exact line interval');
check($methods['first']['calls'] === ['helper'], 'direct helper reference preserved');
check($methods['first']['query_references'] === ['consultesBD_Web.readQuery'], 'query dictionary scope preserved');
check($methods['last']['source'] === 'public function last() { return "EOF"; }', 'last method ends before class brace');
check($methods['first']['sha256'] === hash('sha256', $methods['first']['source']), 'hash covers exact method bytes');
$nested = SourceInventory::methods('<?php class A { function one() { function cmpDni() {} } function two() { function cmpDni() {} } }');
check(array_keys($nested) === ['one', 'two'], 'nested named helpers belong to their enclosing method');
$inline = SourceInventory::methods('<?php class A { function q() { $db->prepare("UPDATE x SET n=1"); } }');
check($inline['q']['inline_sql_literals'][0]['sql_literal'] === '"UPDATE x SET n=1"', 'inline SQL outside dictionary is retained');
try { SourceInventory::requireMethods($fixture, ['missing']); throw new LogicException('Unexpected success'); }
catch (RuntimeException $e) { check($e->getMessage() === 'Missing method: missing', 'missing required method fails explicitly'); }
try { SourceInventory::methods('<?php function broken() {'); throw new LogicException('Unexpected success'); }
catch (RuntimeException $e) { check($e->getMessage() === 'Unclosed method: broken', 'truncated body is not treated as absent or complete'); }
try { SourceInventory::methods('<?php class A { function same() {} } class B { function same() {} }'); throw new LogicException('Unexpected success'); }
catch (RuntimeException $e) { check($e->getMessage() === 'Ambiguous method: same', 'duplicate names fail instead of choosing wrong class'); }
$sql = <<<'PHP'
<?php $this->consultesBD_Web = ['q' => 'SELECT 1', 'q' => 'UPDATE example SET n=1'];
$this->consultesBD_Moodle = ['q' => 'DELETE FROM example'];
PHP;
$definitions = SourceInventory::queryDefinitions($sql, ['consultesBD_Web.q', 'consultesBD_Moodle.q']);
check(count($definitions) === 3, 'duplicate SQL definitions retained for manual review');
check($definitions[2]['reference'] === 'consultesBD_Moodle.q', 'same SQL key in different database dictionary stays separate');
try { SourceInventory::queryDefinitions($sql, ['consultesBD_Web.absent']); throw new LogicException('Unexpected success'); }
catch (RuntimeException $e) { check(str_starts_with($e->getMessage(), 'Unresolved query definition:'), 'missing SQL never silently omitted'); }
$root = dirname(__DIR__, 2);
foreach (['original/intranet/Intranet.php', 'codi-drive/intranet-actual/Intranet.php', 'intranet/Intranet.php'] as $path) {
    $source = file_get_contents($root . '/' . $path);
    $selected = SourceInventory::requireMethods($source, ['anularFactura', 'guardarDadesFactura_Factures',
        'modalAnularFactura_Factures', 'confirmaBaixa_modalDonarBaixa', 'realitzarCanviCurs_modalCanviCurs']);
    check(count($selected) === 5, "all five complete methods in $path");
    check(str_contains($selected['anularFactura']['source'], 'return $mostrar;'), "long cancellation method tail retained in $path");
}
echo "$passed PASS / 0 FAIL; source inspection only, no application execution\n";
