<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Contract;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IdpagInspectionRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Service\IdpagInspectionService;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/intranet/TpvReconciliationUpload.php';
require_once dirname(__DIR__, 3) . '/intranet/PaymentReconciliationContext.php';
require_once dirname(__DIR__, 3) . '/intranet/SifReconciliationClient.php';

/**
 * Full PHP classes + in-memory SQL, with FOR UPDATE removed and NOW adapted.
 * This verifies orchestration, NOT MySQL syntax, locks or bank authenticity.
 */
final class Uc025DiagnosticWorkflowTest
{
    private function csv(array $changes = []): string
    {
        $header = ['Fecha', 'Hora', 'Terminal', 'Tipo', 'Pedido', 'Estado', 'Importe', 'Moneda', 'Euros', 'Titular', 'Concepto', 'Devuelto', 'Extra'];
        $row = array_replace(['16/10/2026', '12:00', '0001', 'Autorización', '000123AB', 'Autorizada',
            '23,40', 'EUR', '23,40', 'PRIVATE', 'Text; amb separador', '0', ''], $changes);
        $stream = fopen('php://temp', 'w+b');
        fputcsv($stream, $header, ';', '"', '');
        fputcsv($stream, $row, ';', '"', '');
        rewind($stream);
        $bytes = stream_get_contents($stream);
        fclose($stream);
        return $bytes;
    }

    private function service(\PDO $db, ?TransactionRunner $runner = null): TpvReconciliationService
    {
        return new TpvReconciliationService($runner ?? new TransactionRunner($db), new TpvReconciliationRepository(new UuidGenerator()));
    }

    public function testParserPreservesOrderAndExactLocalizedAmount(): void
    {
        $bytes = $this->csv([6 => '1.234,56', 8 => '1.234,56']);
        $result = (new \TpvStatementParser())->parse($bytes);
        Assert::same(hash('sha256', $bytes), $result['input_hash']);
        Assert::same('000123AB', $result['rows'][0]['ds_order']);
        Assert::same('1234.56', $result['rows'][0]['amount']);
        Assert::same('2026-10-16', $result['rows'][0]['movement_date']);
        Assert::same(false, str_contains(json_encode($result), 'PRIVATE'));
    }

    public function testParserRejectsUnknownOrReorderedHeaders(): void
    {
        [$header, $body] = explode("\n", $this->csv(), 2);
        $invalidHeaders = [
            implode(';', array_fill(0, 13, 'X')),
            str_replace('Fecha;Hora', 'Hora;Fecha', $header),
            str_replace('Euros', 'EUROS_RENAMED', $header),
        ];
        foreach ($invalidHeaders as $invalidHeader) {
            Assert::throws(\InvalidArgumentException::class,
                fn () => (new \TpvStatementParser())->parse($invalidHeader . "\n" . $body), 422);
        }
        Assert::same('REDSYS13-EXACT-V3', (new \TpvStatementParser())->parse($this->csv())['parser_version']);
    }

    public function testParserHandlesWindowsEncodingAndBom(): void
    {
        $parser = new \TpvStatementParser();
        Assert::same('23.40', $parser->parse("\xEF\xBB\xBF" . $this->csv())['rows'][0]['amount']);
        Assert::same('CHARGE', $parser->parse(mb_convert_encoding($this->csv(), 'Windows-1252', 'UTF-8'))['rows'][0]['movement_type']);
    }

    public function testParserRefundAndQuotedNewline(): void
    {
        $result = (new \TpvStatementParser())->parse($this->csv([3 => 'Devolución', 10 => "Text\nsegona línia"]));
        Assert::same('REFUND', $result['rows'][0]['movement_type']);
        Assert::same(2, $result['rows'][0]['source_line']);
    }

    public function testParserFailClosedOnUnsupportedCurrencyAndIncoherentEuros(): void
    {
        $parser = new \TpvStatementParser();
        $good = $parser->parse($this->csv([6 => '1.234,56', 7 => 'EUR', 8 => '1234.56']));
        Assert::same('1234.56', $good['rows'][0]['amount']);
        Assert::same('REDSYS13-EXACT-V3', $good['parser_version']);
        foreach ([
            [7 => 'USD'], [7 => ''], [7 => 'GBP'], [7 => '978'],
            [6 => '22,00'], [8 => '22,00'], [6 => '23,41'],
            [6 => '-23,40'],
        ] as $bad) {
            Assert::throws(\InvalidArgumentException::class,
                fn () => $parser->parse($this->csv($bad)), 422);
        }
    }

