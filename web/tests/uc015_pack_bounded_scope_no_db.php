<?php

declare(strict_types=1);

/**
 * UC-015: exercise the real PACK mysqli reader on php -n with a fake DB.
 * No MySQL, session, payment intent, invoice, migration, or external call.
 */
if (extension_loaded('mysqli')) {
    throw new RuntimeException('Use php -n; real mysqli must not be loaded');
}

class mysqli
{
    public int $rowsToReturn = 0;
    public string $fetchMode = 'probe';
    public int $statements = 0;
    public ?Uc015PackCountStatement $last = null;

    public function prepare(string $sql): Uc015PackCountStatement
    {
        ++$this->statements;
        if (!str_contains($sql, "i.TIPUS_INSC='P'")
            || !str_contains($sql, 'LIMIT 2001')
            || !str_contains($sql, 'LEFT JOIN curs c ON')
            || str_contains($sql, 'INNER JOIN curs c ON')) {
            throw new RuntimeException('UNBOUNDED_OR_FOREIGN_PACK_SELECT');
        }
        $this->last = new Uc015PackCountStatement($this->rowsToReturn, $this->fetchMode);
        return $this->last;
    }
}
final class Uc015PackCountStatement
{
    public bool $closed = false;
    public bool $bindingOutputAttempted = false;
    public int $num_rows;
    private int $fetchCount = 0;

    public function __construct(int $count, private string $mode)
    {
        $this->num_rows = $count;
    }
    public function bind_param(string $types, &...$parameters): bool
    {
        if ($types !== 'i' || $parameters[0] !== 940) {
            throw new RuntimeException('INVALID_IDPAG_BIND');
        }
        return true;
    }
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function close(): void { $this->closed = true; }
    public function bind_result(&...$values): bool
    {
        $this->bindingOutputAttempted = true;
        return true;
    }
    public function fetch(): ?bool
    {
        if ($this->mode === 'early_eof' || $this->mode === 'partial_error') {
            ++$this->fetchCount;
            if ($this->fetchCount <= 2) return true;
            return $this->mode === 'early_eof' ? null : false;
        }
        throw new RuntimeException('EXPECTED_BOUNDED_READER_CONTINUES');
    }
}

require dirname(__DIR__) . '/app/inc/PackPaymentGate.php';

putenv('SIF_ENV=development');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
$_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';

$checks = 0;
$verify = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$post = ['idPag'=>'940', 'dni'=>'12345678Z', 'importPagare'=>'20.00'];
$db = new mysqli();

foreach ([0, 1, 2001, 5000] as $count) {
    $db->rowsToReturn = $count;
    try {
        PackPaymentGate::assertCanPrepare($db, $post);
        throw new RuntimeException('Oversized/incomplete pack was accepted');
    } catch (RuntimeException $e) {
        $verify($e->getMessage() === 'PACK_PAYMENT_NOT_AVAILABLE',
            'bounded rejects count ' . $count);
    }
    $verify($db->last !== null && $db->last->closed
        && !$db->last->bindingOutputAttempted,
        'count denied before reading commercial rows or intent ' . $count);
}
foreach ([2, 2000] as $count) {
    $db->rowsToReturn = $count;
    try {
        PackPaymentGate::assertCanPrepare($db, $post);
        throw new RuntimeException('Synthetic row fetch probe missed');
    } catch (RuntimeException $e) {
        $verify($e->getMessage() === 'EXPECTED_BOUNDED_READER_CONTINUES',
            'authorized count reaches normal row reader ' . $count);
    }
    $verify($db->last !== null && $db->last->bindingOutputAttempted,
        'complete-size candidate is not accidentally rejected ' . $count);
}
foreach (['early_eof', 'partial_error'] as $mode) {
    $db->rowsToReturn = 3;
    $db->fetchMode = $mode;
    try {
        PackPaymentGate::assertCanPrepare($db, $post);
        throw new RuntimeException('Incomplete PACK reader accepted');
    } catch (RuntimeException $e) {
        $verify($e->getMessage() === 'PACK_PAYMENT_NOT_AVAILABLE',
            'partial/failing fetch rejects entire scope: ' . $mode);
    }
    $verify($db->last !== null && $db->last->closed
        && $db->last->bindingOutputAttempted,
        'partial reader closes statement before payment: ' . $mode);
}
$verify($db->statements === 8, 'only eight intended bounded SELECTs executed');
$verify(session_status() === PHP_SESSION_NONE, 'no PAY session opened');
echo "UC015 PACK bounded DB scope fake mysqli: {$checks} PASS / 0 FAIL\n";
