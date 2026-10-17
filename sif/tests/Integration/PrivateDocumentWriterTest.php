<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Tests\Support\Assert;

final class PrivateDocumentWriterTest
{
    public function testWritesVerifiesAndReusesImmutablePrivateBytes(): void
    {
        $root = $this->temporaryDirectory();

        try {
            $writer = new PrivateDocumentWriter($root, 1024 * 1024);
            $contents = '%PDF-1.4 immutable-test';
            $key = 'factures/test/pdf/document.pdf';

            $first = $writer->writeVerified($key, $contents);
            $second = $writer->writeVerified($key, $contents);

            Assert::same(false, $first['reused']);
            Assert::same(true, $second['reused']);
            Assert::same(hash('sha256', $contents), $first['hash']);
            Assert::same($first['hash'], $second['hash']);
            Assert::same(strlen($contents), $first['size']);

            $stored = file_get_contents($root . '/factures/test/pdf/document.pdf');
            Assert::same($contents, $stored);

            Assert::throws(SifException::class, function () use ($writer, $key): void {
                $writer->writeVerified($key, '%PDF-1.4 different');
            }, 409);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testReadsOnlyAlreadyPublishedVerifiedOriginalBytes(): void
    {
        $root = $this->temporaryDirectory();
        try {
            $writer = new PrivateDocumentWriter($root);
            $key = 'factures/immutable/pdf/original.pdf';
            Assert::same(null, $writer->readVerifiedIfExists($key));

            $contents = '%PDF-1.4 original\\n%%EOF';
            $writer->writeVerified($key, $contents);
            $original = $writer->readVerifiedIfExists($key);
            Assert::same(true, is_array($original));
            Assert::same(true, $original['reused']);
            Assert::same($contents, $original['contents']);
            Assert::same(hash('sha256', $contents), $original['hash']);
            Assert::same(strlen($contents), $original['size']);
            Assert::same($key, $original['storage_key']);

            // The recovery API never repairs an unreadable/invalid existing
            // target by replacing it with newly rendered bytes.
            Assert::throws(SifException::class, function () use ($writer, $key): void {
                $writer->writeVerified($key, '%PDF-1.4 different');
            }, 409);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRejectsSymlinkedAncestorWithinPrivateRoot(): void
    {
        // Windows without developer-mode symlink privileges cannot create
        // this fixture; the Linux/macOS real-symlink check remains required.
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $root = $this->temporaryDirectory();
        try {
            $realDir = $root . '/factures/actual/pdf';
            if (!mkdir($realDir, 0700, true) && !is_dir($realDir)) {
                throw new \RuntimeException('Could not create real custody directory');
            }
            $aliasDir = $root . '/factures/alias';
            if (!symlink($root . '/factures/actual', $aliasDir)) {
                throw new \RuntimeException('Could not create symlink fixture');
            }
            $writer = new PrivateDocumentWriter($root);
            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->writeVerified('factures/alias/pdf/a.pdf', '%PDF-1.4 fixture');
            }, 403);
            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->readVerifiedIfExists('factures/alias/pdf/a.pdf');
            }, 403);
            // Regression UC-078: a rejected key must not create a directory
            // through an ancestor symlink before throwing 403.
            $unexpectedDirectory = $root . '/factures/actual/new-after-alias';
            Assert::same(false, is_dir($unexpectedDirectory));
            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->writeVerified(
                    'factures/alias/new-after-alias/document.pdf',
                    '%PDF-1.4 must-not-write'
                );
            }, 403);
            Assert::same(false, is_dir($unexpectedDirectory));
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRejectsExternalAncestorBeforeCreatingDirectoriesOutsideCustody(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $root = $this->temporaryDirectory();
        $outside = $this->temporaryDirectory();
        try {
            $sentinel = $outside . '/sentinel.txt';
            file_put_contents($sentinel, 'external-original');
            if (!symlink($outside, $root . '/alias')) {
                throw new \RuntimeException('Could not create external symlink fixture');
            }
            $writer = new PrivateDocumentWriter($root);
            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->writeVerified('alias/new/deep/document.pdf', '%PDF-1.4 denied');
            }, 403);
            Assert::same(false, file_exists($outside . '/new'));
            Assert::same('external-original', file_get_contents($sentinel));
            Assert::same(['sentinel.txt'], array_values(array_diff(scandir($outside), ['.', '..'])));
            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->readVerifiedIfExists('alias/sentinel.txt');
            }, 403);
        } finally {
            // Unlink aliases first; never traverse the external fixture.
            $this->removeDirectory($root);
            $this->removeDirectory($outside);
        }
    }

    public function testRejectsDanglingAncestorWithoutRepairingItsTarget(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }
        $root = $this->temporaryDirectory();
        try {
            $missing = $root . '/missing';
            if (!symlink($missing, $root . '/alias')) {
                throw new \RuntimeException('Could not create dangling symlink fixture');
            }
            $writer = new PrivateDocumentWriter($root);
            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->writeVerified('alias/new/document.pdf', '%PDF-1.4 denied');
            }, 403);
            Assert::same(false, file_exists($missing));
            Assert::same(true, is_link($root . '/alias'));
            Assert::same($missing, readlink($root . '/alias'));
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testRejectsTraversalStorageKey(): void
    {
        $root = $this->temporaryDirectory();

        try {
            $writer = new PrivateDocumentWriter($root);

            Assert::throws(SifException::class, function () use ($writer): void {
                $writer->writeVerified('../outside.pdf', '%PDF-1.4 test');
            }, 422);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function testCollisionReuseRejectsMatchingSymlinkAlias(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return;
        }

        $root = $this->temporaryDirectory();
        try {
            $contents = "%PDF-1.4\nimmutable bytes\n%%EOF\n";
            $original = $root . '/original.pdf';
            $alias = $root . '/alias.pdf';
            file_put_contents($original, $contents);
            if (!@symlink($original, $alias)) {
                throw new \\RuntimeException('Could not create symlink collision fixture');
            }

            $writer = new PrivateDocumentWriter($root);
            // Exercise the post-publication collision helper directly: the
            // public entrypoint's earlier link check must not be its only
            // symlink protection. The old helper accepted matching alias
            // bytes and returned reused=true; recovery correctly refused.
            $method = new \\ReflectionMethod(PrivateDocumentWriter::class, 'existingResult');
            Assert::throws(SifException::class, static function () use (
                $method, $writer, $alias, $contents
            ): void {
                $params = ['alias.pdf', hash('sha256', $contents), strlen($contents)];
                // Support a negative-control run against the original 4-arg
                // helper as well as this 3-arg refactor.
                if ($method->getNumberOfParameters() === 4) {
                    array_splice($params, 1, 0, [$alias]);
                }
                $method->invokeArgs($writer, $params);
            }, 403);
            Assert::same($contents, file_get_contents($original));
        } finally {
            $this->removeDirectory($root);
        }
    }

    private function temporaryDirectory(): string
    {
        $root = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'sif-document-writer-'
            . bin2hex(random_bytes(8));

        if (!mkdir($root, 0700, true) && !is_dir($root)) {
            throw new \RuntimeException('Could not create test document directory');
        }

        return $root;
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $candidate = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($candidate) && !is_link($candidate)) {
                $this->removeDirectory($candidate);
            } else {
                @unlink($candidate);
            }
        }

        @rmdir($path);
    }
}

