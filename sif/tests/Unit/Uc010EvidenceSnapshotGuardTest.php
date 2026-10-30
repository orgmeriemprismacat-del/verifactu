<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc010EvidenceSnapshotGuard;
use Prisma\Sif\Tests\Support\Assert;

final class Uc010EvidenceSnapshotGuardTest
{
    private function runtime(): array
    {
        return [
            'complete' => true,
            'schema_verified' => true,
            'git_revision' => str_repeat('a', 40),
            'artifact_hash' => str_repeat('b', 64),
            'config_hash' => str_repeat('c', 64),
            'database_version' => '2026_10_08_000012_harden_uc010.sql',
            'environment' => 'test',
            'schema_checks' => ['migration:base.sql' => true, 'uc010_trigger' => true],
            'manifest' => [
                'ok' => true, 'git_revision' => str_repeat('a', 40),
                'artifact_hash' => str_repeat('b', 64),
                'file_count' => 2, 'verified_count' => 2, 'mismatches' => [],
            ],
        ];
    }

    public function testUnchangedRuntimeIsAccepted(): void
    {
        $before = $this->runtime();
        (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $before);
    }

    public function testSchemaCheckVectorCannotDriftWhileRuntimeSummaryStaysTrue(): void
    {
        $before = $this->runtime();
        $after = $before;
        $after['schema_checks']['uc010_trigger'] = false;
        Assert::throws(SifException::class, fn () =>
            (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $after), 409);
    }

    public function testManifestVerificationCountCannotDriftWithSameArtifactHash(): void
    {
        $before = $this->runtime();
        $after = $before;
        $after['manifest']['verified_count'] = 1;
        Assert::throws(SifException::class, fn () =>
            (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $after), 409);
    }

    public function testMissingManifestOrSchemaCheckVectorCannotBeTreatedAsProof(): void
    {
        foreach (['manifest', 'schema_checks'] as $field) {
            $before = $this->runtime();
            $after = $before;
            unset($after[$field]);
            Assert::throws(SifException::class, fn () =>
                (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $after), 409);
        }
    }

    public function testChangedMaterialRuntimeEvidenceIsRejected(): void
    {
        foreach ([
            'git_revision', 'artifact_hash', 'config_hash', 'database_version', 'environment',
        ] as $field) {
            $before = $this->runtime();
            $now = $before;
            $now[$field] = $now[$field] . '-changed';
            Assert::throws(SifException::class, static function () use ($before, $now): void {
                (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $now);
            }, 409);
        }
    }

    public function testIncompleteOrUnverifiedRuntimeIsRejected(): void
    {
        foreach (['complete', 'schema_verified'] as $field) {
            foreach ([false, null] as $value) {
                $before = $this->runtime();
                $now = $before;
                $now[$field] = $value;
                Assert::throws(SifException::class, static fn () =>
                    (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $now), 409);
                $before[$field] = $value;
                Assert::throws(SifException::class, fn () =>
                    (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $this->runtime()), 409);
            }
        }
    }

    public function testMissingOrInvalidRuntimeFieldsAreRejected(): void
    {
        foreach (['git_revision', 'artifact_hash', 'config_hash', 'database_version', 'environment'] as $field) {
            foreach ([null, '', []] as $value) {
                $before = $this->runtime();
                $now = $before;
                $now[$field] = $value;
                Assert::throws(SifException::class, static fn () =>
                    (new Uc010EvidenceSnapshotGuard())->assertRuntimeUnchanged($before, $now), 409);
            }
        }
    }

    private function snapshot(string $path): array
    {
        clearstatcache(true, $path);
        return ['path' => realpath($path), 'hash' => hash_file('sha256', $path), 'bytes' => filesize($path)];
    }

