<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\ReleaseManifestBuilder;
use Prisma\Sif\Service\ReleaseManifestVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class ReleaseManifestBuilderTest
{
    public function testBuilderCreatesManifestThatVerifierAccepts(): void
    {
        $release = $this->tempDir();
        $evidence = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release);
            file_put_contents($release . '/src/a.php', '<?php echo 1;');
            file_put_contents($release . '/config/settings.php', '<?php return ["mode" => "test"];');

            $destination = $evidence . '/release-manifest.json';
            $result = (new ReleaseManifestBuilder())->build($release, $destination, str_repeat('a', 40));

            Assert::same(true, $result['ok']);
            Assert::same(2, $result['file_count']);
            Assert::same(str_repeat('a', 40), $result['git_revision']);
            Assert::same(64, strlen((string) $result['artifact_hash']));

            $verified = (new ReleaseManifestVerifier())->verify($release, $destination);
            Assert::same(true, $verified['ok']);
            Assert::same(str_repeat('a', 40), $verified['git_revision']);
            Assert::same($result['artifact_hash'], $verified['artifact_hash']);
            Assert::same(2, $verified['verified_count']);
        } finally {
            $this->removeTree($release);
            $this->removeTree($evidence);
        }
    }

    public function testBuilderAndVerifierCoverRuntimeResources(): void
    {
        $release = $this->tempDir();
        $evidence = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release);
            mkdir($release . '/resources/aeat', 0700, true);
            file_put_contents($release . '/src/runtime.php', '<?php echo 1;');
            file_put_contents($release . '/resources/aeat/SuministroLR.xsd', '<schema/>');

            $destination = $evidence . '/release-manifest.json';
            $result = (new ReleaseManifestBuilder())->build(
                $release,
                $destination,
                str_repeat('a', 40)
            );

            Assert::same(2, $result['file_count']);
            $initial = (new ReleaseManifestVerifier())->verify($release, $destination);
            Assert::same(true, $initial['ok']);

            file_put_contents($release . '/resources/aeat/SuministroLR.xsd', '<schema changed="1"/>');

            $changed = (new ReleaseManifestVerifier())->verify($release, $destination);
            Assert::same(false, $changed['ok']);
            Assert::same(
                'HASH_MISMATCH',
                $changed['mismatches']['resources/aeat/SuministroLR.xsd'] ?? null
            );
        } finally {
            $this->removeTree($release);
            $this->removeTree($evidence);
        }
    }

    public function testBuilderAndVerifierCoverDatabaseSeeds(): void
    {
        $release = $this->tempDir();
        $evidence = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release);
            file_put_contents($release . '/src/runtime.php', '<?php echo 1;');
            file_put_contents(
                $release . '/database/seeds/seed.sql',
                "INSERT INTO fiscal_sequence (SERIE, NEXT_VALUE) VALUES ('A', 1);"
            );

            $destination = $evidence . '/release-manifest.json';
            (new ReleaseManifestBuilder())->build(
                $release,
                $destination,
                str_repeat('a', 40)
            );

            $initial = (new ReleaseManifestVerifier())->verify($release, $destination);
            Assert::same(true, $initial['ok']);

            file_put_contents(
                $release . '/database/seeds/seed.sql',
                "INSERT INTO fiscal_sequence (SERIE, NEXT_VALUE) VALUES ('A', 2);"
            );

            $changed = (new ReleaseManifestVerifier())->verify($release, $destination);
            Assert::same(false, $changed['ok']);
            Assert::same(
                'HASH_MISMATCH',
                $changed['mismatches']['database/seeds/seed.sql'] ?? null
            );
        } finally {
            $this->removeTree($release);
            $this->removeTree($evidence);
        }
    }

    public function testBuilderRequiresValidRuntimeGitRevision(): void
    {
        $release = $this->tempDir();
        $evidence = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release);
            file_put_contents($release . '/src/a.php', '<?php echo 1;');

            $exception = Assert::throws(
                \RuntimeException::class,
                fn () => (new ReleaseManifestBuilder())->build(
                    $release,
                    $evidence . '/release-manifest.json',
                    'not-a-sha'
                )
            );
            Assert::stringContainsString('Git revision', $exception->getMessage());
        } finally {
            $this->removeTree($release);
            $this->removeTree($evidence);
        }
    }

    public function testBuilderFailsClosedWhenGovernedTreeContainsSymlink(): void
    {
        $release = $this->tempDir();
        $evidence = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release, ['src']);
            file_put_contents($release . '/public/real.php', '<?php echo 1;');

            if (!symlink($release . '/public', $release . '/src')) {
                Assert::fail('Could not create governed-root symlink fixture for UC-010 builder test');
            }

            $exception = Assert::throws(
                \RuntimeException::class,
                fn () => (new ReleaseManifestBuilder())->build(
                    $release,
                    $evidence . '/release-manifest.json',
                    str_repeat('a', 40)
                )
            );
            Assert::stringContainsString('symlink', strtolower($exception->getMessage()));
        } finally {
            $this->removeTree($release);
            $this->removeTree($evidence);
        }
    }

    public function testBuilderRejectsManifestInsideReleaseTree(): void
    {
        $release = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release);
            mkdir($release . '/private', 0700, true);
            file_put_contents($release . '/src/a.php', '<?php echo 1;');

            $exception = Assert::throws(
                \RuntimeException::class,
                fn () => (new ReleaseManifestBuilder())->build(
                    $release,
                    $release . '/private/release-manifest.json',
                    str_repeat('a', 40)
                )
            );
            Assert::stringContainsString('outside the SIF release tree', $exception->getMessage());
        } finally {
            $this->removeTree($release);
        }
    }

    private function prepareRequiredRoots(string $release, array $skip = []): void
    {
        foreach (ReleaseManifestVerifier::governedRoots() as $root) {
            if (in_array($root, $skip, true)) {
                continue;
            }
            $path = $release . '/' . $root;
            if (!is_dir($path)) {
                mkdir($path, 0700, true);
            }
        }
    }

    public function testBuilderRejectsMissingGovernedRoot(): void
    {
        $release = $this->tempDir();
        $evidence = $this->tempDir();

        try {
            $this->prepareRequiredRoots($release, ['resources']);
            file_put_contents($release . '/src/a.php', '<?php echo 1;');

            $exception = Assert::throws(
                \RuntimeException::class,
                fn () => (new ReleaseManifestBuilder())->build(
                    $release,
                    $evidence . '/release-manifest.json',
                    str_repeat('a', 40)
                )
            );
            Assert::stringContainsString('resources', $exception->getMessage());
        } finally {
            $this->removeTree($release);
            $this->removeTree($evidence);
        }
    }

    private function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/sif-uc010-builder-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700, true);
        return $dir;
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isLink()) {
                unlink($item->getPathname());
                continue;
            }
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }
}
