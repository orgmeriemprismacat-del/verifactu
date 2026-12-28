<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentRedsysGuardRepository;

/**
 * Direct UC004 preview: report issuance prerequisites without reserving a
 * fiscal number, taking mutation locks, creating a PDF or writing evidence.
 * The central issuer repeats the authoritative checks under its own locks.
 */
final class InvoiceBeforePaymentIssueReadiness
{
    public function __construct(private string $documentGeneratorVersion)
    {
    }

    public function check(\PDO $db, array $prepared, array $context, ?\PDO $web=null): ?array
    {
        $stage = 'PAYLOAD';
        try {
            $payload = $prepared['payload'];
            $payload['actor_type'] = 'HUMAN';
            $payload['actor_role'] = $context['actor_role'] ?? '';
            $payload['request_id'] = $context['request_id'] ?? '';
            $validated = (new InvoicePayloadValidator())->validate($payload);
            // The invoice, UC069 acceptance and grouped capacities must bind
            // the same hash, not a silently normalized version of the draft.
            (new PayloadIdempotencyValidator())->assertMatches($validated, $prepared['fingerprint']);
            (new FiscalMapper())->assertQualifiedInvoiceLines($validated['lines'], $validated['totals']);
            (new FiscalYearResolver())->resolveNewInvoiceYear($validated['year'] ?? null);
            $stage = 'MULTILINE_SETTLEMENT';
            if(($validated['uc004_context']['line_schema']??null)===Uc004MultilineModel::SCHEMA&&$web!==null){
                Uc004MultilineInitialIssue::inspect($db,$web,$validated);
            }else Uc004MultilineModel::assertIssueSupported($validated);

            $stage = 'ISSUER_IDENTITY';
            (new FiscalSnapshotFactory())->assertRuntimeReady();

            $stage = 'DOCUMENT_CONFIG';
            $version = trim($this->documentGeneratorVersion);
            if ($version === '' || strlen($version) > 80) {
                throw SifException::unavailable('Invalid invoice PDF generator version');
            }

            $stage = 'EXISTING_INVOICE';
            $guard = new InvoiceBeforePaymentRedsysGuardRepository();
            $relations = $validated['relations'];
            $guard->assertNoExistingSifInvoices($db, $relations);
            $stage = 'REDSYS_INTENT';
            $guard->assertNoBlockingCourseIntents($db, $relations);

            $stage = 'DISCOUNT_REVIEW';
            // The read-only fence check requires a transaction but does not
            // acquire the enrollment mutex or use SELECT FOR UPDATE.
            (new TransactionRunner($db))->run(static function (\PDO $db) use ($relations): void {
                ManualLinkedRuntime::assertCoherentFence();
                foreach ($relations as $relation) {
                    SensitiveDiscountPaymentFence::assertOpen($db, (int) $relation['source_id'], false);
                }
            });
            return null;
        } catch (\Throwable $error) {
            $status = $error instanceof SifException ? $error->getCode() : 503;
            $code = 'UC004_ISSUE_' . $stage . ($status >= 500 ? '_UNAVAILABLE' : '_BLOCKED');
            if ($stage === 'MULTILINE_SETTLEMENT') {
                $detail = $error->getMessage();
                if (str_starts_with($detail, 'UC091 WEB transaction') || str_starts_with($detail, 'UC091 requires a WEB transaction'))
                    $code = 'UC004_ISSUE_GROUP_TRANSACTION_UNAVAILABLE';
                elseif (str_starts_with($detail, 'UC091 accepted quote is absent') || str_starts_with($detail, 'UC004 original group pricing unavailable'))
                    $code = 'UC004_ISSUE_GROUP_QUOTE_BLOCKED';
                elseif (str_starts_with($detail, 'UC091 ') || str_starts_with($detail, 'UC004 original group pricing differs'))
                    $code = 'UC004_ISSUE_GROUP_EVIDENCE_BLOCKED';
            }
            // No fiscal ID, address, SQL, mail address or raw exception text.
            $ref = substr(hash('sha256', (string) ($context['request_id'] ?? '')), 0, 16);
            $sqlState = 'NONE';
            for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof \PDOException && preg_match('/^[A-Z0-9]{5}$/D', (string) $cause->getCode())) {
                    $sqlState = (string) $cause->getCode();
                    break;
                }
            }
            error_log('SIF_UC004_ISSUE_PREFLIGHT ref='.$ref.' code='.$code.' http='.$status.' kind='.get_class($error).' sqlstate='.$sqlState);
            $result = ['code' => $code, 'reference' => $ref];
            // Only allowlisted setting names, never the configured values.
            if ($stage === 'ISSUER_IDENTITY' && preg_match('/\b(SIF_(?:ISSUER|AEAT_SYSTEM|AEAT_INSTALLATION)_[A-Z_]+)\b/', $error->getMessage(), $match)) {
                $result['setting'] = $match[1];
            }
            return $result;
        }
    }
}
