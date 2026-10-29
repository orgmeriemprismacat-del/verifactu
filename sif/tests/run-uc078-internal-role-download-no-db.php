<?php

declare(strict_types=1);

// Pure signed-internal-role projection -> object authorization contract.
// No database, HTTP, HMAC material, real invoice, filesystem or notifications.
require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/InternalInvoiceScopeResolver.php';

use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Exception\SifException;

$policy = new ResolvedDocumentAuthorizationPolicy();
$invoice = ['UUID_FACTURA' => '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd'];
$document = ['UUID_FACTURA' => $invoice['UUID_FACTURA'], 'TIPUS' => 'PDF'];
$passed = 0;
$failed = 0;
// The API creates this invoice_scope from authenticated roles. An actor's
// pre-supplied invoice_scope must never escalate a MINIMAL role to FULL.
$roleChecks = [
    'authorized full role grants document access' => static function () use ($policy, $invoice, $document): bool {
        $resolved = (new InternalInvoiceScopeResolver(['FACTURACIO'], ['SUPORT']))->resolve(
            ['actor_id' => 'employee-1', 'roles' => ['facturacio']]
        );
        return $resolved['invoice_scope_source'] === 'INTERNAL_ROLE'
            && $resolved['invoice_scope_role'] === 'FACTURACIO'
            && $policy->canDownload($resolved, $invoice, [], $document);
    },
    'minimal internal role cannot download PDF' => static function () use ($policy, $invoice, $document): bool {
        $resolved = (new InternalInvoiceScopeResolver(['FACTURACIO'], ['SUPORT']))->resolve(
            ['actor_id' => 'employee-2', 'roles' => ['SUPORT']]
        );
        return $resolved['invoice_scope']['projection'] === 'MINIMAL'
            && !$policy->canDownload($resolved, $invoice, [], $document);
    },
    'attacker-provided FULL scope cannot override minimal role' => static function () use ($policy, $invoice, $document): bool {
        $resolved = (new InternalInvoiceScopeResolver(['FACTURACIO'], ['SUPORT']))->resolve(
            ['actor_id' => 'employee-3', 'roles' => ['SUPORT'],
             'invoice_scope' => ['all' => true, 'projection' => 'FULL']]
        );
        return $resolved['invoice_scope']['projection'] === 'MINIMAL'
            && !$policy->canDownload($resolved, $invoice, [], $document);
    },
    'full role takes precedence for dual-role employee' => static function () use ($policy, $invoice, $document): bool {
        $resolved = (new InternalInvoiceScopeResolver(['FACTURACIO'], ['SUPORT']))->resolve(
            ['actor_id' => 'employee-4', 'roles' => ['suport', ' facturacio ']]
        );
        return $resolved['invoice_scope_role'] === 'FACTURACIO'
            && $policy->canDownload($resolved, $invoice, [], $document);
    },
    'unauthorized role fails closed' => static function (): bool {
        try {
            (new InternalInvoiceScopeResolver(['FACTURACIO'], ['SUPORT']))->resolve(
                ['actor_id' => 'employee-5', 'roles' => ['VISITANT']]
            );
        } catch (SifException $error) { return $error->getCode() === 403; }
        return false;
    },
    'missing authenticated actor fails closed' => static function (): bool {
        try {
            (new InternalInvoiceScopeResolver(['FACTURACIO']))->resolve(['roles' => ['FACTURACIO']]);
        } catch (SifException $error) { return $error->getCode() === 403; }
        return false;
    },
    'overlapping configured roles fail closed' => static function (): bool {
        try {
            (new InternalInvoiceScopeResolver(['FACTURACIO'], [' facturacio ']))->resolve(
                ['actor_id' => 'employee-6', 'roles' => ['FACTURACIO']]
            );
        } catch (SifException $error) { return $error->getCode() === 403; }
        return false;
    },
    'overlong configured role fails closed' => static function (): bool {
        try {
            (new InternalInvoiceScopeResolver([str_repeat('X', 81)]))->resolve(
                ['actor_id' => 'employee-7', 'roles' => [str_repeat('X', 81)]]
            );
        } catch (SifException $error) { return $error->getCode() === 403; }
        return false;
    },
];
foreach ($roleChecks as $label => $assertion) {
    try {
        if ($assertion() !== true) throw new RuntimeException('Incorrect internal authorization result');
        ++$passed;
        echo '[PASS] ', $label, PHP_EOL;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $label . ': ' . $error->getMessage() . PHP_EOL);
    }
}
echo "UC-078 authenticated role-to-download scope: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === count($roleChecks) ? 0 : 1);
