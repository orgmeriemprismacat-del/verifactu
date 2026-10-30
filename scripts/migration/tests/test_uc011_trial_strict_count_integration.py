#!/usr/bin/env python3
"""UC011 DEV trial SQL failure gates, executing the exact trial PHP with fake PDO.

Copies real production trial + autoload + private-input + strict-count classes into
an isolated synthetic checkout. All DB objects are in-memory PDO subclasses;
no database, network, fiscal receipt or invoice writer is reachable.
"""
from __future__ import annotations

import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

REPO = Path(__file__).resolve().parents[3]

FAKE_DATABASE = r'''<?php
namespace Prisma\Sif\Database;

final class FakeStatement extends \PDOStatement {
    public function __construct(private string $kind) {}
    public function execute(?array $params = null): bool {
        $mode = getenv('UC011_SQL_FAILURE') ?: 'NONE';
        return !($mode === $this->kind . '_EXECUTE_FALSE');
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $orientation = \PDO::FETCH_ORI_NEXT, int $offset = 0): mixed {
        if ($this->kind === 'SOURCE_INVOICE') {
            return ['id' => 123, 'tipus' => 'A', 'any' => '2024',
                    'ordre' => '1', 'entitat' => 'PRISMA', 'num' => 'A2024/1'];
        }
        if ($this->kind === 'POSTFLIGHT_STATUS') {
            return ['ESTAT_FACTURA' => 'HISTORICAL', 'ESTAT_AEAT' => 'NO_VERIFACTU',
                    'SOURCE_CHANNEL' => 'MIGRACIO'];
        }
        return false;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
        return [];
    }
    public function fetchColumn(int $column = 0): mixed {
        $failure = getenv('UC011_SQL_FAILURE') ?: 'NONE';
        if ($failure === $this->kind . '_FETCH_FALSE') return false;
        if ($failure === $this->kind . '_INVALID') return 'NOT_A_NUMBER';
        return match ($this->kind) {
            'DBNAME_SIF' => 'sif_dev',
            'DBNAME_LEGACY' => 'gestio_dev',
            'LEGACY_COUNT' => $failure === 'LEGACY_COUNT_POSITIVE' ? '1' : '0',
            'SIF_COUNT' => $failure === 'SIF_COUNT_POSITIVE' ? '1' : '0',
            'POSTFLIGHT_REGISTRES_COUNT' => $failure === 'POSTFLIGHT_REGISTRES_COUNT_POSITIVE' ? '1' : '0',
            'POSTFLIGHT_QUEUE_COUNT' => $failure === 'POSTFLIGHT_QUEUE_COUNT_POSITIVE' ? '1' : '0',
            default => false,
        };
    }
}
final class FakePDO extends \PDO {
    public function __construct(private string $role) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false {
        return new FakeStatement($this->role === 'sif' ? 'DBNAME_SIF' : 'DBNAME_LEGACY');
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false {
        if ($this->role === 'legacy') {
            if (str_starts_with($query, 'SELECT * FROM `factures`')) return new FakeStatement('SOURCE_INVOICE');
            if (str_starts_with($query, 'SELECT * FROM `facts_rels`')) return new FakeStatement('SOURCE_RELATIONS');
            if (str_contains($query, 'SELECT COUNT(*) FROM `factures`')) return new FakeStatement('LEGACY_COUNT');
        } else {
            if (str_contains($query, 'FROM fact_rels r INNER JOIN factura f')) return new FakeStatement('ORIGIN');
            if (str_contains($query, 'SELECT COUNT(*) FROM factura_registres')) return new FakeStatement('POSTFLIGHT_REGISTRES_COUNT');
            if (str_contains($query, 'SELECT COUNT(*) FROM fiscal_queue')) return new FakeStatement('POSTFLIGHT_QUEUE_COUNT');
            if (str_contains($query, 'SELECT ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL')) return new FakeStatement('POSTFLIGHT_STATUS');
            if (str_contains($query, 'SELECT COUNT(*) FROM factura')) return new FakeStatement('SIF_COUNT');
        }
        throw new \RuntimeException('UNEXPECTED_SQL_STATEMENT');
    }
}
final class ConnectionFactory {
    public static function make(array $config): \PDO {return new FakePDO('sif');}
    public static function makeLegacy(array $config): \PDO {return new FakePDO('legacy');}
}
'''

FAKE_LEGACY_ADAPTER = r'''<?php
namespace Prisma\Sif\Service;
final class HistoricalInvoiceLegacyPayloadAdapter {
    public function prepare(array $invoice, array $links, array $evidence): array {
        return [
            'payload' => [
                'idempotency_key' => 'UC011-SYNTHETIC-123',
                'num_visible' => 'A2024/1','series'=>'A','year'=>2024,'num_seq'=>1,
                'invoice_status'=>'HISTORICAL','aeat_status'=>'NO_VERIFACTU',
                'source_channel'=>'MIGRACIO',
            ],
            'source' => ['explicit_inscription_count'=>0],
        ];
    }
}
'''