    public function testUnchangedDocumentSnapshotIsAccepted(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'uc010-doc-');
        try {
            file_put_contents($file, 'ORIGINAL');
            $before = $this->snapshot($file);
            (new Uc010EvidenceSnapshotGuard())->assertDeclarationUnchanged($before, $this->snapshot($file));
        } finally {
            unlink($file);
        }
    }

    public function testSameLengthDocumentMutationFailsByHash(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'uc010-doc-');
        try {
            file_put_contents($file, 'ORIGINAL');
            $before = $this->snapshot($file);
            file_put_contents($file, 'REPLACED');
            $after = $this->snapshot($file);
            Assert::same($before['bytes'], $after['bytes']);
            Assert::throws(SifException::class, static fn () =>
                (new Uc010EvidenceSnapshotGuard())->assertDeclarationUnchanged($before, $after), 409);
        } finally {
            unlink($file);
        }
    }

    public function testDifferentPathWithIdenticalContentIsRejected(): void
    {
        $a = tempnam(sys_get_temp_dir(), 'uc010-doc-a');
        $b = tempnam(sys_get_temp_dir(), 'uc010-doc-b');
        try {
            file_put_contents($a, 'SAME');
            file_put_contents($b, 'SAME');
            Assert::throws(SifException::class, fn () =>
                (new Uc010EvidenceSnapshotGuard())->assertDeclarationUnchanged($this->snapshot($a), $this->snapshot($b)), 409);
        } finally {
            unlink($a);
            unlink($b);
        }
    }

    public function testMissingOrCorruptDocumentSnapshotIsRejected(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'uc010-doc-');
        try {
            file_put_contents($file, 'DOC');
            $snapshot = $this->snapshot($file);
            foreach ([
                ['hash' => false], ['hash' => ''], ['bytes' => false], ['bytes' => -1],
                ['path' => null], ['path' => ''],
            ] as $mutation) {
                Assert::throws(SifException::class, static fn () =>
                    (new Uc010EvidenceSnapshotGuard())->assertDeclarationUnchanged($snapshot, array_replace($snapshot, $mutation)), 409);
            }
        } finally {
            unlink($file);
        }
    }

    public function testBackupSnapshotMustRemainAcceptableAndExactlyEqual(): void
    {
        $guard = new Uc010EvidenceSnapshotGuard();
        $original = [
            'UUID_EVIDENCE' => '11111111-1111-4111-8111-111111111111',
            'ENVIRONMENT' => 'test',
            'STATUS' => 'VERIFIED',
            'BACKUP_HASH' => str_repeat('a', 64),
            'BACKUP_REFERENCE_HASH' => str_repeat('b', 64),
            'SCOPE_HASH' => str_repeat('c', 64),
        ];
        $guard->assertBackupUnchanged($original, $original, true);
        $changed = $original;
        $changed['STATUS'] = 'FAILED';
        Assert::throws(SifException::class, static fn () =>
            $guard->assertBackupUnchanged($original, $changed, true), 409);
        $changed = $original;
        $changed['SCOPE_HASH'] = str_repeat('d', 64);
        Assert::throws(SifException::class, static fn () =>
            $guard->assertBackupUnchanged($original, $changed, true), 409);
    }

    public function testBackupSnapshotFailsClosedWhenMissingOrUnacceptable(): void
    {
        $guard = new Uc010EvidenceSnapshotGuard();
        $valid = ['UUID_EVIDENCE' => '11111111-1111-4111-8111-111111111111'];
        Assert::throws(SifException::class, static fn () =>
            $guard->assertBackupUnchanged($valid, $valid, false), 409);
        Assert::throws(SifException::class, static fn () =>
            $guard->assertBackupUnchanged($valid, null, true), 409);
        Assert::throws(SifException::class, static fn () =>
            $guard->assertBackupUnchanged(null, $valid, true), 409);
        Assert::throws(SifException::class, static fn () =>
            $guard->assertBackupUnchanged([], [], true), 409);
    }

    public function testApprovedDocumentHashAgreesWithCurrentPrivateBytes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'uc010-approved-');
        try {
            file_put_contents($file, 'APPROVED-DOCUMENT');
            $snapshot = $this->snapshot($file);
            (new Uc010EvidenceSnapshotGuard())->assertApprovedDeclarationHash($snapshot['hash'], $snapshot);
            (new Uc010EvidenceSnapshotGuard())->assertApprovedDeclarationHash(strtoupper($snapshot['hash']), $snapshot);
        } finally {
            unlink($file);
        }
    }

    public function testActivationBlocksChangedOrMissingApprovedDocumentHash(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'uc010-approved-');
        try {
            file_put_contents($file, 'ORIGINAL');
            $approved = $this->snapshot($file)['hash'];
            file_put_contents($file, 'MODIFIED');
            $current = $this->snapshot($file);
            foreach ([$approved, '', 'not-a-hash', str_repeat('0', 64)] as $invalidHash) {
                Assert::throws(SifException::class, static fn () =>
                    (new Uc010EvidenceSnapshotGuard())->assertApprovedDeclarationHash($invalidHash, $current), 409);
            }
            Assert::throws(SifException::class, static fn () =>
                (new Uc010EvidenceSnapshotGuard())->assertApprovedDeclarationHash($approved, ['hash' => false]), 409);
        } finally {
            unlink($file);
        }
    }
}
