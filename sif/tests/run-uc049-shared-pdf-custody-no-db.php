<?php

declare(strict_types=1);

/**
 * Pure custody regression for the canonical PACK/REGAL invoice attachment read.
 * Exercises the real NotificationMailComposer and PrivateDocumentStore classes.
 * Fake PDO, private temporary files only; no MySQL, outbox, SMTP or web access.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\NotificationMailComposer;

final class Uc049AttachmentDb extends PDO
{
    public mixed $row = null;
    public bool $executeOk = true;
    public bool $prepareOk = true;
    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->prepareOk) return false;
        if (!str_contains($query, 'SELECT STORAGE_REF, PATH_FITXER, HASH_FITXER')
            || !str_contains($query, "TIPUS = 'PDF' AND ESTAT = 'READY'")) {
            throw new RuntimeException('Unexpected fiscal attachment SQL');
        }
        return new Uc049AttachmentStmt($this);
    }
}

final class Uc049AttachmentStmt extends PDOStatement
{
    public function __construct(private Uc049AttachmentDb $db) {}
    public function execute(?array $params = null): bool
    {
        if (count($params ?? []) !== 1 || !is_string($params[0])) {
            throw new RuntimeException('Unsafe PDF invoice selector');
        }
        return $this->db->executeOk;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Unexpected PDF fetch mode');
        return $this->db->row;
    }

    public function errorCode(): ?string
    {
        // The real composer verifies the SELECT SQLSTATE after fetching.
        // This synthetic successful statement has no initialized PDO driver.
        return '00000';
    }
}

$root = sys_get_temp_dir() . '/uc049-pdf-read-' . getmypid() . '-' . bin2hex(random_bytes(5));
if (!mkdir($root, 0700)) throw new RuntimeException('Temporary private custody unavailable');
$uuid = '11111111-2222-4333-8444-555555555555';
$bytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";
$file = $root . '/invoice.pdf';
file_put_contents($file, $bytes);
$db = new Uc049AttachmentDb();
$db->row = ['STORAGE_REF' => 'invoice.pdf', 'PATH_FITXER' => null, 'HASH_FITXER' => hash('sha256', $bytes)];
$composer = new NotificationMailComposer();
$method = new ReflectionMethod($composer, 'readyInvoicePdf');

$pass = 0;
$fail = 0;
$assert = static function (bool $result, string $name) use (&$pass, &$fail): void {
    if ($result) { ++$pass; echo "PASS $name\n"; }
    else { ++$fail; fwrite(STDERR, "FAIL $name\n"); }
};
$read = static fn() => $method->invoke($composer, $db, $uuid, $root);
$reject = static function (callable $callback, string $name) use ($assert): void {
    try { $callback(); $assert(false, $name); }
    catch (Throwable $error) { $assert(true, $name); }
};
try {
    $a = $read();
    $assert(($a['bytes'] ?? null) === $bytes, 'verified custody bytes');
    $assert(($a['name'] ?? null) === 'factura-' . $uuid . '.pdf', 'derived safe filename');
    $db->row['STORAGE_REF'] = '';
    $db->row['PATH_FITXER'] = 'invoice.pdf';
    $assert(($read()['bytes'] ?? null) === $bytes, 'legacy private path fallback');

    $db->row['STORAGE_REF'] = 'invoice.pdf';
    $db->row['PATH_FITXER'] = null;
    $db->row['HASH_FITXER'] = str_repeat('0', 64);
    $reject($read, 'wrong hash denies attachment');
    $db->row['HASH_FITXER'] = 'invalid';
    $reject($read, 'invalid hash denies attachment');
    $db->row['HASH_FITXER'] = hash('sha256', $bytes);
    $db->row['STORAGE_REF'] = ['invalid'];
    $reject($read, 'malformed storage reference denies attachment');
    $db->row['STORAGE_REF'] = '../invoice.pdf';
    $reject($read, 'path escape denies attachment');
    $db->row['STORAGE_REF'] = 'missing.pdf';
    $reject($read, 'missing custody denies attachment');

    $db->row['STORAGE_REF'] = 'alias.pdf';
    if (function_exists('symlink') && @symlink($file, $root . '/alias.pdf')) {
        $reject($read, 'in-root symlink denies attachment');
        unlink($root . '/alias.pdf');
    } else {
        echo "SKIP symlink unsupported on this operating system\n";
    }

    file_put_contents($file, "not a PDF %%EOF\n");
    $db->row['STORAGE_REF'] = 'invoice.pdf';
    $db->row['HASH_FITXER'] = hash_file('sha256', $file);
    $reject($read, 'non-PDF denied even with valid checksum');
    file_put_contents($file, $bytes);
    $db->row['HASH_FITXER'] = hash('sha256', $bytes);
    $db->row = false;
    $assert($read() === null, 'not READY returns wait instead of guessed bytes');
    $db->row = ['STORAGE_REF' => 'invoice.pdf', 'PATH_FITXER' => null, 'HASH_FITXER' => hash('sha256', $bytes)];
    $reject(static fn() => $method->invoke($composer, $db, 'invalid-uuid', $root), 'invalid fiscal identity denied');
    $db->executeOk = false;
    $reject($read, 'unconfirmed document lookup denied');
} finally {
    if (is_file($file)) unlink($file);
    if (is_dir($root)) rmdir($root);
}
echo "UC049 shared PDF custody: $pass PASS / $fail FAIL (fake PDO, no SMTP)\n";
exit($fail === 0 ? 0 : 1);

