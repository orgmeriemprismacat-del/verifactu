<?php
declare(strict_types=1);
// Execute the actual reservation INSERT lifecycle against a fake statement,
// without a database, e-mail, payment, or real reservation.
final class GiftInsertFakeStmt {
    public int $affected_rows = 1;
    public int $executed = 0;
    public bool $ok = true;
    public function bind_param(string $types, &...$args): bool { return strlen($types) === count($args); }
    public function execute(): bool { $this->executed++; return $this->ok; }
    public function fetch(): never { throw new RuntimeException('FETCH_ON_INSERT'); }
}
final class GiftInsertFakeDb {
    public GiftInsertFakeStmt $stmt;
    public int $closed = 0;
    public function __construct() { $this->stmt = new GiftInsertFakeStmt(); }
    public function prepare(string $sql): GiftInsertFakeStmt { return $this->stmt; }
    public function closeStmt(): void { $this->closed++; }
    public function lastInsertId(): int { return 123; }
}
function check(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
function runInsert(string $block, GiftInsertFakeDb $connexio): int {
    $insertBD = 'INSERT fixture';
    $nomCognoms = $dniBD = $buyerType = $buyerIssuer = $telfBD = $emailBD = $cpBD =
        $adrecaBD = $pobleBD = $codiCursH = $insertNomCursBD = $preuRealBD = $destiBD =
        $dedicatoriaBD = $origenBD = $codiRegalBD = $estilBD = $observacionsBD = $countryBD = $buyerProvince = '';
    eval($block);
    return $idInserit;
}
$repo = dirname(__DIR__,2);
foreach (['web/app/RegalCurs.php','sif/private/checkout-release/RegalCurs.php'] as $path) {
    $src = file_get_contents($repo . '/' . $path);
    $start = strpos($src, '            $stmtIns=$connexio->prepare($insertBD);', strpos($src,'INSERT INTO regal (NOMC, NIFC, TIPUS_DOCUMENT_COMPRADOR'));
    $end = strpos($src, '            if ((int) $idInserit <= 0)', $start);
    check($start !== false && $end !== false, 'reservation block missing');
    $block = substr($src,$start,$end-$start);
    $db = new GiftInsertFakeDb();
    check(runInsert($block,$db) === 123 && $db->closed === 1 && $db->stmt->executed === 1, 'one successful INSERT and close');
    foreach ([false,true] as $executeResult) {
        $db = new GiftInsertFakeDb();
        $db->stmt->ok = $executeResult;
        $db->stmt->affected_rows = 0;
        try { runInsert($block,$db); throw new LogicException('failed INSERT accepted'); }
        catch (RuntimeException $error) { check($error->getMessage() === 'GIFT_RESERVATION_INSERT_FAILED', 'expected failure'); }
        check($db->closed === 1 && $db->stmt->executed === 1, 'failed insert closed');
    }
}
echo "UC017 gift reservation INSERT lifecycle PASS (no DB/network)\n";
