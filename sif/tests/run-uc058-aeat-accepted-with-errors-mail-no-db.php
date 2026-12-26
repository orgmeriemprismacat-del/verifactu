<?php

declare(strict_types=1);

/**
 * UC-058: AEAT accepted-with-errors must not block course payment confirmation.
 * Fake PDO is read-only, returns no PDF; never calls actual PDF storage or SMTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CoursePaymentFiscalMailAttachment;

final class AcceptedWithErrorsMailFakeDb extends PDO
{
    public array $queries = [];

    public function __construct(public string $aeatStatus)
    {
    }

    public function inTransaction(): bool
    {
        return false;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(trim($query), 'SELECT ')
            || str_contains($query, 'FOR UPDATE')) {
            throw new RuntimeException('Only read-only invoice checks are expected');
        }
        $scope = str_contains($query, 'FROM factura WHERE UUID_FACTURA = ?')
            ? 'INVOICE' : (str_contains($query, 'FROM factura_documents')
                ? 'DOCUMENT' : 'UNKNOWN');
        if ($scope === 'UNKNOWN') {
            throw new RuntimeException('Unexpected SQL source');
        }
        $this->queries[] = $scope;
        return new AcceptedWithErrorsMailFakeStatement($this, $scope);
    }
}

final class AcceptedWithErrorsMailFakeStatement extends PDOStatement
{
    public function __construct(
        private AcceptedWithErrorsMailFakeDb $db,
        private string $scope
    ) {
    }

    public function execute(?array $params = null): bool
    {
        if ($params !== ['aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee']) {
            throw new RuntimeException('Invoice UUID must be bound');
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_ASSOC) {
            throw new RuntimeException('Expected associative fake SQL result');
        }
        return $this->scope === 'INVOICE'
            ? [[
                'UUID_FACTURA' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'NUM_VISIBLE' => 'A2026/000001',
                'ESTAT_FACTURA' => 'ISSUED',
                'ESTAT_AEAT' => $this->db->aeatStatus,
            ]]
            : [];
    }
}

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $label);
    }
    ++$checks;
};

// Exercise the original active-AEAT gate independently of private flags.
require_once dirname(__DIR__) . '/config/load-runtime-secrets.php';
putenv('SIF_AEAT_ENABLED=1');
$guard = new CoursePaymentFiscalMailAttachment();
foreach (['ACCEPTED', 'ACCEPTED_WITH_ERRORS'] as $state) {
    $db = new AcceptedWithErrorsMailFakeDb($state);
    $result = $guard->prepare(
        $db,
        'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        'fiscal@example.test',
        '/unreadable-private-pdf-custody'
    );
    $check($result === ['ready' => false, 'reason' => 'WAIT_PDF'],
        $state . ' proceeds to real private PDF readiness, not AEAT review');
    $check($db->queries === ['INVOICE', 'DOCUMENT'],
        $state . ' performs only two read-only queries; no SMTP nor PDF access');
    $check(CoursePaymentFiscalMailAttachment::isAeatRegistered($state),
        $state . ' is registered with AEAT');
    try {
        CoursePaymentFiscalMailAttachment::aeatHoldReason($state);
        throw new RuntimeException('Registered AEAT status was marked as mail hold');
    } catch (LogicException) {
        $check(true, $state . ' can never be misclassified as a mail hold');
    }
}
foreach ([
    'PENDING' => 'WAIT_AEAT',
    'REJECTED' => 'REVIEW_AEAT',
    'REVIEW' => 'REVIEW_AEAT',
    'ERROR' => 'REVIEW_AEAT',
    'NO_VERIFACTU' => 'REVIEW_AEAT',
] as $state => $reason) {
    $db = new AcceptedWithErrorsMailFakeDb($state);
    $result = $guard->prepare(
        $db,
        'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        'fiscal@example.test',
        '/unreadable-private-pdf-custody'
    );
    $check($result === ['ready' => false, 'reason' => $reason],
        $state . ' does not allow a fiscal PDF to leave the outbox');
    $check($db->queries === ['INVOICE'],
        $state . ' must stop before invoice PDF query');
    $check(!CoursePaymentFiscalMailAttachment::isAeatRegistered($state),
        $state . ' is not an acknowledged AEAT registration');
}
$inspector = (string) file_get_contents(
    dirname(__DIR__) . '/src/Service/PostPaymentPipelineInspector.php'
);
$check(substr_count($inspector, 'CoursePaymentFiscalMailAttachment::isAeatRegistered') === 1
    && str_contains($inspector, 'CoursePaymentFiscalMailAttachment::canDeliverDuringPause(')
    && substr_count($inspector, '!$aeatRegistered && !$transitionalMail') === 2,
    'Pipeline inspector agrees with actual fiscal mail registration gate');
$check(str_contains($inspector, "requires_subsanation")
    && str_contains($inspector, 'AEAT_ACCEPTED_WITH_ERRORS_REVIEW_SUBSANATION'),
    'An accepted-with-errors invoice retains visible fiscal follow-up');
$check(str_contains($inspector, "MAIL_DELIVERY_REQUIRES_REVIEW")
    && str_contains($inspector, "WAIT_PRIVATE_PDF"),
    'Mail and document safeguards remain independent of AEAT acceptance');
echo "UC-058 accepted-with-errors mail policy: {$checks} PASS, no MySQL/SMTP\n";
