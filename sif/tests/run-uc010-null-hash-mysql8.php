<?php

declare(strict_types=1);

/**
 * Integration contract for the UC010 NULL-hash repair, TEST FIXTURE ONLY.
 * Requires an already prepared isolated MySQL8 database sif_test_uc010_*.
 * DML lives in one transaction and is rolled back; never executes DDL.
 */
if (PHP_SAPI !== 'cli' || getenv('SIF_ENV') !== 'test') {
    fwrite(STDERR, "UC010_MYSQL_FIXTURE_ENV_REQUIRED\n");
    exit(2);
}
$dsn = (string) getenv('UC010_TEST_DSN');
$matches = [];
if (preg_match('/^mysql:host=(?:127\.0\.0\.1|localhost);(?:port=[0-9]{1,5};)?dbname=(sif_test_uc010_[a-z0-9_]{1,24});charset=utf8mb4$/D', $dsn, $matches) !== 1) {
    fwrite(STDERR, "UC010_MYSQL_FIXTURE_DSN_REQUIRED\n");
    exit(2);
}
$user = (string) getenv('UC010_TEST_USER');
$password = (string) getenv('UC010_TEST_PASSWORD');
if ($user === '' || $password === '') {
    fwrite(STDERR, "UC010_MYSQL_FIXTURE_CREDENTIALS_REQUIRED\n");
    exit(2);
}

$tests = 0;
$db = null;
try {
    $db = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ((string) $db->query('SELECT DATABASE()')->fetchColumn() !== $matches[1]
        || preg_match('/^8\.(?:0|4)\./', (string) $db->query('SELECT VERSION()')->fetchColumn()) !== 1) {
        throw new RuntimeException('UC010_MYSQL_TEST_TARGET_REJECTED');
    }
    $n = (int) $db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA = DATABASE()
          AND TRIGGER_NAME IN ('trg_sif_version_validate_insert',
                              'trg_sif_declaration_validate_insert')")->fetchColumn();
    if ($n !== 2) {
        throw new RuntimeException('UC010_PATCHED_TRIGGERS_NOT_INSTALLED');
    }
    foreach (['sif_version', 'sif_declaration', 'sif_version_activation'] as $table) {
        if ((int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() !== 0) {
            throw new RuntimeException('UC010_FIXTURE_MUST_BE_EMPTY');
        }
    }
    $state = $db->query('SELECT LOCK_VERSION, ACTIVE_UUID_VERSION FROM sif_version_state WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    if (!is_array($state) || (int) $state['LOCK_VERSION'] !== 0 || $state['ACTIVE_UUID_VERSION'] !== null) {
        throw new RuntimeException('UC010_FIXTURE_SINGLETON_INVALID');
    }

    $uuid = static function (): string {
        $s = bin2hex(random_bytes(16));
        return substr($s,0,8).'-'.substr($s,8,4).'-4'.substr($s,13,3).'-a'.substr($s,17,3).'-'.substr($s,20,12);
    };
    $check = static function (bool $test, string $name) use (&$tests): void {
        if (!$test) throw new RuntimeException('UC010_TEST_FAILED:' . $name);
        ++$tests;
    };
    $reject = static function (callable $operation, string $name) use ($check): void {
        try {
            $operation();
        } catch (PDOException $exception) {
            $check((string) $exception->getCode() === '45000', $name . '_SQLSTATE_45000');
            return;
        }
        throw new RuntimeException('UC010_TEST_FAILED:accepted_' . $name);
    };
    $versionInsert = $db->prepare('INSERT INTO sif_version (
        UUID_VERSION, VERSION_CODE, GIT_REVISION, ARTIFACT_HASH, CONFIG_HASH,
        DATABASE_VERSION, STATUS, CREATED_BY, IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
        ) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $declarationInsert = $db->prepare('INSERT INTO sif_declaration (
        UUID_DECLARATION, UUID_VERSION, DECLARATION_VERSION, DOCUMENT_HASH,
        STORAGE_KEY, APPROVED_BY, APPROVED_AT, STATUS,
        IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
        ) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $newVersion = static function (?string $hash) use ($versionInsert, $uuid): string {
        $id = $uuid();
        $versionInsert->execute([
            $id, 'UC010_TEST_' . substr($id,0,8), str_repeat('a',40),
            str_repeat('b',64), str_repeat('c',64), 'mysql8-fixture', 'DRAFT',
            'uc010-fixture', 'uc010:' . $id, $hash,
        ]);
        return $id;
    };
    $newDeclaration = static function (string $versionId, ?string $hash) use ($declarationInsert, $uuid): string {
        $id = $uuid();
        $declarationInsert->execute([
            $id, $versionId, 'uc010-test-v1', str_repeat('d',64),
            'private/test-only/uc010', 'uc010-fixture', '2026-11-12 00:00:00',
            'APPROVED', 'uc010-declaration:' . $id, $hash,
        ]);
        return $id;
    };

    if ($db->beginTransaction() !== true) throw new RuntimeException('UC010_BEGIN_FAILED');
    $validVersion = $newVersion(str_repeat('e',64));
    $check($validVersion !== '', 'valid_version_accepted');
    $reject(static fn() => $newVersion(null), 'null_version_hash');
    $reject(static fn() => $newVersion('invalid'), 'malformed_version_hash');
    $validDeclaration = $newDeclaration($validVersion, str_repeat('f',64));
    $check($validDeclaration !== '', 'valid_declaration_accepted');
    $reject(static fn() => $newDeclaration($validVersion, null), 'null_declaration_hash');
    $reject(static fn() => $newDeclaration($validVersion, 'invalid'), 'malformed_declaration_hash');

    $updateIdentity = $db->prepare("UPDATE sif_version SET VERSION_CODE='FORBIDDEN' WHERE UUID_VERSION=?");
    $reject(static fn() => $updateIdentity->execute([$validVersion]), 'version_identity_immutability');
    $updateStatus = $db->prepare("UPDATE sif_version SET STATUS='SUPERSEDED' WHERE UUID_VERSION=?");
    $reject(static fn() => $updateStatus->execute([$validVersion]), 'invalid_version_transition');
    $deleteDeclaration = $db->prepare('DELETE FROM sif_declaration WHERE UUID_DECLARATION=?');
    $reject(static fn() => $deleteDeclaration->execute([$validDeclaration]), 'declaration_append_only');
    $deleteVersion = $db->prepare('DELETE FROM sif_version WHERE UUID_VERSION=?');
    $reject(static fn() => $deleteVersion->execute([$validVersion]), 'version_append_only');

    if ($db->rollBack() !== true) throw new RuntimeException('UC010_ROLLBACK_FAILED');
    foreach (['sif_version', 'sif_declaration', 'sif_version_activation'] as $table) {
        $check((int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() === 0,
            'rollback_' . $table);
    }
    echo "UC010 MySQL8 fixture: $tests PASS, 0 FAIL; ROLLBACK VERIFIED\n";
} catch (Throwable $exception) {
    try { if ($db instanceof PDO && $db->inTransaction()) $db->rollBack(); }
    catch (Throwable) { /* preserve the test exception */ }
    fwrite(STDERR, 'UC010_MYSQL_TEST_NO_GO: ' . $exception->getMessage() . "\n");
    exit(1);
}
