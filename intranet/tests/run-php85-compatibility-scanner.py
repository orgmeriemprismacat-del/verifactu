#!/usr/bin/env python3
"""Offline regression for the focused intranet PHP 8.5 scanner; fixtures are never executed."""
import pathlib
import subprocess
import sys
import tempfile

SCANNER = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else pathlib.Path(__file__).resolve().parents[1] / 'tools' / 'check-php85-compatibility.php'
PHP = sys.argv[2] if len(sys.argv) > 2 else 'php'
if len(sys.argv) > 3:
    raise SystemExit('Usage: run-php85-compatibility-scanner.py [scanner] [php]')
OLD = '''<?php
$a[null];
$a['x'][NULL];
$obj->a[null];
C::$a[null];
C::A[null];
array_key_exists(null, $a);
\\DateTimeInterface::RFC7231;
DateTimeImmutable::RFC7231;
PDO::PGSQL_TRANSACTION_IDLE;
PDO::SQLITE_DETERMINISTIC;
(integer) 1;
finfo_buffer($f, $data);
fgetcsv($stream);
fputcsv($stream, $row);
str_getcsv($row);
class Example { function __sleep() {} function __wakeup() {} function __debugInfo() {} }
$x = `echo hello`;
'''
CLEAN = '''<?php
$a = [null];
$a = ['' => null];
$a[''];
$a[] = null;
if (true) [null];
match ($a) { null => 1, default => 0 };
array_key_exists('', $a);
array_key_exists($key, $a);
DateTimeInterface::RFC3339;
PDO::ATTR_ERRMODE;
(int) 1;
// $a[null];
$x = '$a[null]';
'''
EXPECTED = ['null array offset'] * 5 + ['array_key_exists(null, ...)'] + ['deprecated DateTime RFC7231 constant'] * 2 + ['PDO driver constant'] * 2 + ['non-canonical cast', 'review finfo_buffer() context argument'] + ['review explicit CSV escape argument (PHP 8.4+)'] * 3 + ['review magic method __sleep', 'review magic method __wakeup', 'review magic method __debugInfo'] + ['review backtick shell operator'] * 2

with tempfile.TemporaryDirectory() as tmp:
    source = pathlib.Path(tmp) / 'fixture.php'
    for fixture, expected, code in [(OLD, EXPECTED, 1), (CLEAN, [], 0)]:
        source.write_text(fixture, encoding='utf-8')
        result = subprocess.run([PHP, '-d', 'error_reporting=32767', '-d', 'display_errors=stderr', '-d', 'log_errors=0', str(SCANNER), tmp], capture_output=True, text=True, check=False, timeout=30)
        findings = [line.split(': ', 1)[1] for line in result.stdout.splitlines() if line.startswith('fixture.php:')]
        if result.returncode != code or findings != expected or result.stderr:
            raise SystemExit(f'FAIL: exit={result.returncode} findings={findings!r}\n{result.stdout}\n{result.stderr}')
        print(f'PASS: exit={code}, findings={len(findings)}')