    public function testParserRejectsMalformedAuthorizedMovements(): void
    {
        foreach ([[8 => '1.234'], [8 => '1,234.56'], [8 => '1.001'], [8 => '-1'], [8 => '0'],
            [8 => '10000000000.00'], [0 => '31/02/2026'], [4 => '=1+2'], [5 => 'No Autorizada pero Autorizada'],
            [3 => 'Autorización extra']] as $bad) {
            Assert::throws(\InvalidArgumentException::class, fn () => (new \TpvStatementParser())->parse($this->csv($bad)), 422);
        }
    }

    public function testParserDenialIsExplicitlyExcluded(): void
    {
        $csv = $this->csv();
        $second = explode("\n", trim($this->csv([5 => 'No autorizada'])));
        $result = (new \TpvStatementParser())->parse($csv . $second[1] . "\n");
        Assert::same(1, count($result['rows']));
        Assert::same([['source_line' => 3, 'reason' => 'NOT_AUTHORIZED']], $result['ignored_rows']);
        Assert::throws(\InvalidArgumentException::class, fn () => (new \TpvStatementParser())->parse($this->csv([5 => 'Denegada'])), 422);
    }

    public function testParserRejectsBinaryShapeAndMissingHeader(): void
    {
        foreach (["\0", 'a;b;c', explode("\n", trim($this->csv()))[1]] as $bad) {
            Assert::throws(\InvalidArgumentException::class, fn () => (new \TpvStatementParser())->parse($bad), 422);
        }
    }

    public function testParserLimitsIncludeIgnoredMovementsAndExactMaximum(): void
    {
        $parser = new \TpvStatementParser();
        Assert::same('9999999999.99', $parser->parse($this->csv([6 => '9999999999.99', 8 => '9999999999.99']))['rows'][0]['amount']);
        Assert::throws(\InvalidArgumentException::class, fn () => $parser->parse(str_repeat('x', \TpvStatementParser::MAX_BYTES + 1)), 422);
        $row = explode("\n", trim($this->csv([5 => 'Denegada'])))[1] . "\n";
        Assert::throws(\InvalidArgumentException::class, fn () => $parser->parse($this->csv() . str_repeat($row, 5000)), 422);
    }

    public function testCustodyIsIdempotentAndVerifiesExactBytes(): void
    {
        $root = $this->temp();
        try {
            $store = new \TpvStatementEvidenceStore($root, dirname(__DIR__, 3) . '/sif/public');
            $bytes = $this->csv();
            $hash = $store->put($bytes);
            Assert::same($hash, $store->put($bytes));
            Assert::same($bytes, file_get_contents($root . '/' . $hash . '.tpv'));
            Assert::same(0600, fileperms($root . '/' . $hash . '.tpv') & 0777);
            file_put_contents($root . '/' . $hash . '.tpv', 'corrupted');
            Assert::throws(\RuntimeException::class, fn () => $store->put($bytes), 503);
        } finally { $this->clean($root); }
    }

    public function testCustodyRejectsPublicRootAndSymlinkTarget(): void
    {
        $root = $this->temp();
        try {
            Assert::throws(\RuntimeException::class, fn () => new \TpvStatementEvidenceStore($root, $root), 503);
            $store = new \TpvStatementEvidenceStore($root, dirname(__DIR__, 3) . '/sif/public');
            $bytes = $this->csv();
            file_put_contents($root . '/other', $bytes);
            symlink($root . '/other', $root . '/' . hash('sha256', $bytes) . '.tpv');
            Assert::throws(\RuntimeException::class, fn () => $store->put($bytes), 503);
        } finally { $this->clean($root); }
    }

    public function testCustodyRejectsBroadenedPermissionsWithoutOverwriting(): void
    {
        $root = $this->temp();
        $public = dirname(__DIR__, 3) . '/sif/public';
        try {
            $store = new \TpvStatementEvidenceStore($root, $public);
            $bytes = $this->csv();
            $hash = $store->put($bytes);
            $target = $root . '/' . $hash . '.tpv';
            chmod($target, 0644);
            Assert::throws(\RuntimeException::class, fn () => $store->put($bytes), 503);
            Assert::same($bytes, file_get_contents($target));
            chmod($target, 0600);
            Assert::same($hash, $store->put($bytes));

            chmod($root, 0777);
            Assert::throws(\RuntimeException::class,
                fn () => new \TpvStatementEvidenceStore($root, $public), 503);
            Assert::throws(\RuntimeException::class, fn () => $store->put($bytes), 503);
            chmod($root, 0700);
            Assert::same($hash, $store->put($bytes));
        } finally {
            @chmod($root, 0700);
            $this->clean($root);
        }
    }