FAKE_CLAIM_PREFLIGHT = r'''<?php
namespace Prisma\Sif\Service;
final class HistoricalInvoiceLegacyCoveragePreflight {
    public function inspect(\PDO $db): array {
        return ['schema_state'=>'APPLIED','blocking_count'=>0];
    }
    public static function readyForControlledImport(array $inspection): bool {
        return true;
    }
}
'''


FAKE_WRITER = r'''<?php
namespace Prisma\Sif\Service;
final class HistoricalInvoiceMigrationService {
    public function __construct(mixed ...$dependencies) {}
    public function importHistoricalInvoice(array $payload): array {
        return ['uuid_factura'=>'synthetic-sif-uuid', 'idempotency_reused'=>false];
    }
}
'''

FAKE_BUILDER = r'''<?php
namespace Prisma\Sif\Service;
final class HistoricalInvoicePayloadBuilder {}
'''

FAKE_REPOSITORY = r'''<?php
namespace Prisma\Sif\Repository;
final class HistoricalInvoiceMigrationRepository {
    public function __construct(mixed ...$dependencies) {}
}
'''

FAKE_TRANSACTION = r'''<?php
namespace Prisma\Sif\Database;
final class TransactionRunner {
    public function __construct(\PDO $db) {}
}
'''

FAKE_UUID = r'''<?php
namespace Prisma\Sif\Domain;
final class UuidGenerator {}
'''


