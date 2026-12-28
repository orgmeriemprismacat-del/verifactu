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
                $plan=Uc004MultilineInitialIssue::inspect($db,$web,$validated);
                $stage='WEB_EDITION_ADMISSION';
                // Exercise the same edition admission/lock authority as confirm,
                // without issuing, reserving, projecting or writing a receipt.
                try {
                    Cur010ProjectionScope::run($db,$web,$plan['lease_ids'],static fn(callable $checkpoint):array=>[]);
                } catch (\PDOException $error) {
                    throw new SifException('UC004_SQL_WEB_EDITION_ADMISSION',503,$error);
                }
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
            $diagnostic = self::databaseDiagnostic($error);
            if ($diagnostic['code'] !== null) $code = $diagnostic['code'];
            error_log('SIF_UC004_ISSUE_PREFLIGHT ref='.$ref.' code='.$code.' http='.$status
                .' kind='.get_class($error).' sqlstate='.$diagnostic['sqlstate']
                .' mysql_errno='.($diagnostic['mysql_errno'] ?? 'NONE')
                .' phase='.($diagnostic['phase'] ?? $stage));
            $result = ['code' => $code, 'reference' => $ref];
            if ($diagnostic['phase'] !== null) $result['phase'] = $diagnostic['phase'];
            if ($diagnostic['mysql_errno'] !== null) $result['mysql_errno'] = $diagnostic['mysql_errno'];
            // Only allowlisted setting names, never the configured values.
            if ($stage === 'ISSUER_IDENTITY' && preg_match('/\b(SIF_(?:ISSUER|AEAT_SYSTEM|AEAT_INSTALLATION)_[A-Z_]+)\b/', $error->getMessage(), $match)) {
                $result['setting'] = $match[1];
            }
            return $result;
        }
    }
    /** Safe diagnostics only; never expose SQL, credentials, or raw exception messages. */
    public static function databaseDiagnostic(\Throwable $error): array
    {
        $result = ['code'=>null, 'sqlstate'=>'NONE', 'mysql_errno'=>null, 'phase'=>null,'denied_command'=>null,'denied_table'=>null];
        $phases = ['RUNTIME','SIF_TRANSACTION','WEB_SNAPSHOT','WEB_ENROLLMENT_ENGINE',
            'WEB_ENROLLMENT_SCOPE','WEB_USOC_QUOTE','SIF_REDSYS_ATTEMPTS','WEB_COMMERCIAL_FAMILY',
            'SIF_COMMERCIAL_HISTORY','WEB_GROUP_SNAPSHOT','WEB_GROUP_QUOTE','WEB_GROUP_MEMBERS',
            'SIF_RECEIPT_HISTORY','WEB_IDPAG_SCOPE','SIF_EXISTING_COVERAGE','WEB_LIFECYCLE_ADMISSION'];
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof SifException && str_starts_with($cause->getMessage(), 'UC004_SQL_')) {
                $phase = substr($cause->getMessage(), strlen('UC004_SQL_'));
                if (in_array($phase, $phases, true)) $result['phase'] = $phase;
            }
            if (!$cause instanceof \PDOException) continue;
            $state = (string)($cause->errorInfo[0] ?? $cause->getCode());
            if (preg_match('/^[A-Z0-9]{5}$/D', $state)) $result['sqlstate'] = $state;
            $errno = (string)($cause->errorInfo[1] ?? '');
            if (preg_match('/^[1-9][0-9]{0,4}$/D', $errno)) {
                $result['mysql_errno'] = (int)$errno;
                $result['code'] = match (true) {
                    in_array((int)$errno, [1044,1045,1142,1143,1227,1370], true) => 'UC004_ISSUE_DATABASE_PERMISSION_UNAVAILABLE',
                    in_array((int)$errno, [1064,1149], true) => 'UC004_ISSUE_DATABASE_SQL_UNAVAILABLE',
                    in_array((int)$errno, [1054,1146], true) => 'UC004_ISSUE_DATABASE_SCHEMA_UNAVAILABLE',
                    default => null,
                };
            }
            if ($result['mysql_errno']===1142 && preg_match(
                "/\b(SELECT|INSERT|UPDATE|DELETE|REFERENCES|ALTER|LOCK TABLES) command denied .*? for table '([A-Za-z0-9_]{1,64})'/i",
                (string)($cause->errorInfo[2]??''),$denied)) {
                $result['denied_command']=strtoupper($denied[1]);
                $result['denied_table']=$denied[2];
            }
            break;
        }
        return $result;
    }

}