    public function testUploadToRealServicePersistsReplaysAndReevaluates(): void
    {
        $root = $this->temp();
        try {
            $db = new Uc025MemoryPdo();
            $upload = new \TpvReconciliationUpload(new \TpvStatementParser(),
                new \TpvStatementEvidenceStore($root, dirname(__DIR__, 3) . '/sif/public'));
            $send = fn (array $p) => $this->service($db)->reconcile($p['input_hash'], $p['idempotency_key'], 'operator', $p['correlation_id'], $p['rows']) + ['_http_status' => 200];
            $review = '00000000-0000-0000-0000-000000000001';
            $first = $upload->process($this->csv(), $review, $send);
            Assert::same('MISSING_SOURCE', $first['items'][0]['RESULT']);
            Assert::same(true, $first['evidence_custodied']);
            $second = $upload->process($this->csv(), $review, $send);
            Assert::same($first['uuid_run'], $second['uuid_run']);
            Assert::same(true, $second['idempotency_reused']);
            $third = $upload->process($this->csv(), '00000000-0000-0000-0000-000000000002', $send);
            Assert::notSame($first['uuid_run'], $third['uuid_run']);
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        } finally { $this->clean($root); }
    }

    public function testUploadCannotClaimSuccessWithoutSifConfirmation(): void
    {
        $root = $this->temp();
        try {
            $upload = new \TpvReconciliationUpload(new \TpvStatementParser(),
                new \TpvStatementEvidenceStore($root, dirname(__DIR__, 3) . '/sif/public'));
            foreach ([[], ['ok' => true, '_http_status' => 302],
                ['ok' => false, '_http_status' => 200], ['ok' => true, '_http_status' => 200, 'status' => 'RUNNING']] as $bad) {
                Assert::throws(\RuntimeException::class, fn () => $upload->process($this->csv(),
                    '00000000-0000-0000-0000-000000000001', fn () => $bad), 502);
            }
            Assert::throws(\InvalidArgumentException::class, fn () => $upload->process($this->csv(), 'bad', fn () => []), 422);
        } finally { $this->clean($root); }
    }

    public function testUploadRejectsIncompleteOrMismatchedCompletedRun(): void
    {
        $root = $this->temp();
        try {
            $upload = new \TpvReconciliationUpload(new \TpvStatementParser(),
                new \TpvStatementEvidenceStore($root, dirname(__DIR__, 3) . '/sif/public'));
            $valid = [
                '_http_status' => 200, 'ok' => true, 'status' => 'COMPLETED',
                'creates_payments' => false, 'creates_invoices' => false,
                'uuid_run' => '00000000-0000-0000-0000-000000000010',
                'idempotency_reused' => false,
                'summary' => ['rows' => 1, 'matched' => 0, 'pending' => 0,
                    'conflicts' => 0, 'missing_source' => 1],
                'items' => [[
                    'SOURCE_REFERENCE' => '000123AB', 'RESULT' => 'MISSING_SOURCE',
                    'difference' => ['source_line' => 2, 'movement_type' => 'CHARGE',
                        'amount' => '23.40', 'movement_date' => '2026-10-16'],
                ]],
            ];
            $review = '00000000-0000-0000-0000-000000000001';
            Assert::same($valid['uuid_run'], $upload->process($this->csv(), $review,
                fn () => $valid)['uuid_run']);

            $badResponses = [];
            $bad = $valid; unset($bad['uuid_run']); $badResponses[] = $bad;
            $bad = $valid; $bad['uuid_run'] = 'not-an-uuid'; $badResponses[] = $bad;
            $bad = $valid; $bad['items'] = []; $badResponses[] = $bad;
            $bad = $valid; $bad['summary']['rows'] = 2; $badResponses[] = $bad;
            $bad = $valid; $bad['summary']['missing_source'] = 0; $badResponses[] = $bad;
            $bad = $valid; $bad['items'][0]['RESULT'] = 'MATCHED'; $badResponses[] = $bad;
            $bad = $valid; $bad['items'][0]['SOURCE_REFERENCE'] = 'OTHER'; $badResponses[] = $bad;
            $bad = $valid; $bad['items'][0]['difference']['source_line'] = 3; $badResponses[] = $bad;
            $bad = $valid; $bad['items'][0]['difference']['amount'] = '23.41'; $badResponses[] = $bad;
            $bad = $valid; unset($bad['items'][0]['difference']); $badResponses[] = $bad;
            $bad = $valid; $bad['idempotency_reused'] = 'false'; $badResponses[] = $bad;
            $bad = $valid; unset($bad['summary']); $badResponses[] = $bad;
            foreach ($badResponses as $bad) {
                Assert::throws(\RuntimeException::class, fn () => $upload->process(
                    $this->csv(), $review, fn () => $bad
                ), 502);
            }
        } finally { $this->clean($root); }
    }

