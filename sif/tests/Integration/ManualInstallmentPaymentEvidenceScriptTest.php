<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;

final class ManualInstallmentPaymentEvidenceScriptTest
{
    public function testEvidenceVerifierIsReadOnlyAndSupportsUc023Selectors(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2) . '/scripts/verify-manual-installment-evidence.php'
        );

        if ($source === false) {
            Assert::fail('Could not read UC-023 evidence verifier');
        }

        Assert::stringContainsString('/src/autoload.php', $source);
        Assert::stringContainsString("PHP_SAPI !== 'cli'", $source);
        Assert::stringContainsString('SIF_UC023_EVIDENCE_ALLOW_PRODUCTION', $source);
        Assert::stringContainsString('--uuid-payment=', $source);
        Assert::stringContainsString('--reference=', $source);
        Assert::stringContainsString('--ds-order=', $source);
        Assert::stringContainsString('payment_transaction', $source);
        Assert::stringContainsString('payment_allocation', $source);
        Assert::stringContainsString('payment_action_event', $source);
        Assert::stringContainsString('operational_event', $source);
        Assert::stringContainsString('FISCAL_IMPACT, ECONOMIC_IMPACT', $source);
        Assert::stringContainsString('sif_audit_event', $source);
        Assert::stringContainsString('CORRELATION_ID', $source);
        Assert::stringContainsString('has_requested_payment_event', $source);
        Assert::stringContainsString('has_terminal_payment_event', $source);
        Assert::stringContainsString('has_operational_event', $source);
        Assert::stringContainsString('has_sif_audit_event', $source);
        Assert::stringContainsString('!in_array(false, $checks, true)', $source);
        Assert::stringContainsString('factura_registres', $source);
        Assert::stringContainsString('FISCAL_REGISTER_COUNT', $source);
        Assert::stringContainsString('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY', $source);
        Assert::stringContainsString('beginTransaction()', $source);
        Assert::stringContainsString('rollBack()', $source);
        Assert::stringContainsString('Uc023InstallmentEvidenceInspector', $source);
        Assert::stringContainsString('hasMatchingTerminalEvent', $source);
        Assert::stringContainsString('hasMatchingOperationalEvent', $source);
        Assert::stringContainsString('hasMatchingSifAuditEvent', $source);
        Assert::stringContainsString('hasMatchingPairedAuditTrail', $source);
        Assert::stringContainsString('paired_payment_action_sif_audit', $source);
        Assert::stringContainsString('RECTIFICATION_LINK_COUNT', $source);
        Assert::stringContainsString('enrollment_fund_movement', $source);
        Assert::stringContainsString("fr.RELATION_TYPE IS NULL OR fr.RELATION_TYPE = 'ORIGIN'", $source);
        Assert::stringContainsString('REVIEW_REQUIRED', $source);
        Assert::stringContainsString('series', $source);
        Assert::stringContainsString('exit($allValid ? 0 : 1)', $source);
        Assert::stringContainsString('JSON_PRETTY_PRINT', $source);
        Assert::stringContainsString('Uc023TerminalCorrelationPolicy', $source);
        Assert::stringContainsString('SELECT DISTINCT CAST(CORRELATION_ID AS BINARY) AS CORRELATION_ID', $source);
        Assert::stringContainsString("'single_terminal_correlation' => " . '$singleTerminalCorrelation', $source);
        Assert::stringContainsString('terminal_correlation_count_bounded', $source);
        Assert::stringContainsString('ORDER BY ID ASC LIMIT 2', $source);
        Assert::stringContainsString('ORDER BY pa.ID LIMIT 2', $source);
        Assert::stringContainsString('ORDER BY m.ID LIMIT 2', $source);
        Assert::stringContainsString('ORDER BY ID LIMIT 501', $source);
        Assert::stringContainsString('audit history exceeds safe diagnostic bound', $source);
        Assert::stringContainsString("['production', 'prod']", $source);
        Assert::stringContainsString('unknown SIF_ENV', $source);
        Assert::stringContainsString('Uc023EvidenceDatabaseTargetGate', $source);
        Assert::stringContainsString('assertMatchesEnvironment($config)', $source);
        $targetCheckPosition = strpos($source, 'assertMatchesEnvironment($config)');
        $connectionPosition = strpos($source, 'ConnectionFactory::make($config)');
        if ($targetCheckPosition === false || $connectionPosition === false
            || $targetCheckPosition >= $connectionPosition) {
            Assert::fail('UC023 DB target must be validated before PDO connection');
        }
        Assert::stringContainsString('assertConnectedSchema($db, $expectedSchema)', $source);
        $readOnlyPosition = strpos($source, 'beginTransaction()');
        $actualSchemaPosition = strpos($source, 'assertConnectedSchema($db, $expectedSchema)');
        $paymentReadPosition = strpos($source, '$payment = loadPayment($db, $selector)');
        if ($readOnlyPosition === false || $actualSchemaPosition === false
            || $paymentReadPosition === false
            || $readOnlyPosition >= $actualSchemaPosition
            || $actualSchemaPosition >= $paymentReadPosition) {
            Assert::fail('UC023 must verify connected schema in read-only transaction before payment lookup');
        }
        Assert::stringContainsString("'pre', 'preproduction', 'migration'", $source);
        Assert::stringContainsString('if (!$matched)', $source);
        Assert::stringContainsString('if ($value ===', $source);

        foreach (['INSERT ', 'UPDATE ', 'DELETE ', 'TRUNCATE ', 'REPLACE '] as $mutation) {
            if (stripos($source, $mutation) !== false) {
                Assert::fail('UC-023 evidence verifier must remain read-only: ' . trim($mutation));
            }
        }
    }
}