class UC011TrialStrictCountIntegration(unittest.TestCase):
    def setUp(self) -> None:
        self.php = shutil.which('php')
        if not self.php:
            self.skipTest('PHP CLI unavailable')
        self.temp = tempfile.TemporaryDirectory(prefix='uc011_trial_count_')
        self.addCleanup(self.temp.cleanup)
        root = Path(self.temp.name)
        self.checkout = root / 'checkout'
        self.private = root / 'secret'
        self.private.mkdir()
        for sub in ('sif/src/Service','sif/src/Database','sif/src/Repository',
                    'sif/src/Domain','sif/config','sif/scripts','sif/public'):
            (self.checkout/sub).mkdir(parents=True,exist_ok=True)
        for path in (
            'sif/src/autoload.php',
            'sif/scripts/uc011-historical-dev-trial.php',
            'sif/src/Service/HistoricalInvoicePrivateInputGuard.php',
            'sif/src/Service/HistoricalInvoiceStrictCount.php',
        ):
            shutil.copyfile(REPO/path,self.checkout/path)
        (self.checkout/'sif/src/Database/ConnectionFactory.php').write_text(FAKE_DATABASE,encoding='utf-8')
        (self.checkout/'sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php').write_text(
            FAKE_LEGACY_ADAPTER,encoding='utf-8')
        (self.checkout/'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php').write_text(
            FAKE_CLAIM_PREFLIGHT,encoding='utf-8')
        for path,code in (
            ('sif/src/Service/HistoricalInvoiceMigrationService.php',FAKE_WRITER),
            ('sif/src/Service/HistoricalInvoicePayloadBuilder.php',FAKE_BUILDER),
            ('sif/src/Repository/HistoricalInvoiceMigrationRepository.php',FAKE_REPOSITORY),
            ('sif/src/Database/TransactionRunner.php',FAKE_TRANSACTION),
            ('sif/src/Domain/UuidGenerator.php',FAKE_UUID),
        ):
            (self.checkout/path).write_text(code,encoding='utf-8')
        (self.checkout/'sif/config/sif.php').write_text(
            "<?php return ['env'=>'development','db'=>['dsn'=>'mysql:host=fake;dbname=sif_dev'],"
            "'legacy_db'=>['dsn'=>'mysql:host=fake;dbname=gestio_dev']];\n",encoding='utf-8')
        self.source=self.private/'trial.json'
        self.source.write_text(json.dumps({'items':[{'legacy_id':123,'evidence':{'reviewed':True}}]}),encoding='utf-8')

    def trial(self, failure: str, execute: bool = False) -> tuple[int, dict, str]:
        args=[self.php,str(self.checkout/'sif/scripts/uc011-historical-dev-trial.php'),
              f'--manifest={self.source}']
        if execute:
            args.extend(['--execute-dev', '--confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV'])
        env={**os.environ,'UC011_SQL_FAILURE':failure,'SIF_ENV':'development'}
        out=subprocess.run(args,stdout=subprocess.PIPE,stderr=subprocess.PIPE,
                           text=True,timeout=15,check=False,env=env)
        try:
            parsed=json.loads(out.stdout)
        except ValueError as exc:
            raise AssertionError(f'Invalid JSON stderr={out.stderr!r} stdout={out.stdout!r}') from exc
        for prohibited in ('SQLSTATE','PDOException','PRIVATE_PAYLOAD','synthetic-evidence',str(self.private)):
            self.assertNotIn(prohibited,out.stdout)
        return out.returncode,parsed,out.stderr

    def assertRefuses(self, mode: str, code: str, execute: bool = False) -> None:
        ret,j,err=self.trial(mode, execute=execute)
        self.assertNotEqual(ret,0,(j,err))
        self.assertIs(j['ok'],False)
        self.assertEqual(j['error_code'],code)
        self.assertEqual(j['mode'],'STOPPED')

    def test_normal_preview_is_read_only(self):
        ret,j,_=self.trial('NONE')
        self.assertEqual(ret,0,j)
        self.assertIs(j['ok'],True)
        self.assertEqual(j['mode'],'DRY_RUN')
        self.assertIs(j['source_reads_only'],True)
        self.assertIs(j['production_cutover'],False)
        self.assertEqual(len(j['invoices']),1)
        self.assertEqual(j['invoices'][0]['sif_existing_candidate'],False)
        self.assertEqual(j['invoices'][0]['requires_review'],True)

    def test_positive_legacy_duplicate_blocks(self):
        self.assertRefuses('LEGACY_COUNT_POSITIVE','AMBIGUOUS_LEGACY_NUMBER')

    def test_legacy_count_fetch_false_is_not_zero(self):
        self.assertRefuses('LEGACY_COUNT_FETCH_FALSE','UC011_SQL_COUNT_UNAVAILABLE')

    def test_legacy_count_execute_false_is_not_zero(self):
        self.assertRefuses('LEGACY_COUNT_EXECUTE_FALSE','UC011_SQL_COUNT_UNAVAILABLE')

    def test_legacy_count_nonnumeric_is_not_zero(self):
        self.assertRefuses('LEGACY_COUNT_INVALID','UC011_SQL_COUNT_UNAVAILABLE')

    def test_sif_count_fetch_false_is_not_zero(self):
        self.assertRefuses('SIF_COUNT_FETCH_FALSE','UC011_SQL_COUNT_UNAVAILABLE')

    def test_sif_count_execute_false_is_not_zero(self):
        self.assertRefuses('SIF_COUNT_EXECUTE_FALSE','UC011_SQL_COUNT_UNAVAILABLE')

    def test_sif_count_nonnumeric_is_not_zero(self):
        self.assertRefuses('SIF_COUNT_INVALID','UC011_SQL_COUNT_UNAVAILABLE')

    def test_sif_count_positive_remains_review_candidate(self):
        ret,j,_=self.trial('SIF_COUNT_POSITIVE')
        self.assertEqual(ret,0,j)
        self.assertIs(j['invoices'][0]['sif_existing_candidate'],True)
        self.assertIs(j['invoices'][0]['requires_review'],True)

    def test_source_invoice_execute_false_rejected(self):
        self.assertRefuses('SOURCE_INVOICE_EXECUTE_FALSE','UC011_SOURCE_READ_UNAVAILABLE')

    def test_source_relation_execute_false_rejected(self):
        self.assertRefuses('SOURCE_RELATIONS_EXECUTE_FALSE','UC011_SOURCE_RELATIONS_UNAVAILABLE')

    def test_sif_origin_execute_false_rejected(self):
        self.assertRefuses('ORIGIN_EXECUTE_FALSE','UC011_ORIGIN_READ_UNAVAILABLE')

    def test_synthetic_postflight_returns_no_aeat_records(self):
        ret,j,_=self.trial('NONE',execute=True)
        self.assertEqual(ret,0,j)
        self.assertEqual(j['mode'],'EXECUTED_CONTROLLED_DEV_TRIAL')
        self.assertEqual(j['invoices'][0]['postflight'],'PASS_NO_AEAT_RECORDS')
        self.assertIs(j['production_cutover'],False)

    def test_postflight_invoice_status_execute_failure_rejected(self):
        self.assertRefuses('POSTFLIGHT_STATUS_EXECUTE_FALSE',
                           'UC011_POSTFLIGHT_STATUS_UNAVAILABLE',execute=True)

    def test_postflight_registres_count_fetch_false_rejected(self):
        self.assertRefuses('POSTFLIGHT_REGISTRES_COUNT_FETCH_FALSE',
                           'UC011_SQL_COUNT_UNAVAILABLE',execute=True)

    def test_postflight_registres_count_execute_false_rejected(self):
        self.assertRefuses('POSTFLIGHT_REGISTRES_COUNT_EXECUTE_FALSE',
                           'UC011_SQL_COUNT_UNAVAILABLE',execute=True)

    def test_postflight_queue_count_fetch_false_rejected(self):
        self.assertRefuses('POSTFLIGHT_QUEUE_COUNT_FETCH_FALSE',
                           'UC011_SQL_COUNT_UNAVAILABLE',execute=True)

    def test_postflight_registres_count_positive_blocks(self):
        self.assertRefuses('POSTFLIGHT_REGISTRES_COUNT_POSITIVE',
                           'POSTFLIGHT_UNEXPECTED_FISCAL_ACTIVITY',execute=True)

    def test_postflight_queue_count_positive_blocks(self):
        self.assertRefuses('POSTFLIGHT_QUEUE_COUNT_POSITIVE',
                           'POSTFLIGHT_UNEXPECTED_FISCAL_ACTIVITY',execute=True)


if __name__=='__main__':
    unittest.main()
