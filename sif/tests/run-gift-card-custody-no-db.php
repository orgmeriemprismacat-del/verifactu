<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Service\GiftCardCustody;
use Prisma\Sif\Service\PaidGiftCardService;

function checkGiftCard(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejectsGiftCard(callable $fn, string $label): void {
    $rejected = false;
    try { $fn(); } catch (Throwable $e) { $rejected = true; }
    checkGiftCard($rejected, $label);
}
function removeGiftCardTestTree(string $dir): void {
    foreach (new FilesystemIterator($dir) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) removeGiftCardTestTree($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($dir);
}

$base = sys_get_temp_dir() . '/gift-custody-' . bin2hex(random_bytes(12));
mkdir($base, 0700);
mkdir($base . '/private', 0700);
mkdir($base . '/public', 0700);
try {
    $root = $base . '/private';
    $store = new GiftCardCustody($root, $base . '/public');
    $uuid = '12345678-1234-4234-8234-123456789abc';
    $hash = hash('sha256', 'frozen-synthetic-snapshot');
    // Synthetic framing only: real PDF parsing/visual validation is a separate test.
    $bytes = "%PDF-1.4\nsynthetic test\n%%EOF\n";
    $calls = 0;
    $render = static function () use (&$calls, $bytes): string { ++$calls; return $bytes; };
    checkGiftCard($store->getOrCreate($uuid, $hash, $render, false) === null && $calls === 0, 'simulation cannot generate a missing PDF');
    $first = $store->getOrCreate($uuid, $hash, $render);
    $second = $store->getOrCreate($uuid, $hash, $render);
    checkGiftCard(!$first['reused'] && $second['reused'] && $calls === 1, 'same PDF reused, renderer called once');
    checkGiftCard($first['bytes'] === $second['bytes'] && $first['hash'] === hash('sha256', $bytes), 'same bytes and hash');
    rejectsGiftCard(fn() => $store->getOrCreate($uuid, str_repeat('0',64), $render), 'snapshot mismatch rejected');
    unlink($root . '/' . $first['storage_key'] . '.json');
    checkGiftCard($store->getOrCreate($uuid, $hash, $render, false) === null && !file_exists($root . '/' . $first['storage_key'] . '.json'), 'simulation cannot recover metadata by writing');
    $recovered = $store->getOrCreate($uuid, $hash, $render);
    checkGiftCard($recovered['reused'] && $calls === 1 && $recovered['bytes'] === $bytes, 'metadata publication interruption recovers same bytes');
    file_put_contents($root . '/' . $first['storage_key'], $bytes . 'changed');
    rejectsGiftCard(fn() => $store->getOrCreate($uuid, $hash, $render), 'changed PDF fails closed');
    unlink($root . '/' . $first['storage_key']);
    rejectsGiftCard(fn() => $store->getOrCreate($uuid, $hash, $render), 'missing PDF with metadata fails closed');
    rejectsGiftCard(fn() => $store->getOrCreate('../escape', $hash, $render), 'path traversal rejected');
    rejectsGiftCard(fn() => $store->getOrCreate('12345678-1234-4234-8234-123456789abd', $hash, fn() => 'not PDF'), 'invalid renderer output rejected');
    rejectsGiftCard(fn() => new GiftCardCustody($base . '/public', $base . '/public'), 'public custody root rejected');
    $gift = ['ESTIL'=>2, 'DEDICATORIA'=>'Per molts anys!', 'CCURS'=>'COM', 'NOM_CURS'=>'Comunicació',
             'DESTI'=>'Persona destinatària', 'ORIGEN'=>'Persona compradora', 'CODI'=>'TEST-CODE'];
    $fields = PaidGiftCardService::cardFields($gift);
    checkGiftCard($fields['style'] === 'estil-2' && $fields['dedication'] === 'Per molts anys!' && $fields['code'] === 'TEST-CODE', 'original design and code preserved');
    unset($gift['DEDICATORIA']);
    rejectsGiftCard(fn() => PaidGiftCardService::cardFields($gift), 'old snapshot without dedication requires reconciliation');
} finally {
    removeGiftCardTestTree($base);
}
