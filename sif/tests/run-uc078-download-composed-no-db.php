<?php

declare(strict_types=1);

// UC-078: exercise the real strict ID and private custody classes together.
// Synthetic bytes only: no PDO, HTTP, Redsys, SMTP, AEAT, PDF rendering or deploy.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\DocumentDownloadId;
use Prisma\Sif\Service\PrivateDocumentStore;

$results = [];
function probe(string $label, callable $action): void
{
    global $results;
    try {
        $ok = $action() === true;
        $results[] = ['case' => $label, 'passed' => $ok];
        echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    } catch (\Throwable $error) {
        $results[] = ['case' => $label, 'passed' => false];
        echo 'FAIL ' . $label . ' (' . get_class($error) . '): ' . $error->getMessage() . "\n";
    }
}

function rejectedAs(int $status, callable $action): bool
{
    try {
        $action();
    } catch (SifException $error) {
        return $error->getCode() === $status;
    }
    return false;
}

probe('valid numeric document id', static fn (): bool => DocumentDownloadId::fromJson(7) === 7);
probe('valid canonical string id', static fn (): bool => DocumentDownloadId::fromJson('42') === 42);
probe('maximum supported document id', static fn (): bool => DocumentDownloadId::fromJson('2147483647') === 2147483647);
foreach ([
    'zero int' => 0,
    'negative int' => -1,
    'leading zero' => '007',
    'zero string' => '0',
    'out of range' => '2147483648',
    'scientific notation' => '1e2',
    'float' => 2.0,
    'boolean' => true,
    'null' => null,
    'array' => ['7'],
] as $label => $invalid) {
    probe('invalid id: ' . $label, static fn (): bool =>
        rejectedAs(422, static fn () => DocumentDownloadId::fromJson($invalid))
    );
}

$fixtureRoot = sys_get_temp_dir() . '/uc078-download-' . bin2hex(random_bytes(7));
if (!mkdir($fixtureRoot, 0700) || !mkdir($fixtureRoot . '/private', 0700)) {
    throw new RuntimeException('Could not create isolated synthetic custody');
}
$private = $fixtureRoot . '/private';
$bytes = "%PDF-1.4\nSynthetic custody fixture, not a fiscal document\n%%EOF\n";
$hash = hash('sha256', $bytes);
file_put_contents($private . '/source.pdf', $bytes);
file_put_contents($private . '/empty.pdf', '');
file_put_contents($private . '/large.pdf', str_repeat('x', 2048));
file_put_contents($fixtureRoot . '/outside.pdf', $bytes);
mkdir($private . '/nested', 0700);
file_put_contents($private . '/nested/nested.pdf', $bytes);
$symlinks = [
    [$private . '/source.pdf', $private . '/alias.pdf'],
    [$private . '/nested', $private . '/aliasdir'],
    [$private . '/source.pdf', $fixtureRoot . '/alias-out.pdf'],
];
foreach ($symlinks as [$target, $alias]) {
    if (!symlink($target, $alias)) {
        throw new RuntimeException('Symlink fixtures unavailable; do not silently skip security cases');
    }
}

try {
    $store = new PrivateDocumentStore($private, 1024);
    probe('exact bytes relative path', static fn (): bool =>
        $store->readVerified('source.pdf', $hash) === $bytes
    );
    probe('exact bytes absolute private path', static fn (): bool =>
        $store->readVerified($private . '/source.pdf', $hash) === $bytes
    );
    probe('hash mismatch fails 409', static fn (): bool =>
        rejectedAs(409, static fn () => $store->readVerified('source.pdf', str_repeat('0', 64)))
    );
    probe('invalid hash metadata fails 503', static fn (): bool =>
        rejectedAs(503, static fn () => $store->readVerified('source.pdf', 'broken'))
    );
    probe('empty storage path fails 503', static fn (): bool =>
        rejectedAs(503, static fn () => $store->readVerified('', $hash))
    );
    probe('missing private file fails 503', static fn (): bool =>
        rejectedAs(503, static fn () => $store->readVerified('absent.pdf', $hash))
    );
    probe('empty file fails 503', static fn (): bool =>
        rejectedAs(503, static fn () => $store->readVerified('empty.pdf', hash('sha256', '')))
    );
    probe('oversized file fails 503', static fn (): bool =>
        rejectedAs(503, static fn () => $store->readVerified('large.pdf', hash('sha256', str_repeat('x', 2048))))
    );
    probe('file symlink inside root fails 403', static fn (): bool =>
        rejectedAs(403, static fn () => $store->readVerified('alias.pdf', $hash))
    );
    probe('directory symlink inside root fails 403', static fn (): bool =>
        rejectedAs(403, static fn () => $store->readVerified('aliasdir/nested.pdf', $hash))
    );
    probe('absolute symlink pointing into root fails 403', static fn (): bool =>
        rejectedAs(403, static fn () => $store->readVerified($fixtureRoot . '/alias-out.pdf', $hash))
    );
    probe('absolute file outside root fails 403', static fn (): bool =>
        rejectedAs(403, static fn () => $store->readVerified($fixtureRoot . '/outside.pdf', $hash))
    );
    probe('relative traversal outside root fails 403', static fn (): bool =>
        rejectedAs(403, static fn () => $store->readVerified('../outside.pdf', $hash))
    );
} finally {
    foreach ([
        $private . '/alias.pdf', $private . '/aliasdir',
        $fixtureRoot . '/alias-out.pdf', $private . '/source.pdf',
        $private . '/empty.pdf', $private . '/large.pdf',
        $private . '/nested/nested.pdf', $fixtureRoot . '/outside.pdf',
    ] as $fixture) {
        @unlink($fixture);
    }
    @rmdir($private . '/nested');
    @rmdir($private);
    @rmdir($fixtureRoot);
}

$passed = count(array_filter($results, static fn (array $test): bool => $test['passed']));
$total = count($results);
echo "UC078 combined download/custody: {$passed}/{$total} PASS; PDO/HTTP/hosting not tested\n";
if ($passed !== $total) {
    exit(1);
}
