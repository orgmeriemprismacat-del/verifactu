<?php

declare(strict_types=1);

// Real WEB policy + real SIF public entrypoints + real legacy snapshot reader.
// Synthetic PDO rows only. SIF I/O is a canary, never a real connection.
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/../../web/app/inc/JasomNovicePaymentGate.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;

final class Uc116PayBoundaryReached extends RuntimeException {}
final class Uc116PaySifSpy extends PDO
{
    public int $effects = 0;
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function beginTransaction(): bool { $this->effects++; throw new Uc116PayBoundaryReached(); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    { $this->effects++; throw new Uc116PayBoundaryReached(); }
}
final class Uc116PayLegacyRows extends PDO
{
    public function __construct(public int $type, public mixed $status) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM inscripcions')) {
            return new Uc116PayRow([
                'ID'=>901,'ANY'=>2026,'MES'=>'10','CURS'=>'SYNTHETIC',
                'A_PAGAR'=>'50.00','PAGAMENT'=>'0.00','FRACCIONAT'=>0,
                'TIPUS_DESC'=>$this->type,'VALID_DESC'=>$this->status,
            ], [999]);
        }
        if (str_contains($query, 'FROM curs')) {
            return new Uc116PayRow(['NOM_CURS'=>'Synthetic course','ID_PREU'=>1], [2026,'10','SYNTHETIC']);
        }
        throw new RuntimeException('Unexpected legacy query');
    }
}
final class Uc116PayRow extends PDOStatement
{
    public function __construct(private array $row, private array $expectedParams) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== $this->expectedParams) throw new RuntimeException('Wrong binding');
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->row; }
}

$reflection = new ReflectionClass(RedsysCoursePaymentIntentService::class);
// Only the snapshot dependency is needed before the fail-closed boundary.
// Uninitialized later dependencies must never be touched in rejected cases.
$service = $reflection->newInstanceWithoutConstructor();
$reflection->getProperty('legacySnapshots')->setValue($service, new LegacyCourseSnapshotRepository());
$input = [
    'idpag'=>999,'terminal'=>'1','requested_amount'=>'50.00',
    // Browser claims must not override the authoritative PDO row.
    'VALID_DESC'=>1,'TIPUS_DESC'=>0,
    'billing_confirmation'=>[
        'billing'=>['name'=>'Synthetic Student','nif'=>'TEST00001','address'=>'Synthetic Street',
            'cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'synthetic@example.invalid'],
        'payer'=>['name'=>'Synthetic Student','document'=>'TEST00001','source'=>'PAY_CHECKOUT_DECLARED'],
        'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),
    ],
];
$pass=0; $fail=0;
foreach ([5,6,7,8] as $type) {
    foreach ([0,'0',2,null,'UNKNOWN',true,'1junk',1.5,1,'1'] as $status) {
        $approved = $status === 1 || $status === '1';
        foreach (['WEB','create','createForPayCheckout'] as $entry) {
            $spy = new Uc116PaySifSpy();
            $label = $entry . ' type=' . $type . ' status=' . json_encode($status);
            try {
                if ($entry === 'WEB') {
                    try {
                        JasomNovicePaymentGate::authorizeEnrollment([
                            'enrollment_id'=>901,'course_code'=>'SYNTHETIC','course_title'=>'Synthetic course',
                            'course_price'=>'50.00','already_paid'=>'0.00','fractional'=>0,
                            'discount_type'=>$type,'discount_status'=>$status,
                        ], ['idPag'=>'999','importPagare'=>'50.00','VALID_DESC'=>1]);
                        if (!$approved) throw new LogicException('Pending/unknown state allowed');
                    } catch (RuntimeException $e) {
                        if ($approved || $e->getMessage() !== 'PAYMENT_NOT_AVAILABLE') throw $e;
                    }
                } else {
                    try {
                        $service->$entry($spy,new Uc116PayLegacyRows($type,$status),$input);
                        throw new LogicException('Expected boundary not reached');
                    } catch (SifException $e) {
                        if ($approved || $e->getCode() !== 409 || $spy->effects !== 0
                            || $e->getMessage() !== 'Documentary discount is not in a payable state.') throw $e;
                    } catch (Uc116PayBoundaryReached $e) {
                        if (!$approved) throw new LogicException('SIF I/O before pending gate');
                    }
                }
                $pass++; echo 'PASS ' . $label . "\n";
            } catch (Throwable $e) {
                $fail++; echo 'FAIL ' . $label . ': ' . get_class($e) . ' ' . $e->getMessage() . "\n";
            }
        }
    }
}
echo "UC-116 documentary payment gate: {$pass} PASS / {$fail} FAIL (synthetic PDO, no MySQL/HTTP/Redsys)\n";
exit($fail === 0 ? 0 : 1);