    public function testRepeatedFileOrderCannotBecomeMatched(): void
    {
        $db = new Uc025MemoryPdo();
        $row = ['ds_order' => '000123AB', 'movement_type' => 'CHARGE', 'amount' => '23.40', 'movement_date' => '2026-10-16'];
        $result = $this->service($db)->reconcile(str_repeat('a', 64), 'repeated', 'actor', 'corr', [$row, $row]);
        Assert::same(2, $result['summary']['conflicts']);
        Assert::same('MULTIPLE_FILE_MOVEMENTS_FOR_ORDER', $result['items'][0]['DIFFERENCE_CODE']);
    }

    public function testTransientPreCommitFailureNeedsNewRequest(): void
    {
        foreach ([1062, 1213, 1205] as $code) {
            $db = new Uc025MemoryPdo();
            $db->failureCode = $code;
            $rows = [['ds_order' => '001', 'movement_type' => 'CHARGE', 'amount' => '1.00', 'movement_date' => '2026-10-16']];
            Assert::throws(SifException::class, fn () => $this->service($db)->reconcile(
                str_repeat('a', 64), 'retry', 'actor', 'corr', $rows
            ), 503);
            Assert::same(1, $db->begins);
            Assert::same(1, $db->rollbacks);
            // New request/new runner after the synthetic transient has cleared.
            // The review/idempotency key and normalized rows remain identical.
            $result = $this->service($db)->reconcile(str_repeat('a', 64), 'retry', 'actor', 'corr', $rows);
            Assert::same(true, $result['ok']);
            Assert::same(2, $db->begins);
        }
    }

    public function testCommitFailureIsNotAutomaticallyRetried(): void
    {
        $db = new Uc025MemoryPdo();
        $db->failCommit = true;
        $uncertainCommit = \Prisma\Sif\Exception\CommitOutcomeUnknownException::class;
        $expected = class_exists($uncertainCommit) ? $uncertainCommit : \PDOException::class;
        Assert::throws($expected, fn () => $this->service($db)->reconcile(str_repeat('a', 64), 'commit', 'actor', 'corr',
            [['ds_order' => '001', 'movement_type' => 'CHARGE', 'amount' => '1.00', 'movement_date' => '2026-10-16']]));
        Assert::same(1, $db->begins);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
    }

    public function testForeignRunTypeCannotBeReused(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO reconciliation_run(UUID_RUN,IDEMPOTENCY_KEY,INPUT_HASH,STATUS,RECONCILIATION_TYPE,SOURCE_SYSTEM)
            VALUES ('foreign','key','" . str_repeat('a', 64) . "','COMPLETED','OTHER','WEB')");
        Assert::throws(SifException::class, fn () => $this->service($db)->reconcile(str_repeat('a', 64), 'key', 'actor', 'corr',
            [['ds_order' => '001', 'movement_type' => 'CHARGE', 'amount' => '1.00', 'movement_date' => '2026-10-16']]), 409);
    }

