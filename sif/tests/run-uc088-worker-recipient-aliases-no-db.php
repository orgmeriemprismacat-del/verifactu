<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\SharedSingleRecipientWorkerBoundary;
use Prisma\Sif\Exception\SifException;

$aliases = [
    'confirmed_pack_recipients', 'confirmed_group_recipients',
    'confirmed_recipients', 'confirmed_fiscal_recipients',
    'billing_recipients', 'recipient_partitions', 'recipient_map',
    'recipients', 'pack_recipients', 'group_recipients', 'fiscal_recipients',
    'billing_by_inscription', 'recipient_by_inscription',
];
$passed = 0;
foreach (['PACK' => 'confirmed_pack_scope', 'GRUP' => 'confirmed_group_scope'] as $type => $scopeKey) {
    $normal = [
        'confirmed_billing' => ['nif' => 'A11111111', 'name' => 'Receptor'],
        $scopeKey => ['idpag' => 71, 'inscription_ids' => [101, 102]],
        'items' => [
            ['inscription' => ['ID' => 101]],
            ['inscription' => ['ID' => 102]],
        ],
    ];
    SharedSingleRecipientWorkerBoundary::assertSupported($normal, $type);
    ++$passed;

    foreach (['root', $scopeKey, 'confirmed_billing'] as $location) {
        foreach ($aliases as $alias) {
            $snapshot = $normal;
            if ($location === 'root') {
                $snapshot[$alias] = [['id_insc' => 101], ['id_insc' => 102]];
            } else {
                $snapshot[$location][$alias] = [['id_insc' => 101], ['id_insc' => 102]];
            }
            try {
                SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, $type);
            } catch (SifException $e) {
                if ($e->getCode() !== 409) {
                    throw new RuntimeException("{$type}/{$location}/{$alias}: expected 409, got {$e->getCode()}");
                }
                ++$passed;
                continue;
            }
            throw new RuntimeException("{$type}/{$location}/{$alias}: explicit recipients accepted");
        }
    }
    // Upstream PACK staging also forbids the singular untrusted fields
    // 'billing' and 'recipient' inside an item or its inscription. The
    // final worker must not silently discard them if staging changes.
    foreach (['billing', 'recipient'] as $alias) {
        foreach (['item', 'inscription'] as $location) {
            $snapshot = $normal;
            if ($location === 'item') {
                $snapshot['items'][0][$alias] = ['nif' => 'B12345678'];
            } else {
                $snapshot['items'][0]['inscription'][$alias] = ['nif' => 'B12345678'];
            }
            try {
                SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, $type);
            } catch (SifException $e) {
                if ($e->getCode() !== 409) {
                    throw new RuntimeException("{$type}/{$location}/{$alias}: expected 409, got {$e->getCode()}");
                }
                ++$passed;
                continue;
            }
            throw new RuntimeException("{$type}/{$location}/{$alias}: explicit singular recipient accepted");
        }
    }

    // Present-but-null frozen fields are not equivalent to absent optional
    // fields: they must be rejected rather than bypassing the item boundary.
    foreach (['items-null', 'inscription-null'] as $name) {
        $snapshot = $normal;
        if ($name === 'items-null') {
            $snapshot['items'] = null;
        } else {
            $snapshot['items'][0]['inscription'] = null;
        }
        try {
            SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, $type);
        } catch (SifException $e) {
            if ($e->getCode() !== 422) {
                throw new RuntimeException("{$type}/{$name}: expected 422, got {$e->getCode()}");
            }
            ++$passed;
            continue;
        }
        throw new RuntimeException("{$type}/{$name}: explicit null scope accepted");
    }

    // Omitted optional wrappers remain supported for existing source forms.
    $noItems = $normal;
    unset($noItems['items']);
    SharedSingleRecipientWorkerBoundary::assertSupported($noItems, $type);
    ++$passed;
    $noWrapper = $normal;
    unset($noWrapper['items'][0]['inscription']);
    SharedSingleRecipientWorkerBoundary::assertSupported($noWrapper, $type);
    ++$passed;

    // An item-level fiscal map, including one buried in the WEB/PAY
    // inscription object, must never bypass the shared monorecipient worker.
    foreach (['item', 'inscription'] as $location) {
        foreach ($aliases as $alias) {
            $snapshot = $normal;
            if ($location === 'item') {
                $snapshot['items'][0][$alias] = [['id_insc' => 101]];
            } else {
                $snapshot['items'][0]['inscription'][$alias] = [['id_insc' => 101]];
            }
            try {
                SharedSingleRecipientWorkerBoundary::assertSupported($snapshot, $type);
            } catch (SifException $e) {
                if ($e->getCode() !== 409) {
                    throw new RuntimeException("{$type}/{$location}/{$alias}: expected 409, got {$e->getCode()}");
                }
                ++$passed;
                continue;
            }
            throw new RuntimeException("{$type}/{$location}/{$alias}: explicit recipients accepted");
        }
    }
}

echo "UC-088 worker aliases: {$passed} PASS, 0 FAIL (pure, no DB)\n";
