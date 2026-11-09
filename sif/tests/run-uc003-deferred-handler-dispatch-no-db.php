<?php

declare(strict_types=1);

/**
 * UC-003: deferred per-source dispatch with the REAL SIF router and the
 * canonical RedsysCallbackDispatcher. Synthetic source handlers only.
 * No MySQL, callback, payments, invoices, SMTP, AES keys or AEAT.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysDeferredCallbackDispatcher;
use Prisma\Sif\Service\RedsysIntentHandler;

final class Uc003DeferredNoDatabasePdo extends PDO
{
    public function __construct() {}
}

final class Uc003DeferredFakeHandler implements RedsysIntentHandler
{
    public int $calls = 0;

    public function __construct(private string $type) {}

    public function sourceType(): string
    {
        return $this->type;
    }

    public function issueFromIntentSnapshot(PDO $db, string $dsOrder, array $snapshot): array
    {
        ++$this->calls;
        return [
            'ok' => true,
            'source_type' => $this->type,
            'ds_order' => $dsOrder,
            'snapshot' => $snapshot,
        ];
    }
}

$passed = 0;
$failed = 0;
$assert = static function (bool $ok, string $description) use (&$passed, &$failed): void {
    echo ($ok ? 'PASS ' : 'FAIL '), $description, PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$job = static fn(string $type, string $json = '{"payment":{"amount":"80.00"}}'): array => [
    'SOURCE_TYPE' => $type,
    'DS_ORDER' => '373172386332',
    'SNAPSHOT_JSON' => $json,
];
$db = new Uc003DeferredNoDatabasePdo();
$counts = ['CURS' => 0, 'PACK' => 0, 'GRUP' => 0, 'REGAL' => 0, 'USOC_ALUMNE' => 0];
$handlers = [];
$factories = [];
foreach (array_keys($counts) as $type) {
    $factories[$type] = static function () use (&$counts, &$handlers, $type): RedsysIntentHandler {
        ++$counts[$type];
        if ($type === 'GRUP') {
            // An unselected, unparseable handler must never be loaded.
            throw new ParseError('SYNTHETIC_GROUP_CLASS_UNAVAILABLE');
        }
        $handlers[$type] = new Uc003DeferredFakeHandler($type);
        return $handlers[$type];
    };
}
$dispatcher = new RedsysDeferredCallbackDispatcher($factories);
$assert(array_sum($counts) === 0, 'constructor registers factories without loading any handler');
$assert(!class_exists('Prisma\\Sif\\Service\\RedsysGroupInvoiceService', false),
    'unselected real GRUP class was not loaded in the test process');

$course = $dispatcher->process($db, $job('CURS'));
$assert(($course['source_type'] ?? '') === 'CURS'
    && ($course['ds_order'] ?? '') === '373172386332'
    && ($course['snapshot']['payment']['amount'] ?? '') === '80.00',
    'CURS selects canonical original snapshot/DS_ORDER');
$assert($counts === ['CURS' => 1, 'PACK' => 0, 'GRUP' => 0, 'REGAL' => 0, 'USOC_ALUMNE' => 0],
    'CURS never instantiates PACK, GRUP, REGAL or USOC handler');
$assert(!class_exists('Prisma\\Sif\\Service\\RedsysGroupInvoiceService', false),
    'CURS never autoloads real GRUP PHP source');

$dispatcher->process($db, $job('curs', '{"payment":{"amount":"5.00"}}'));
$assert($counts['CURS'] === 1 && $handlers['CURS']->calls === 2,
    'source lookup keeps legacy uppercase normalization and caches selected handler');

$dispatcher->process($db, $job('PACK'));
$dispatcher->process($db, $job('REGAL'));
$dispatcher->process($db, $job('USOC_ALUMNE'));
$assert($counts === ['CURS' => 1, 'PACK' => 1, 'GRUP' => 0, 'REGAL' => 1, 'USOC_ALUMNE' => 1],
    'PACK, REGAL and USOC_ALUMNE instantiate only the matching handler');

$groupError = false;
try {
    $dispatcher->process($db, $job('GRUP'));
} catch (ParseError $e) {
    $groupError = $e->getMessage() === 'SYNTHETIC_GROUP_CLASS_UNAVAILABLE';
}
$assert($groupError && $counts['GRUP'] === 1,
    'a broken GRUP handler remains fail-closed for a GRUP job');
$dispatcher->process($db, $job('CURS'));
$assert($handlers['CURS']->calls === 3,
    'failure in one source does not poison the already loaded CURS handler');

$unknownRejected = false;
try {
    $dispatcher->process($db, $job('MISSING'));
} catch (SifException $e) {
    $unknownRejected = true;
}
$assert($unknownRejected && array_sum($counts) === 5,
    'unknown source fails existing validation without fallback or initialization');

$invalidRejected = false;
$priorCalls = $handlers['CURS']->calls;
try {
    $dispatcher->process($db, $job('CURS', 'not-json'));
} catch (SifException $e) {
    $invalidRejected = true;
}
$assert($invalidRejected && $handlers['CURS']->calls === $priorCalls,
    'original dispatcher still rejects malformed frozen snapshot before issuing');

$badFactoryRejected = false;
try {
    new RedsysDeferredCallbackDispatcher(['CURS' => new Uc003DeferredFakeHandler('CURS')]);
} catch (InvalidArgumentException $e) {
    $badFactoryRejected = true;
}
$assert($badFactoryRejected, 'reject non-closure handler factory');

$badKeyRejected = false;
try {
    new RedsysDeferredCallbackDispatcher(['curs' => static fn() => new Uc003DeferredFakeHandler('CURS')]);
} catch (InvalidArgumentException $e) {
    $badKeyRejected = true;
}
$assert($badKeyRejected, 'reject noncanonical source keys');

$emptyRejected = false;
try {
    new RedsysDeferredCallbackDispatcher([]);
} catch (InvalidArgumentException $e) {
    $emptyRejected = true;
}
$assert($emptyRejected, 'reject an empty handler map');

$mismatchRejected = false;
try {
    $wrong = new RedsysDeferredCallbackDispatcher([
        'GRUP' => static fn() => new Uc003DeferredFakeHandler('CURS'),
    ]);
    $wrong->process($db, $job('GRUP'));
} catch (LogicException $e) {
    $mismatchRejected = true;
}
$assert($mismatchRejected, 'reject factory returning handler for another economic source');

$withheldRejected = false;
try {
    $dispatcher->process($db, $job('WITHDRAWN_COURSE_DEBT'));
} catch (SifException $e) {
    $withheldRejected = true;
}
$assert($withheldRejected, 'withdrawn debt source unavailable without explicit factory');

$withdrawn = new RedsysDeferredCallbackDispatcher([
    'WITHDRAWN_COURSE_DEBT' => static fn() =>
        new Uc003DeferredFakeHandler('WITHDRAWN_COURSE_DEBT'),
]);
$received = $withdrawn->process($db, $job('WITHDRAWN_COURSE_DEBT'));
$assert(($received['source_type'] ?? '') === 'WITHDRAWN_COURSE_DEBT',
    'approved opt-in withdrawn debt keeps its dedicated source without other handlers');

$script = file_get_contents(dirname(__DIR__) . '/scripts/process-redsys-callback-queue.php');
$assert(is_string($script)
    && str_contains($script, 'new RedsysDeferredCallbackDispatcher($handlerFactories)')
    && !str_contains($script, 'new RedsysCallbackDispatcher(['),
    'production worker wires deferred dispatcher and not eager all-handler list');
foreach (['CURS', 'PACK', 'GRUP', 'REGAL', 'USOC_ALUMNE', 'WITHDRAWN_COURSE_DEBT'] as $type) {
    $assert(str_contains($script, "'" . $type . "' =>")
        || str_contains($script, "['" . $type . "'] ="),
        'production worker declares exact source ' . $type);
}
$assert(str_contains($script, "getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED') === '1'"),
    'withdrawn-debt production handler remains behind its original explicit flag');
$assert(str_contains($script, 'new RedsysCallbackWorker(')
    && str_contains($script, 'RedsysCallbackQueueClock::now($db)')
    && str_contains($script, "'RETRY'")
    && str_contains($script, "'INCIDENT'"),
    'worker retains canonical locks, retry and incident execution entrypoint');

$manifest = json_decode(
    (string) file_get_contents(dirname(__DIR__) . '/config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR
);
$assert(count(array_filter($manifest['sifFiles'] ?? [],
    static fn(string $path): bool => $path === 'src/Service/RedsysDeferredCallbackDispatcher.php')) === 1,
    'PAY deployment manifest includes deferred router exactly once');

echo "UC-003 deferred handler dispatch: {$passed} passed, {$failed} failed (synthetic, no DB).", PHP_EOL;
exit($failed === 0 ? 0 : 1);