    public function testInspectorDoesNotCallSharedIdpagDoublePayment(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO inscripcions(ID,IDPAG,TIPUS_INSC) VALUES (1,15,'P'),(2,15,'P')");
        $db->exec("INSERT INTO payment_transaction(UUID_PAYMENT,IDPAG,TIPUS_MOVIMENT,ESTAT,IMPORT,DS_ORDER)
            VALUES ('p1',15,'CHARGE','CONFIRMED','10.00','001'),('p2',15,'CHARGE','CONFIRMED','10.00','002')");
        $service = new IdpagInspectionService(new IdpagInspectionRepository());
        $result = $service->inspect($db, $db, ['action' => 'inspect_idpag', 'idpag' => '15']);
        Assert::same('REVIEW_REQUIRED', $result['classification']);
        Assert::same(false, in_array('MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER', $result['findings'], true));
        Assert::same(false, $result['bank_settlement_verified']);
        Assert::same(2, count($result['snapshot']['payments']));
        $db->exec("UPDATE payment_transaction SET DS_ORDER='001'");
        $result = $service->inspect($db, $db, ['action' => 'inspect_idpag', 'idpag' => 15]);
        Assert::same(true, in_array('MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER', $result['findings'], true));
    }

    public function testInspectorIncludesIntentsJobsAndSignedEvidenceBeforePayment(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO inscripcions(ID,IDPAG,TIPUS_INSC) VALUES (1,15,'G'),(2,15,'G')");
        $db->exec("INSERT INTO redsys_payment_intent(UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,
            EXPECTED_AMOUNT,CURRENCY,STATUS,CREATED_AT)
            VALUES ('intent-15','00015',15,'GRUP','25.50','EUR','PENDING','2026-10-18'),
                   ('intent-16','00016',16,'CURS','19.00','EUR','PENDING','2026-10-18')");
        $db->exec("INSERT INTO redsys_callback_queue(UUID_JOB,UUID_INTENT,STATUS,ATTEMPTS)
            VALUES ('job-15','intent-15','RETRY',2),('job-16','intent-16','QUEUED',0)");
        $db->exec("INSERT INTO redsys_signed_callback_evidence(DS_ORDER,STATUS,IMPORT,RESPONSE_CODE)
            VALUES ('00015','CAPTURED','25.50','0000')");
        $result = (new IdpagInspectionService(new IdpagInspectionRepository()))->inspect(
            $db, $db, ['action' => 'inspect_idpag', 'idpag' => 15]
        );
        Assert::same('REVIEW_REQUIRED', $result['classification']);
        Assert::same(1, count($result['snapshot']['intents']));
        Assert::same('intent-15', $result['snapshot']['intents'][0]['UUID_INTENT']);
        Assert::same(1, count($result['snapshot']['jobs']));
        Assert::same('job-15', $result['snapshot']['jobs'][0]['UUID_JOB']);
        Assert::same(1, count($result['snapshot']['signed_evidence']));
        Assert::same('00015', $result['snapshot']['signed_evidence'][0]['DS_ORDER']);
        Assert::same(true, in_array('REDSYS_INTENT_WITHOUT_CONFIRMED_CHARGE',
            $result['findings'], true));
        Assert::same(false, $result['bank_settlement_verified']);
        Assert::same(false, in_array('MULTIPLE_CONFIRMED_CHARGES_SAME_ORDER',
            $result['findings'], true));
        Assert::same(false, array_key_exists('SNAPSHOT_JSON', $result['snapshot']['intents'][0]));
        Assert::same(false, array_key_exists('LAST_ERROR', $result['snapshot']['jobs'][0]));
    }

    public function testInspectorSignedEvidenceUsesExactOrderIdentity(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO inscripcions (ID, IDPAG, TIPUS_INSC) VALUES (1,19,'G')");
        $db->exec("INSERT INTO redsys_payment_intent
            (UUID_INTENT,DS_ORDER,IDPAG,SOURCE_TYPE,EXPECTED_AMOUNT,CURRENCY,STATUS,CREATED_AT)
            VALUES ('intent-19','AbC019',19,'GRUP','12.00','EUR','PENDING','2026-10-21'),
                   ('intent-20','abc019',20,'CURS','12.00','EUR','PENDING','2026-10-21')");
        $db->exec("INSERT INTO redsys_signed_callback_evidence
            (DS_ORDER,STATUS,IMPORT,RESPONSE_CODE)
            VALUES ('AbC019','CAPTURED','12.00','0000'),
                   ('abc019','CAPTURED','12.00','0000')");
        $result = (new IdpagInspectionService(new IdpagInspectionRepository()))
            ->inspect($db, $db, ['action' => 'inspect_idpag', 'idpag' => 19]);
        Assert::same(1, count($result['snapshot']['signed_evidence']));
        Assert::same('AbC019', $result['snapshot']['signed_evidence'][0]['DS_ORDER']);
        Assert::same(false, $result['bank_settlement_verified']);
    }

    public function testInspectorPaginationAndNoPersonalColumns(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO inscripcions(ID,IDPAG,TIPUS_INSC) VALUES (1,15,'P'),(2,15,'P'),(3,16,'G'),(4,16,'G')");
        $service = new IdpagInspectionService(new IdpagInspectionRepository());
        $first = $service->inspect($db, $db, ['action' => 'search_idpag_candidates', 'limit' => 1]);
        Assert::same(15, $first['next_after_idpag']);
        $next = $service->inspect($db, $db, ['action' => 'search_idpag_candidates', 'after_idpag' => 15, 'limit' => 1]);
        Assert::same(null, $next['next_after_idpag']);
        Assert::same(16, (int) $next['candidates'][0]['IDPAG']);
        foreach (['-1', '1 OR 1=1', [], true, '18446744073709551616', '01', '1e4', ' 15', '15.0', 0] as $bad) {
            Assert::throws(SifException::class, fn () => $service->inspect($db, $db, ['action' => 'inspect_idpag', 'idpag' => $bad]), 422);
        }
    }

    public function testInspectorAcceptsUnsignedBigintAndPaginatesWithoutTruncation(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO inscripcions(ID,IDPAG,TIPUS_INSC)
                   VALUES (21,2147483648,'P'),(22,2147483648,'P'),
                          (23,2147483649,'G'),(24,2147483649,'G')");
        $service = new IdpagInspectionService(new IdpagInspectionRepository());
        $first = $service->inspect($db, $db,
            ['action' => 'search_idpag_candidates', 'after_idpag' => '2147483647', 'limit' => 1]);
        Assert::same(2147483648, $first['next_after_idpag']);
        $next = $service->inspect($db, $db,
            ['action' => 'search_idpag_candidates', 'after_idpag' => (string) $first['next_after_idpag'], 'limit' => 1]);
        Assert::same(null, $next['next_after_idpag']);
        Assert::same(2147483649, (int) $next['candidates'][0]['IDPAG']);
        $observed = $service->inspect($db, $db,
            ['action' => 'inspect_idpag', 'idpag' => '2147483648']);
        Assert::same(2147483648, $observed['idpag']);
        Assert::same(2, count($observed['snapshot']['enrollments']));
        Assert::same('18446744073709551615', $service->inspect($db, $db,
            ['action' => 'inspect_idpag', 'idpag' => '18446744073709551615'])['idpag']);
    }

    public function testInspectorPreservesBrowserUnsafeIdpagAcrossPagesAndSnapshot(): void
    {
        $db = new Uc025MemoryPdo();
        $db->exec("INSERT INTO inscripcions(ID,IDPAG,TIPUS_INSC)
                   VALUES (31,9007199254740993,'P'),(32,9007199254740993,'P'),
                          (33,9007199254740995,'G'),(34,9007199254740995,'G')");
        $service = new IdpagInspectionService(new IdpagInspectionRepository());

        $first = $service->inspect($db, $db, [
            'action' => 'search_idpag_candidates',
            'after_idpag' => '9007199254740991', 'limit' => 1,
        ]);
        Assert::same('9007199254740993', $first['candidates'][0]['IDPAG']);
        Assert::same('9007199254740993', $first['next_after_idpag']);

        $second = $service->inspect($db, $db, [
            'action' => 'search_idpag_candidates',
            'after_idpag' => $first['next_after_idpag'], 'limit' => 1,
        ]);
        Assert::same('9007199254740995', $second['candidates'][0]['IDPAG']);
        Assert::same(null, $second['next_after_idpag']);

        $snapshot = $service->inspect($db, $db, [
            'action' => 'inspect_idpag', 'idpag' => '9007199254740993',
        ]);
        Assert::same('9007199254740993', $snapshot['idpag']);
        Assert::same('9007199254740993', $snapshot['snapshot']['enrollments'][0]['IDPAG']);
        Assert::same(2, count($snapshot['snapshot']['enrollments']));
        Assert::same(false, $snapshot['creates_payments']);
    }

    public function testInspectorReportsTruncationRatherThanCompleteScope(): void
    {
        $db = new Uc025MemoryPdo();
        for ($i = 1; $i <= 201; ++$i) $db->exec("INSERT INTO inscripcions(ID,IDPAG) VALUES ($i,1)");
        $result = (new IdpagInspectionService(new IdpagInspectionRepository()))->inspect($db, $db, ['action' => 'inspect_idpag', 'idpag' => 1]);
        Assert::same('INCOMPLETE_SCOPE', $result['classification']);
        Assert::same(['enrollments'], $result['truncated_sources']);
        Assert::same(200, count($result['snapshot']['enrollments']));
    }

    public function testReviewIdentitySurvivesReloadAndCannotCrossActors(): void
    {
        $previous = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $initial = \PaymentReconciliationContext::reviewId('operator');
            Assert::same(1, preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $initial));
            Assert::same($initial, \PaymentReconciliationContext::reviewId('operator'));
            $explicit = '00000000-0000-0000-0000-000000000002';
            Assert::same($explicit, \PaymentReconciliationContext::reviewId('operator', $explicit));
            Assert::same($explicit, \PaymentReconciliationContext::reviewId('operator'));
            Assert::throws(\InvalidArgumentException::class,
                fn () => \PaymentReconciliationContext::reviewId('operator', 'bad'), 422);
            Assert::same($explicit, \PaymentReconciliationContext::reviewId('operator'));
            $other = \PaymentReconciliationContext::reviewId('other-operator');
            Assert::notSame($explicit, $other);
            Assert::throws(\RuntimeException::class,
                fn () => \PaymentReconciliationContext::reviewId('operator', $explicit), 403);
            Assert::notSame($explicit, \PaymentReconciliationContext::reviewId('operator'));
        } finally {
            $_SESSION = $previous;
        }
    }

    public function testChannelGateAndCsrfFailClosed(): void
    {
        $keys = ['SIF_ENV', 'INTRANET_RECONCILIATION_ENABLED', 'INTRANET_RECONCILIATION_EXPECTED_HOST', 'INTRANET_ALLOWED_ORIGINS'];
        $old = array_map('getenv', $keys);
        $server = $_SERVER;
        $session = $_SESSION ?? [];
        try {
            putenv('SIF_ENV=development'); putenv('INTRANET_RECONCILIATION_ENABLED=1');
            putenv('INTRANET_RECONCILIATION_EXPECTED_HOST=intranet-dev.prisma.cat');
            $_SERVER['HTTP_HOST'] = 'intranet.prisma.cat';
            Assert::throws(\RuntimeException::class, fn () => \PaymentReconciliationContext::assertEnabled(), 503);
            $_SERVER['HTTP_HOST'] = 'intranet-dev.prisma.cat';
            \PaymentReconciliationContext::assertEnabled();
            putenv('INTRANET_ALLOWED_ORIGINS=https://intranet-dev.prisma.cat');
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['HTTP_ORIGIN'] = 'https://intranet-dev.prisma.cat';
            $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
            unset($_SERVER['HTTP_REFERER']);
            $_SESSION['uc025_csrf'] = 'synthetic-token';
            Assert::throws(\RuntimeException::class, fn () => \PaymentReconciliationContext::assertPost(['csrf_token' => 'wrong']), 403);
            \PaymentReconciliationContext::assertPost(['csrf_token' => 'synthetic-token']);
            $_SERVER['HTTP_ORIGIN'] = 'https://evil.invalid';
            Assert::throws(\RuntimeException::class, fn () => \PaymentReconciliationContext::assertPost(['csrf_token' => 'synthetic-token']), 403);
        } finally {
            foreach ($keys as $i => $key) putenv($old[$i] === false ? $key : $key . '=' . $old[$i]);
            $_SERVER = $server; $_SESSION = $session;
        }
    }

    public function testTransportBlocksCrossEnvironmentBeforeNetwork(): void
    {
        $old = [getenv('SIF_ENV'), getenv('INTRANET_RECONCILIATION_SIF_ORIGIN')];
        try {
            putenv('SIF_ENV=development');
            putenv('INTRANET_RECONCILIATION_SIF_ORIGIN=https://pay.prisma.cat');
            Assert::throws(\RuntimeException::class, fn () => (new \SifReconciliationClient())->inspect('actor', ['FINANCE'], []), 503);
            putenv('INTRANET_RECONCILIATION_SIF_ORIGIN=https://pay-dev.prisma.cat/path');
            Assert::throws(\RuntimeException::class, fn () => (new \SifReconciliationClient())->inspect('actor', ['FINANCE'], []), 503);
        } finally {
            foreach (['SIF_ENV', 'INTRANET_RECONCILIATION_SIF_ORIGIN'] as $i => $key) putenv($old[$i] === false ? $key : $key . '=' . $old[$i]);
        }
    }

    private function temp(): string
    {
        $path = sys_get_temp_dir() . '/uc025-test-' . bin2hex(random_bytes(8));
        mkdir($path, 0700);
        return $path;
    }

    private function clean(string $root): void
    {
        foreach (glob($root . '/*') ?: [] as $path) unlink($path);
        rmdir($root);
    }
}

final class Uc025MemoryPdo extends \PDO
{
    public int $failureCode = 0;
    public bool $failCommit = false;
    public int $begins = 0;
    public int $rollbacks = 0;

    public function __construct()
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->sqliteCreateFunction('NOW', static fn (...$ignored) => '2026-10-16 12:00:00', -1);
        $this->exec('CREATE TABLE reconciliation_run (ID INTEGER PRIMARY KEY, UUID_RUN TEXT UNIQUE, RECONCILIATION_TYPE TEXT,
            SOURCE_SYSTEM TEXT, INPUT_HASH TEXT, IDEMPOTENCY_KEY TEXT UNIQUE, STATUS TEXT, STARTED_BY TEXT,
            CORRELATION_ID TEXT, STARTED_AT TEXT, FINISHED_AT TEXT, SUMMARY_JSON TEXT);
            CREATE TABLE reconciliation_item (ID INTEGER PRIMARY KEY, UUID_ITEM TEXT, UUID_RUN TEXT, ITEM_TYPE TEXT,
            SOURCE_REFERENCE TEXT, UUID_FACTURA TEXT, UUID_PAYMENT TEXT, RESULT TEXT, DIFFERENCE_CODE TEXT,
            DIFFERENCE_JSON TEXT, RESOLUTION_STATUS TEXT, RESOLUTION_ACTION TEXT, CREATED_AT TEXT);
            CREATE TABLE inscripcions (ID INTEGER PRIMARY KEY, IDPAG INTEGER, TIPUS_INSC TEXT, `ANY` INTEGER,
            MES TEXT, CURS TEXT, `INSC CURS` TEXT);
            CREATE TABLE payment_transaction (ID INTEGER PRIMARY KEY, UUID_PAYMENT TEXT, IDPAG INTEGER,
            TIPUS_MOVIMENT TEXT, ESTAT TEXT, IMPORT TEXT, DS_ORDER TEXT, METODE TEXT, SOURCE_CHANNEL TEXT, DATA_MOVIMENT TEXT);
            CREATE TABLE redsys_notifications (ID INTEGER PRIMARY KEY, IDPAG INTEGER, DS_ORDER TEXT, STATUS TEXT,
            SIGNATURE_VALID INTEGER, IMPORT TEXT, RESPONSE_CODE TEXT, SIGNATURE_VERSION TEXT, PAYLOAD_HASH TEXT,
            CREATED_AT TEXT, UPDATED_AT TEXT);
            CREATE TABLE redsys_payment_intent (UUID_INTENT TEXT PRIMARY KEY, DS_ORDER TEXT, IDPAG INTEGER,
                SOURCE_TYPE TEXT, EXPECTED_AMOUNT TEXT, CURRENCY TEXT, STATUS TEXT, EXPIRES_AT TEXT, CREATED_AT TEXT);
            CREATE TABLE redsys_callback_queue (ID INTEGER PRIMARY KEY, UUID_JOB TEXT, UUID_INTENT TEXT,
                STATUS TEXT, ATTEMPTS INTEGER, UUID_PAYMENT TEXT, UUID_FACTURA TEXT);
            CREATE TABLE redsys_signed_callback_evidence (ID INTEGER PRIMARY KEY, DS_ORDER TEXT, STATUS TEXT,
            IMPORT TEXT, RESPONSE_CODE TEXT, PAYLOAD_HASH TEXT, SIGNATURE_VERSION TEXT);
            CREATE TABLE fact_rels (ID INTEGER PRIMARY KEY, IDPAG INTEGER, UUID_FACTURA TEXT, SOURCE_TYPE TEXT, SOURCE_ID INTEGER, DS_ORDER TEXT);
            CREATE TABLE payment_allocation (ID INTEGER PRIMARY KEY, UUID_PAYMENT TEXT, UUID_FACTURA TEXT,
            IMPORT_ASSIGNAT TEXT, TIPUS_ASSIGNACIO TEXT);
            CREATE TABLE payment_external_receipt_claim (RECEIPT_KEY TEXT, UUID_PAYMENT TEXT, RECEIPT_TYPE TEXT);
            CREATE TABLE factura (UUID_FACTURA TEXT, NUM_VISIBLE TEXT, EMESA_ABANS_COBRAMENT INTEGER, ESTAT_COBRAMENT TEXT)');
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if ($this->failureCode !== 0 && str_contains($query, 'FROM reconciliation_run')) {
            $code = $this->failureCode;
            $this->failureCode = 0;
            $error = new \PDOException('Synthetic IDEMPOTENCY_KEY collision or lock failure');
            $error->errorInfo = ['HY000', $code, 'synthetic'];
            throw $error;
        }
        return parent::prepare(preg_replace('/BINARY e\\.DS_ORDER = BINARY ([pnri])\\.DS_ORDER/',
                    'e.DS_ORDER COLLATE BINARY = $1.DS_ORDER COLLATE BINARY',
                    str_replace('AND BINARY DS_ORDER = BINARY ?', 'AND DS_ORDER COLLATE BINARY = ?',
                        str_replace(' FOR UPDATE', '', $query))), $options);
    }

    public function beginTransaction(): bool { ++$this->begins; return parent::beginTransaction(); }
    public function rollBack(): bool { ++$this->rollbacks; return parent::rollBack(); }
    public function commit(): bool
    {
        if ($this->failCommit) {
            $error = new \PDOException('Synthetic COMMIT failure');
            $error->errorInfo = ['HY000', 1213, 'synthetic'];
            throw $error;
        }
        return parent::commit();
    }
}
