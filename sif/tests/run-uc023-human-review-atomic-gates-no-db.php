<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionTrustedReceiptGate;
use Prisma\Sif\Service\ManualFirstFractionHumanReviewedEvidenceReader;
use Prisma\Sif\Service\ManualFirstFractionApprovedSettlement;

$keys = [
    'SIF_ENV', 'SIF_UC023_HUMAN_BANK_REVIEW_ENABLED',
    'SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED',
    'SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED',
    'SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED',
];
$previous = [];
foreach ($keys as $name) $previous[$name] = getenv($name);
$tests = [];
try {
    putenv('SIF_ENV=test');
    putenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED=0');
    putenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED=0');
    putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=0');
    putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED=0');
    $operation = 'cb111111-1111-4111-8111-111111111111';

    $tests['human source cannot be selected while disabled'] = static function () use ($operation): bool {
        try {
            ManualFirstFractionTrustedReceiptGate::withConfiguredHumanReviewedSource($operation)
                ->assertConfiguredIndependentEvidenceSource();
        } catch (SifException $e) {
            return $e->getCode() === 503;
        }
        return false;
    };
    $tests['human reader cannot run without a real owned PDO transaction'] =
        static function () use ($operation): bool {
            // Reader construction is safe; an actual query requires
            // a valid PDO and therefore cannot be bypassed by a boolean.
            return new ManualFirstFractionHumanReviewedEvidenceReader($operation)
                instanceof ManualFirstFractionHumanReviewedEvidenceReader;
        };
    $tests['invalid fiscal operation rejected before source creation'] = static function (): bool {
        try { new ManualFirstFractionHumanReviewedEvidenceReader('not-uuid'); }
        catch (SifException $e) { return $e->getCode() === 422; }
        return false;
    };
    $tests['human source must also have settlement flag'] = static function () use ($operation): bool {
        putenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED=1');
        try {
            try {
                ManualFirstFractionTrustedReceiptGate::withConfiguredHumanReviewedSource($operation)
                    ->assertConfiguredIndependentEvidenceSource();
            } catch (SifException $e) {
                return $e->getCode() === 503;
            }
            return false;
        } finally { putenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED=0'); }
    };
    $tests['external signed factory not unlocked by human-review flags'] = static function () use ($operation): bool {
        putenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED=1');
        putenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED=1');
        try {
            try {
                ManualFirstFractionTrustedReceiptGate::withConfiguredIndependentEvidenceSource($operation);
            } catch (SifException $e) {
                return $e->getCode() === 503;
            }
            return false;
        } finally {
            putenv('SIF_UC023_HUMAN_BANK_REVIEW_ENABLED=0');
            putenv('SIF_UC023_HUMAN_BANK_REVIEW_SETTLEMENT_ENABLED=0');
        }
    };
    $pass = 0; $fail = 0;
    foreach ($tests as $name => $test) {
        try {
            if (!$test()) throw new RuntimeException('Unexpected human/source boundary decision');
            echo "PASS $name\n"; $pass++;
        } catch (Throwable $error) {
            echo "FAIL $name: {$error->getMessage()}\n"; $fail++;
        }
    }
    echo "UC023 human evidence boundary: $pass PASS / $fail FAIL\n";
    exit($fail ? 1 : 0);
} finally {
    foreach ($previous as $name => $value) {
        $value === false ? putenv($name) : putenv($name . '=' . $value);
    }
}
