<?php
declare(strict_types=1);

// This suite is PURE fake PDO: no migrations, SIF transaction, AEAT or money.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\Uc023FrozenFiscalApprovalRepository;

final class Uc023ApprovalStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool
    {
        if (!is_array($params) || $params === []) throw new RuntimeException('No bound approval identity');
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}
final class Uc023ApprovalDb extends PDO
{
    public array $sql = [];
    public function __construct(private array $rows, private array $audits, private bool $transaction = true) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (preg_match('/^\s*SELECT\b/i', $query) !== 1
            || !str_contains($query, 'FOR UPDATE')) {
            throw new RuntimeException('Approval gate used a write or unlocked read');
        }
        $this->sql[] = $query;
        if (str_contains($query, 'FROM uc023_fiscal_approval')) {
            return new Uc023ApprovalStatement($this->rows);
        }
        if (str_contains($query, 'FROM sif_audit_event')) {
            return new Uc023ApprovalStatement($this->audits);
        }
        throw new RuntimeException('Unknown approval SQL');
    }
}
function uc023FiscalAssert(bool $passed, string $message): void
{
    if (!$passed) throw new RuntimeException($message);
}
$uuid = '11111111-1111-4111-8111-111111111111';
$fiscal = [
    'origin'=>'SIF_FROZEN_APPROVED',
    'approval_source'=>'SIF_VERIFIED_INTRANET_FISCAL',
    'uuid_operation'=>$uuid,
    'inscription_id'=>17, 'idpag'=>90, 'receipt_amount'=>'40.00',
    'created_by'=>'secretaria-test',
    'billing'=>[
        'name'=>'Entitat Sintetica','nif'=>'B00000000','address'=>'Carrer 1',
        'cp'=>'08000','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'
    ],
    'product'=>['concept'=>'Curs docent','detail'=>'Formació exempta per l’article 20.Uno.9'],
    'tax'=>[
        'iva_regim'=>'EXEMPT','exemption_reason'=>'E1','iva_pct'=>'0.00',
        'iva_import'=>'0.00','legal_basis'=>'LIVA_20_UNO_9'
    ]
];
$scope=['uuid_operation'=>$uuid, 'inscription_id'=>17,'idpag'=>90];
$receipt=['amount'=>'40.00'];
$digest=Uc023FrozenFiscalApprovalRepository::digest($fiscal);
$row=[
    'UUID_OPERATION'=>$uuid,'ID_INSC'=>'17','IDPAG'=>'90','RECEIPT_AMOUNT'=>'40.00',
    'STATUS'=>'APPROVED','SNAPSHOT_JSON'=>json_encode($fiscal,JSON_THROW_ON_ERROR),
    'SNAPSHOT_HASH'=>$digest,'ACTOR_ID'=>'secretaria-test','ACTOR_ROLE'=>'SECRETARIA',
    'APPROVAL_SOURCE'=>'SIF_VERIFIED_INTRANET_FISCAL','REQUEST_ID'=>'REQ-UC023-1'
];
$audit=['ACTOR_ID'=>'secretaria-test','ACTOR_ROLE'=>'SECRETARIA','REQUEST_ID'=>'REQ-UC023-1'];
$repo=new Uc023FrozenFiscalApprovalRepository();
$db=new Uc023ApprovalDb([$row],[$audit]);
$repo->assertApprovedLocked($db,$scope,$receipt,$fiscal);
uc023FiscalAssert(count($db->sql)===2,'Both immutable approval and operator audit must be locked');

$rejects=0;
$bad=[
    [[],[$audit],$scope,$receipt,$fiscal],
    [[$row],[], $scope,$receipt,$fiscal],
    [[$row,$row],[$audit],$scope,$receipt,$fiscal],
    [[array_replace($row,['STATUS'=>'REVOKED'])],[$audit],$scope,$receipt,$fiscal],
    [[array_replace($row,['SNAPSHOT_HASH'=>str_repeat('a',64)])],[$audit],$scope,$receipt,$fiscal],
    [[array_replace($row,['RECEIPT_AMOUNT'=>'50.00'])],[$audit],$scope,$receipt,$fiscal],
    [[$row],[array_replace($audit,['ACTOR_ROLE'=>'OTHER'])],$scope,$receipt,$fiscal],
    [[$row],[$audit,$audit],$scope,$receipt,$fiscal],
    [[$row],[$audit],$scope,['amount'=>'0.0'],$fiscal],
    [[$row],[$audit],$scope,$receipt,array_replace($fiscal,['origin'=>'BROWSER_CONFIRMED'])],
    [[$row],[$audit],$scope,$receipt,array_replace($fiscal,['billing'=>array_replace($fiscal['billing'],['province'=>null])])],
    [[$row],[$audit],array_replace($scope,['idpag'=>91]),$receipt,$fiscal],
];
foreach ($bad as [$rows,$audits,$s,$pay,$snapshot]) {
    try {
        $repo->assertApprovedLocked(new Uc023ApprovalDb($rows,$audits),$s,$pay,$snapshot);
        throw new RuntimeException('UC023 forged or incomplete fiscal approval accepted');
    } catch (\Prisma\Sif\Exception\SifException $expected) {
        ++$rejects;
    }
}
try {
    $repo->assertApprovedLocked(new Uc023ApprovalDb([$row],[$audit],false),$scope,$receipt,$fiscal);
    throw new RuntimeException('Nontransactional fiscal approval accepted');
} catch (\Prisma\Sif\Exception\SifException $expected) { ++$rejects; }
uc023FiscalAssert($rejects===count($bad)+1,'Negative fiscal cases not all rejected');
echo "UC023 durable fiscal approval fake PDO: 1 valid / {$rejects} rejects; no DB/HTTP/AEAT or CHARGE\n";
