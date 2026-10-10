<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\PrivateRuntimePathPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class PrivateRuntimePathPolicyTest
{
    public function testFlatAndNestedPayLayoutsRespectPrivateBoundary(): void
    {
        $base = sys_get_temp_dir() . '/sif-layout-' . bin2hex(random_bytes(8));
        $flat = $base . '/flat';
        $nested = $base . '/nested';
        $paths = [
            $flat . '/private/certificates',
            $flat . '/public',
            $flat . '/src',
            $nested . '/sif/public',
            $nested . '/private/certificates',
        ];
        foreach ($paths as $dir) {
            if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new \RuntimeException('Could not prepare test layout');
            }
        }
        $files = [
            $flat . '/private/certificates/test.p12',
            $flat . '/public/exposed.p12',
            $flat . '/src/code.p12',
            $nested . '/private/certificates/test.p12',
            $nested . '/sif/public/exposed.p12',
        ];
        try {
            foreach ($files as $file) {
                file_put_contents($file, 'synthetic-test-only');
            }
            Assert::same(true, PrivateRuntimePathPolicy::allows(realpath($files[0]), $flat));
            Assert::same(false, PrivateRuntimePathPolicy::allows(realpath($files[1]), $flat));
            Assert::same(false, PrivateRuntimePathPolicy::allows(realpath($files[2]), $flat));
            Assert::same(true, PrivateRuntimePathPolicy::allows(realpath($files[3]), $nested . '/sif'));
            Assert::same(false, PrivateRuntimePathPolicy::allows(realpath($files[4]), $nested . '/sif'));
            mkdir($flat . '/.git', 0700);
            Assert::same(false, PrivateRuntimePathPolicy::allows(realpath($files[0]), $flat));
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($flat . '/.git');
            foreach (array_reverse($paths) as $dir) {
                @rmdir($dir);
            }
            foreach ([$nested . '/sif', $nested . '/private', $nested, $flat . '/private', $flat, $base] as $dir) {
                @rmdir($dir);
            }
        }
    }
}
